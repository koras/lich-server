<?php

namespace App\Http\Controllers;

use App\Contracts\Services\DamageServiceInterface;
use App\Services\DamageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;

use App\Services\StatService;
use App\Http\Requests\SaveGameStatsRequest;

class DamageController
{
    protected $statService;
    public function __construct(public DamageServiceInterface $damageService, StatService $statService)
    {
        $this->statService = $statService;
    }


    /**
     * Сохраняет статистику игры
     */
    public function saveStats(SaveGameStatsRequest $request)
    {
        try {

            // Получаем авторизованного пользователя
            $user = Auth::user();
            // Логируем входящие данные
            Log::channel('game_stats')->info('Game stats received', $request->all());
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not authenticated'
                ], 401);
            }
            // Добавляем user_id к данным
            $data = $request->validated();
            $data['user_id'] = $user->id;
            // Логируем входящие данные
            Log::info('Game stats received', $data);

            // Проверяем хэш для защиты от подделки
//            if (!$this->validateHash($request->validated())) {
//                Log::channel('game_stats')->warning('Invalid hash detected', [
//                    'session_id' => $request->session_id,
//                    'ip' => $request->ip()
//                ]);
//
//                return response()->json([
//                    'success' => false,
//                    'message' => 'Invalid data hash'
//                ], 400);
//            }

            // Проверяем, не дублируется ли запрос (защита от повторной отправки)
//            $cacheKey = 'game_stats:' . $request->session_id . ':' . $request->hash;
//            if (Cache::has($cacheKey)) {
//                return response()->json([
//                    'success' => true,
//                    'message' => 'Already processed'
//                ]);
//            }

            // Обрабатываем данные
            $result = $this->damageService->processGameStats($data);

            // Помечаем как обработанное (храним 24 часа)
         //   Cache::put($cacheKey, true, now()->addHours(24));

            return response()->json([
                'success' => true,
                'message' => 'Stats saved successfully',
                'data' => $result
            ]);

        } catch (\Exception $e) {
            Log::channel('game_stats')->error('Error saving game stats', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Internal server error'
            ], 500);
        }
    }

    /**
     * Валидация хэша (как в Unity)
     */
    private function validateHash(array $data): bool
    {
        // Распарсим JSON-строки
        $damageByHero = json_decode($data['damage_by_hero_json'], true);
        $killsByHero = json_decode($data['kills_by_hero_json'], true);

        // Собираем canonical строку как в Unity
        $canonical = $this->buildCanonicalString(
            $data['session_id'],
            $data['team'],
            (bool) $data['is_win'],
            (int) $data['total_damage'],
            (int) $data['total_kills'],
            $data['timestamp_utc'],
            $damageByHero,
            $killsByHero
        );

        // Генерируем хэш
        $calculatedHash = hash('sha256', $canonical);

        return hash_equals($calculatedHash, $data['hash']);
    }

    /**
     * Строит canonical строку как в Unity (точно такой же порядок!)
     */
    private function buildCanonicalString(
        int $sessionId,
        int $team,
        bool $isWin,
        int $totalDamage,
        int $totalKills,
        string $timestampUtc,
        array $damageByHero,
        array $killsByHero
    ): string {
        $sb = [];
        $sb[] = "session_id=" . $sessionId;
        $sb[] = "team=" . $team;
        $sb[] = "is_win=" . ($isWin ? "1" : "0");
        $sb[] = "total_damage=" . $totalDamage;
        $sb[] = "total_kills=" . $totalKills;
        $sb[] = "timestamp_utc=" . $timestampUtc;

        // damage_by_hero
        $damageItems = [];
        if (isset($damageByHero['items']) && is_array($damageByHero['items'])) {
            foreach ($damageByHero['items'] as $item) {
                $damageItems[] = $item['key'] . ":" . $item['value'];
            }
            // Сортируем по ключу как в Unity
            usort($damageItems, function($a, $b) {
                return strcmp($a, $b);
            });
        }
        $sb[] = "damage_by_hero=" . implode(",", $damageItems);

        // kills_by_hero
        $killsItems = [];
        if (isset($killsByHero['items']) && is_array($killsByHero['items'])) {
            foreach ($killsByHero['items'] as $item) {
                $killsItems[] = $item['key'] . ":" . $item['value'];
            }
            // Сортируем по ключу
            usort($killsItems, function($a, $b) {
                return strcmp($a, $b);
            });
        }
        $sb[] = "kills_by_hero=" . implode(",", $killsItems);

        return implode("|", $sb);
    }

    /**
     * Для обратной совместимости
     */
    public function setData(Request $request)
    {
        return $this->saveStats(new SaveGameStatsRequest($request->all()));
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

        $leaderboard = $this->statService->getLeaderboard( $limit, $offset);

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




}
