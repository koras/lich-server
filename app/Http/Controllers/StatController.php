<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use App\Services\StatService;
use App\Models\GameSessions;
use Illuminate\Http\Request;

class StatController extends Controller
{
    protected $statService;

    public function __construct(StatService $statService)
    {
        $this->statService = $statService;
    }
    /**
     * Получить информацию о текущем пользователе (для отладки)
     */
    public function me(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Not authenticated'
            ], 401);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'created_at' => $user->created_at,
                'token_exists' => $user->currentAccessToken() ? true : false
            ]
        ]);
    }
    /**
     * Получить таблицу лидеров
     */
    public function leaderboard(Request $request)
    {
        $request->validate([
            'game' => 'sometimes|string|max:8',
            'limit' => 'sometimes|integer|min:1|max:100',
            'page' => 'sometimes|integer|min:1',
        ]);

        $game = $request->get('game', 'lichdemo');
        $limit = $request->get('limit', 10);
        $page = $request->get('page', 1);
        $offset = ($page - 1) * $limit;

        $leaderboard = $this->statService->getLeaderboard($limit, $offset);

        return response()->json([
            'success' => true,
            'data' => $leaderboard,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $leaderboard->count(),
            ]
        ]);
    }

    /**
     * Получить статистику конкретного пользователя с его позицией
     */
    public function userStats(Request $request, $userId = null)
    {
        $request->validate([
            'game' => 'sometimes|string|max:8',
        ]);

        // Если userId не указан, используем аутентифицированного пользователя
        if (!$userId && auth()->check()) {
            $userId = auth()->id();
        }

        if (!$userId) {
            return response()->json([
                'success' => false,
                'message' => 'User ID is required'
            ], 400);
        }

        $game = $request->get('game', 'lichdemo');

        $stats = $this->statService->getUserStatsWithRank($userId, $game);

        if (!$stats) {
            return response()->json([
                'success' => false,
                'message' => 'User not found or no games played'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    /**
     * Получить таблицу лидеров со статистикой текущего пользователя
     */
    public function leaderboardWithUserStats(Request $request)
    {
        $request->validate([
            'game' => 'sometimes|string|max:8',
            'limit' => 'sometimes|integer|min:1|max:100',
        ]);

        if (!auth()->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required'
            ], 401);
        }

        $userId = auth()->id();
        $game = $request->get('game', 'lichdemo');
        $limit = $request->get('limit', 10);

        $result = $this->statService->getLeaderboardWithUserStats($userId, $game, $limit);

        return response()->json([
            'success' => true,
            'data' => $result['leaderboard'],
            'user_stats' => $result['user_stats']
        ]);
    }

    /**
     * Получить историю игр пользователя
     */
    public function userGameHistory(Request $request)
    {
        $request->validate([
            'game' => 'sometimes|string|max:8',
            'limit' => 'sometimes|integer|min:1|max:50',
            'user_id' => 'sometimes|integer'
        ]);

        $userId = $request->get('user_id', auth()->id());
        $game = $request->get('game', 'lichdemo');
        $limit = $request->get('limit', 20);

        if (!$userId) {
            return response()->json([
                'success' => false,
                'message' => 'User ID is required'
            ], 400);
        }

        $history = $this->statService->getUserGameHistory($userId, $game, $limit);

        return response()->json([
            'success' => true,
            'data' => $history
        ]);
    }

    /**
     * Получить топ игроков вокруг конкретного пользователя
     */
    public function leaderboardAroundUser(Request $request)
    {
        $request->validate([
            'game' => 'sometimes|string|max:8',
            'limit' => 'sometimes|integer|min:1|max:10',
            'user_id' => 'sometimes|integer'
        ]);

        $userId = $request->get('user_id', auth()->id());
        $game = $request->get('game', 'lichdemo');
        $limit = $request->get('limit', 5);

        if (!$userId) {
            return response()->json([
                'success' => false,
                'message' => 'User ID is required'
            ], 400);
        }

        $leaderboard = $this->statService->getLeaderboardAroundUser($userId, $game, $limit);

        return response()->json([
            'success' => true,
            'data' => $leaderboard
        ]);
    }



    /**
     * Получить топ-10 с пользователем в центре
     */
    public function top10Centered(Request $request)
    {
      //  $request->validate([
      //      'game' => 'sometimes|string|max:8',
      //  ]);

        if (!auth()->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required'
            ], 401);
        }

        $userId =$request->user();
        $game = $request->get('game', 'lichdemo');

        // Используем новый метод
        $top10 = $this->statService->getTop10AroundUser($userId);

        // Получаем статистику пользователя отдельно
        $userStats = $this->statService->getUserStatsWithRank($userId);

        return response()->json([
            'success' => true,
            'data' => $top10,
            'user_stats' => $userStats,
            'user_rank' => $userStats ? $userStats->rank : null
        ]);
    }

    /**
     * Простой топ-10 (для гостей)
     */
    public function top10(Request $request)
    {
        $request->validate([
            'game' => 'sometimes|string|max:8',
        ]);

        $game = $request->get('game', 'lichdemo');

        $top10 = GameSessions::select([
            'game_sessions.user_id',
            'users.name as player_name',
            DB::raw('SUM(game_sessions.total_damage) as total_damage'),
            DB::raw('SUM(game_sessions.total_kills) as total_kills'),
            DB::raw('COUNT(CASE WHEN game_sessions.status = "finished" THEN 1 END) as win_count'),
            DB::raw('COUNT(*) as total_games'),
            DB::raw('MAX(game_sessions.updated_at) as last_played_at')
        ])
            ->join('users', 'game_sessions.user_id', '=', 'users.id')
            ->where('game_sessions.game', $game)
            ->where('game_sessions.status', 'finished')
            ->groupBy('game_sessions.user_id', 'users.name')
            ->orderBy('total_damage', 'DESC')
            ->orderBy('total_kills', 'DESC')
            ->orderBy('win_count', 'DESC')
            ->take(10)
            ->get()
            ->map(function ($item, $index) {
                $item->rank = $index + 1;
                return $item;
            });

        return response()->json([
            'success' => true,
            'data' => $top10
        ]);
    }
}
