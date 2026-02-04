<?php

namespace App\Services;

use App\Models\GameSessions;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use Illuminate\Support\Facades\Log;
class StatService
{
    /**
     * Получить таблицу лидеров с пагинацией
     */
    public function getLeaderboard($limit = 10, $offset = 0)
    {
        // Сначала получаем ранжированных пользователей
        $rankedQuery = DB::table('game_sessions')
            ->select([
                'game_sessions.user_id',
                'users.name as player_name',
                DB::raw('SUM(game_sessions.total_damage) as total_damage'),
                DB::raw('SUM(game_sessions.total_kills) as total_kills'),
                DB::raw('COUNT(CASE WHEN game_sessions.status = "finished" THEN 1 END) as win_count'),
                DB::raw('COUNT(*) as total_games'),
                DB::raw('MAX(game_sessions.updated_at) as last_played_at'),
                DB::raw('ROW_NUMBER() OVER (ORDER BY SUM(total_damage) DESC, SUM(total_kills) DESC, COUNT(CASE WHEN status = "finished" THEN 1 END) DESC) as `rank`')
            ])
            ->join('users', 'game_sessions.user_id', '=', 'users.id')
            ->where('game_sessions.status', 'finished')
            ->groupBy('game_sessions.user_id', 'users.name');

        // Затем применяем пагинацию
        return DB::table(DB::raw("({$rankedQuery->toSql()}) as ranked"))
            ->mergeBindings($rankedQuery)
            ->select('*')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }


    /**
     * Более простой и надежный метод с использованием подзапроса
     */
    public function getTopAroundUserSimple($userId)
    {
        // Получаем всех ранжированных пользователей
        $allRanked = $this->getAllRankedUsers();

        if ($allRanked->isEmpty()) {
            return collect();
        }

        // Находим индекс текущего пользователя
        $userIndex = null;
        foreach ($allRanked as $index => $user) {
            if ($user->user_id == $userId) {
                $userIndex = $index;
                break;
            }
        }

        if ($userIndex === null) {
            // Пользователь не найден в рейтинге
            return $allRanked->take(5);
        }

        // Определяем границы для выборки (2 выше, сам пользователь, 2 ниже)
        $start = max(0, $userIndex - 2);
        $end = min(count($allRanked), $userIndex + 3); // +3 потому что slice не включает end

        return $allRanked->slice($start, $end - $start)->values();
    }
    /**
     * Получить всех ранжированных пользователей
     */
    private function getAllRankedUsers()
    {
        return DB::table('game_sessions')
            ->select([
                'game_sessions.user_id',
                'users.name as player_name',
                DB::raw('SUM(game_sessions.total_damage) as total_damage'),
                DB::raw('SUM(game_sessions.total_kills) as total_kills'),
                DB::raw('COUNT(CASE WHEN game_sessions.status = "finished" THEN 1 END) as win_count'),
                DB::raw('COUNT(*) as total_games'),
                DB::raw('MAX(game_sessions.updated_at) as last_played_at'),
                DB::raw('ROW_NUMBER() OVER (ORDER BY SUM(total_damage) DESC, SUM(total_kills) DESC, COUNT(CASE WHEN status = "finished" THEN 1 END) DESC) as rank')
            ])
            ->join('users', 'game_sessions.user_id', '=', 'users.id')
            ->where('game_sessions.status', 'finished')
            ->groupBy('game_sessions.user_id', 'users.name')
            ->orderBy('total_damage', 'DESC')
            ->orderBy('total_kills', 'DESC')
            ->orderBy('win_count', 'DESC')
            ->get();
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


    public function getUserRank(int $userId)
    {
        $sql = "
WITH ranked_users AS (
    SELECT
        gs.user_id,
        u.name AS player_name,
        SUM(gs.total_damage) AS total_damage,
        SUM(gs.total_kills) AS total_kills,
        COUNT(CASE WHEN gs.status = 'finished' THEN 1 END) AS win_count,
        COUNT(*) AS total_games,
        MAX(gs.updated_at) AS last_played_at,
        ROW_NUMBER() OVER (
            ORDER BY
                SUM(gs.total_damage) DESC,
                SUM(gs.total_kills) DESC,
                COUNT(CASE WHEN gs.status = 'finished' THEN 1 END) DESC
        ) AS user_rank
    FROM game_sessions gs
    JOIN users u ON gs.user_id = u.id
    WHERE gs.status = 'finished'
    GROUP BY gs.user_id, u.name
),
user_position AS (
    SELECT user_rank FROM ranked_users WHERE user_id = ?
),
total_users AS (
    SELECT COUNT(*) as total_count FROM ranked_users
),
rank_range AS (
    SELECT
        ? as target_user_id,
        COALESCE((SELECT user_rank FROM user_position), 1) as user_rank,
        (SELECT total_count FROM total_users) as total_count
)
SELECT
    ru.*,
    CASE WHEN ru.user_id = r.target_user_id THEN 1 ELSE 0 END AS is_current_user
FROM ranked_users ru
CROSS JOIN rank_range r
WHERE ru.user_rank BETWEEN
    CASE
        -- Если пользователь первый или ранг не найден, показываем топ-5
        WHEN r.user_rank = 1 OR r.user_rank IS NULL THEN 1
        -- Если пользователь последний, показываем 5 позиций перед ним
        WHEN r.user_rank = r.total_count THEN GREATEST(1, r.user_rank - 4)
        -- В остальных случаях центрируем текущего пользователя
        ELSE GREATEST(1, r.user_rank - 2)
    END
    AND
    CASE
        -- Если пользователь первый или ранг не найден, показываем первые 5
        WHEN r.user_rank = 1 OR r.user_rank IS NULL THEN LEAST(5, r.total_count)
        -- Если пользователь последний, показываем последние 5
        WHEN r.user_rank = r.total_count THEN r.total_count
        -- В остальных случаях центрируем текущего пользователя
        ELSE LEAST(r.total_count, r.user_rank + 2)
    END
ORDER BY ru.user_rank
LIMIT 5
";

        $results = DB::select($sql, [$userId, $userId]);

        foreach ($results as $row) {
            $row->is_current_user = (bool) $row->is_current_user;
        }

        return $results;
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
