<?php

namespace App\Services;
use Illuminate\Support\Facades\DB;
use App\Contracts\Models\DamageInterface;
use App\Contracts\Services\DamageServiceInterface;

use App\Contracts\Models\GameSessionsInterface;


class DamageService implements DamageServiceInterface
{
    private $model;
    private $gameSessions;

    public function __construct(DamageInterface $model,
                                GameSessionsInterface $gameSessions)
    {
        $this->model = $model;
        $this->gameSessions = $gameSessions;
    }


    public function setData( $data)
    {
        $this->model->send($data->all());
    }

    /**
     * @return GameSessionsInterface
     */
    public function getGameSession($request): GameSessionsInterface
    {
        return $this->sessions->create([
            'user_id'    => $request->user_id,
            'game'       => $request->game,
            'started_at' => now(),
            'status'     => 'started',
        ]);
    }


    public function getStat($request)
    {
        return [123123];
    }



    public function sum($sessionId)
    {
        DB::transaction(function () use ($sessionId) {
            $sum = DB::table('damage')
                ->where('session_id', $sessionId)
                ->sum('power');

            DB::table('game_sessions')
                ->where('id', $sessionId)
                ->update([
                    'status' => 'finished',
                    'ended_at' => now(),
                    'total_damage' => $sum,
                    'updated_at' => now(),
                ]);
        });
    }
    /**
     * Обновляет игровую сессию
     */
    private function updateGameSession(array $data)
    {
        // Преобразуем ISO 8601 дату в формат MySQL
        $endedAt = $this->convertIsoToMysqlDateTime($data['timestamp_utc']);

        return $this->gameSessions->updateOrCreate(
            ['id' => $data['session_id']],
            [
                'status' => 'finished',
                'ended_at' => $endedAt,
                'total_damage' => $data['total_damage'],
                'user_id' => $data['user_id'],
                'total_kills' => $data['total_kills'],
                'is_win' => $data['is_win'],
                'game' => $data['game']??'',
                'team' => $data['team'],
                'updated_at' => now(),
            ]
        );
    }

    /**
     * Преобразует ISO 8601 дату в формат MySQL DATETIME
     */
    private function convertIsoToMysqlDateTime(string $isoDate): string
    {
        try {
            // Создаем объект DateTime из ISO строки
            $dateTime = new \DateTime($isoDate);
            // Преобразуем в формат MySQL (Y-m-d H:i:s)
            return $dateTime->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            // В случае ошибки используем текущее время
            Log::warning('Failed to parse ISO date, using current time', [
                'iso_date' => $isoDate,
                'error' => $e->getMessage()
            ]);
            return now()->format('Y-m-d H:i:s');
        }
    }
    /**
     * Обработка статистики игры
     */
    public function processGameStats(array $data): array
    {
      //  return DB::transaction(function () use ($data) {
            // 1. Обновляем или создаем сессию
            $session = $this->updateGameSession($data);

            // 2. Сохраняем детализированную статистику
            $damageDetails = $this->saveDamageDetails($data, $session->id);
            $killDetails = $this->saveKillDetails($data, $session->id);

            // 3. Обновляем общие суммы в сессии
            $this->updateSessionTotals($session->id, $data);

            return [
                'session_id' => $session->id,
                'damage_details' => $damageDetails,
                'kill_details' => $killDetails,
            ];
       // });
    }

    /**
     * Обновляет итоговые значения в сессии
     */
    private function updateSessionTotals(int $sessionId, array $data): void
    {
        // Преобразуем дату в формат MySQL
        $endedAt = $this->convertIsoToMysqlDateTime($data['timestamp_utc']);

        // Используем массовое обновление с уже преобразованной датой
        $this->gameSessions->where('id', $sessionId)->update([
            'total_damage' => $data['total_damage'],
            'total_kills' => $data['total_kills'],
            'ended_at' => $endedAt, // Уже преобразовано в MySQL формат
            'status' => 'finished',
            'updated_at' => now(),
        ]);
    }
    /**
     * Сохраняет детализацию по убийствам
     */
    private function saveKillDetails(array $data, int $sessionId): array
    {
        $killsByHero = json_decode($data['kills_by_hero_json'], true);
        $details = [];

        if (isset($killsByHero['items']) && is_array($killsByHero['items'])) {
            foreach ($killsByHero['items'] as $item) {
                $detail = $this->model->create([
                    'session_id' => $sessionId,
                    'type' => 'kill',
                    'hero_type' => $item['key'],
                    'power' => $item['value'], // количество убийств
                    'created_at' => $data['timestamp_utc'],
                ]);
                $details[] = $detail;
            }
        }

        return $details;
    }
    /**
     * Сохраняет детализацию по урону
     */
    private function saveDamageDetails(array $data, int $sessionId): array
    {
        $damageByHero = json_decode($data['damage_by_hero_json'], true);
        $details = [];

        if (isset($damageByHero['items']) && is_array($damageByHero['items'])) {
            foreach ($damageByHero['items'] as $item) {
                $detail = $this->model->create([
                    'session_id' => $sessionId,
                    'type' => 'damage',
                    'hero_type' => $item['key'],
                    'power' => $item['value'],
                    'created_at' => $data['timestamp_utc'],
                ]);
                $details[] = $detail;
            }
        }

        return $details;
    }

}
