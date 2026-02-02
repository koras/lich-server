<?php

namespace App\Services;

use App\Models\GameSessions;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StatService
{
    /**
     * Получить таблицу лидеров с пагинацией
     */
    public function getLeaderboard($limit = 10, $offset = 0)
    {
        return GameSessions::select([
            'game_sessions.user_id',
            'users.name as player_name',
            DB::raw('SUM(game_sessions.total_damage) as total_damage'),
            DB::raw('SUM(game_sessions.total_kills) as total_kills'),
            DB::raw('COUNT(CASE WHEN game_sessions.status = "finished" THEN 1 END) as win_count'),
            DB::raw('COUNT(*) as total_games'),
            DB::raw('MAX(game_sessions.updated_at) as last_played_at')
        ])
            ->join('users', 'game_sessions.user_id', '=', 'users.id')
         //   ->where('game_sessions.game', $game)
            ->where('game_sessions.status', 'finished') // Только завершенные игры
            ->groupBy('game_sessions.user_id', 'users.name')
            ->orderBy('total_damage', 'DESC')
            ->orderBy('total_kills', 'DESC')
            ->orderBy('win_count', 'DESC')
            ->skip($offset)
            ->take($limit)
            ->get()
            ->map(function ($item, $index) use ($offset) {
                $item->rank = $offset + $index + 1;
                return $item;
            });
    }
    /**
     * Альтернативный, более простой метод
     * Получить топ-10 с пользователем в центре
     */
    public function getTop10AroundUser($userId)
    {
        // Сначала получаем позицию пользователя
        $userRank = $this->getUserRank($userId);

        if (!$userRank) {
            // Если пользователя нет в рейтинге, возвращаем обычный топ-10
            return $this->getLeaderboard(10, 0);
        }

        // Определяем диапазон для выборки
        if ($userRank <= 5) {
            // Если пользователь в первых 5, показываем с 1 по 10
            $offset = 0;
            $limit = 5;
        } else {
            // Ставим пользователя на 6-ю позицию (индекс 5)
            $offset = $userRank - 3;
            $limit = 5;

            // Проверяем границы
            $totalUsers = $this->getTotalRankedUsers();
            if ($offset + $limit > $totalUsers) {
                $offset = max(0, $totalUsers - 10);
            }
        }

        return $this->getLeaderboard( $limit, $offset);
    }


    /**
     * Получить общее количество пользователей в рейтинге
     */
    private function getTotalRankedUsers()
    {
        return GameSessions::where('status', 'finished')
            ->distinct('user_id')
            ->count('user_id');
    }


    /**
     * Получить позицию конкретного пользователя в рейтинге
     */
    public function getUserRank($userId)
    {
        // Подзапрос для получения ранга пользователя
        $rankQuery = GameSessions::select(
            'user_id',
            DB::raw('ROW_NUMBER() OVER (ORDER BY SUM(total_damage) DESC, SUM(total_kills) DESC, COUNT(CASE WHEN status = "finished" THEN 1 END) DESC) as rank_position')
            )
            ->where('status', 'finished')
            ->groupBy('user_id');

        // Получаем позицию пользователя
        $userRank = DB::table(DB::raw("({$rankQuery->toSql()}) as ranked"))
            ->mergeBindings($rankQuery->getQuery())
            ->select('rank_position')
            ->where('user_id', $userId)
            ->first();

        return $userRank ? $userRank->rank_position : null;
    }

    /**
     * Получить полную статистику пользователя с его позицией
     */
    public function getUserStatsWithRank($userId)
    {
        // Статистика пользователя
        $userStats = GameSessions::select([
            'game_sessions.user_id',
            'users.name as player_name',
            DB::raw('SUM(game_sessions.total_damage) as total_damage'),
            DB::raw('SUM(game_sessions.total_kills) as total_kills'),
            DB::raw('COUNT(CASE WHEN game_sessions.status = "finished" THEN 1 END) as win_count'),
            DB::raw('COUNT(*) as total_games'),
            DB::raw('AVG(game_sessions.total_damage) as avg_damage'),
            DB::raw('AVG(game_sessions.total_kills) as avg_kills'),
            DB::raw('MAX(game_sessions.updated_at) as last_played_at')
        ])
            ->join('users', 'game_sessions.user_id', '=', 'users.id')
            ->where('game_sessions.user_id', $userId)

            ->where('game_sessions.status', 'finished')
            ->groupBy('game_sessions.user_id', 'users.name')
            ->first();

        if (!$userStats) {
            return null;
        }

        // Получаем позицию в рейтинге
        $userStats->rank = $this->getUserRank($userId);

        return $userStats;
    }

    /**
     * Получить таблицу лидеров с пагинацией и статистикой текущего пользователя
     */
    public function getLeaderboardWithUserStats($userId, $game = 'lichdemo', $limit = 10)
    {
        $leaderboard = $this->getLeaderboard( $limit);

        $userStats = $this->getUserStatsWithRank($userId, $game);

        return [
            'leaderboard' => $leaderboard,
            'user_stats' => $userStats
        ];
    }

    /**
     * Получить топ N пользователей вокруг конкретного пользователя
     */
    public function getLeaderboardAroundUser($userId, $game = 'lichdemo', $limit = 5)
    {
        // Получаем позицию пользователя
        $userRank = $this->getUserRank($userId, $game);

        if (!$userRank) {
            // Если пользователя нет в рейтинге, возвращаем просто топ
            return $this->getLeaderboard($limit * 2);
        }

        // Вычисляем offset для пагинации вокруг пользователя
        $offset = max(0, $userRank - $limit - 1);
        $limitAround = $limit * 2 + 1; // Пользователь + N сверху + N снизу

        return GameSessions::select([
            'game_sessions.user_id',
            'users.name as player_name',
            DB::raw('SUM(game_sessions.total_damage) as total_damage'),
            DB::raw('SUM(game_sessions.total_kills) as total_kills'),
            DB::raw('COUNT(CASE WHEN game_sessions.status = "finished" THEN 1 END) as win_count'),
            DB::raw('ROW_NUMBER() OVER (ORDER BY SUM(total_damage) DESC, SUM(total_kills) DESC, COUNT(CASE WHEN status = "finished" THEN 1 END) DESC) as rank')
        ])
            ->join('users', 'game_sessions.user_id', '=', 'users.id')
            ->where('game_sessions.game', $game)
            ->where('game_sessions.status', 'finished')
            ->groupBy('game_sessions.user_id', 'users.name')
            ->orderBy('total_damage', 'DESC')
            ->orderBy('total_kills', 'DESC')
            ->orderBy('win_count', 'DESC')
            ->offset($offset)
            ->limit($limitAround)
            ->get();
    }

    /**
     * Получить детальную статистику по играм пользователя
     */
    public function getUserGameHistory($userId, $game = 'lichdemo', $limit = 20)
    {
        return GameSessions::where('user_id', $userId)
            ->where('game', $game)
            ->orderBy('created_at', 'DESC')
            ->take($limit)
            ->get()
            ->map(function ($session) {
                return [
                    'session_id' => $session->id,
                    'started_at' => $session->started_at,
                    'ended_at' => $session->ended_at,
                    'status' => $session->status,
                    'total_damage' => $session->total_damage,
                    'total_kills' => $session->total_kills,
                    'level_id' => $session->level_id,
                    'duration' => $session->ended_at && $session->started_at
                        ? strtotime($session->ended_at) - strtotime($session->started_at)
                        : null
                ];
            });
    }
}
