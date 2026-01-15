<?php

namespace App\Services;

use App\Contracts\Models\AppEventInterface;
use App\Contracts\Services\EventServiceInterface;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class EventService implements EventServiceInterface
{
    private const STORAGE_TIME_OFFSET_HOURS = 3;

    public function __construct(private AppEventInterface $appEvent)
    {
    }

    public function event($request)
    {
        $this->appEvent->create([
            'user_id' => $request->user_id,
            'event_type' => $request->event_type,
            'event_data' => $request->event_data,
            'device_info' => $request->device_info,
            'level' => $request->level ?? '',
            'game' => $request->game ?? 'alchemy',
        ]);
    }

    public function getEventAnalytics(?string $from = null, ?string $to = null,  ?string $game = 'alchemy'): array
    {
        [$queryFrom, $queryTo, $displayFrom, $displayTo] = $this->resolveRange($from, $to);

        $events = $this->appEvent->newQuery()
            ->select(['user_id', 'level', 'event_type', 'created_at'])

            ->where('level' ,'!=',0)
            ->where('level' ,'!=',1)
            ->where('game' ,'=',$game)

            ->whereNotNull('user_id')
            ->whereNotNull('created_at')
            ->whereBetween('created_at', [$queryFrom, $queryTo])
            ->orderBy('created_at')
            ->get();

        $series = $events
            ->groupBy('user_id')
            ->map(function ($userEvents, $userId) {
                $data = $userEvents->map(function ($event) {
                    $localTimestamp = $this->shiftToLocal($event->created_at);

                    return [
                        $localTimestamp->format('Y-m-d H:i'),
                        (int) $event->level,
                    ];
                })->values()->toArray();

                return [
                    'name' => (string) $userId,
                    'type' => 'line',
                    'smooth' => true,
                    'showSymbol' => true,
                    'symbolSize' => 8,
                    'emphasis' => ['focus' => 'series'],
                    'data' => $data,
                ];
            })
            ->values()
            ->toArray();

        $dailyUnique = $events
            ->groupBy(function ($event) {
                return $this->shiftToLocal($event->created_at)->format('Y-m-d');
            })
            ->sortKeys()
            ->map(fn ($dayEvents) => $dayEvents->pluck('user_id')->unique()->count());

        $hourlyCounts = $this->buildHourlyCounts($events, $displayFrom, $displayTo);
        $levelDistribution = $this->buildLevelDistribution($events);

        return [
            'series' => $series,
            'from' => $displayFrom->format('Y-m-d'),
            'to' => $displayTo->format('Y-m-d'),
            'daily_unique' => [
                'dates' => $dailyUnique->keys()->values()->toArray(),
                'counts' => $dailyUnique->values()->toArray(),
            ],
            'hourly_counts' => $hourlyCounts,
            'level_distribution' => $levelDistribution,
        ];
    }

    private function buildHourlyCounts(Collection $events, Carbon $displayFrom, Carbon $displayTo): array
    {
        if ($events->isEmpty()) {
            return [
                'labels' => [],
                'counts' => [],
            ];
        }

        $countsByHour = $events
            ->groupBy(function ($event) {
                $local = $this->shiftToLocal($event->created_at);

                return $local->copy()->startOfHour()->format('Y-m-d H:00');
            })
            ->map(fn ($hourEvents) => $hourEvents->count());

        $start = $displayFrom->copy()->startOfHour();
        $end = $displayTo->copy()->endOfHour();

        $labels = [];
        $counts = [];

        foreach (CarbonPeriod::create($start, '1 hour', $end) as $hour) {
            $label = $hour->format('Y-m-d H:00');
            $labels[] = $label;
            $counts[] = (int) ($countsByHour[$label] ?? 0);
        }

        return [
            'labels' => $labels,
            'counts' => $counts,
        ];
    }

    private function buildLevelDistribution(Collection $events): array
    {
        $filteredEvents = $events
            ->whereIn('event_type', ['level_start', 'level_complete', 'items_merged'])
            ->filter(fn ($event) => $event->level !== null && $event->level !== '' && is_numeric($event->level));

        $maxLevelsByUser = $filteredEvents
            ->groupBy('user_id')
            ->map(fn ($userEvents) => (int) $userEvents->max('level'));

        if ($maxLevelsByUser->isEmpty()) {
            return [
                'levels' => [],
                'counts' => [],
                'percentages' => [],
            ];
        }

        $totalPlayers = $maxLevelsByUser->count();

        $distribution = $maxLevelsByUser
            ->groupBy(fn ($level) => $level)
            ->sortKeys()
            ->map(function ($players, $level) use ($totalPlayers) {
                $count = $players->count();

                return [
                    'level' => (int) $level,
                    'count' => $count,
                    'percentage' => round(($count / $totalPlayers) * 100, 2),
                ];
            })
            ->values();

        return [
            'levels' => $distribution->pluck('level')->toArray(),
            'counts' => $distribution->pluck('count')->toArray(),
            'percentages' => $distribution->pluck('percentage')->toArray(),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon}
     */
    private function resolveRange(?string $from, ?string $to): array
    {
        $displayTo = $this->parseDateInput($to, false);
        $displayFrom = $this->parseDateInput($from, true);

        if ($displayFrom === null && $displayTo === null) {
            $displayTo = Carbon::now(config('app.timezone'))->endOfDay();
            $displayFrom = $displayTo->copy()->subDays(6)->startOfDay();
        } elseif ($displayFrom !== null && $displayTo === null) {
            $displayTo = Carbon::now(config('app.timezone'))->endOfDay();
        } elseif ($displayFrom === null && $displayTo !== null) {
            $displayFrom = $displayTo->copy()->subDays(6)->startOfDay();
        }

        if ($displayFrom->greaterThan($displayTo)) {
            [$displayFrom, $displayTo] = [$displayTo->copy()->startOfDay(), $displayFrom->copy()->endOfDay()];
        }

        $queryFrom = $this->shiftToStorage($displayFrom);
        $queryTo = $this->shiftToStorage($displayTo);

        return [$queryFrom, $queryTo, $displayFrom, $displayTo];
    }

    private function parseDateInput(?string $value, bool $startOfDay): ?Carbon
    {
        $normalized = $this->normalizeDateInput($value);

        if ($normalized === null) {
            return null;
        }

        $timezone = config('app.timezone') ?: date_default_timezone_get();

        try {
            $carbon = Carbon::createFromFormat('Y-m-d', $normalized, $timezone);
        } catch (\Throwable) {
            try {
                $carbon = Carbon::parse($normalized, $timezone);
            } catch (\Throwable) {
                return null;
            }
        }

        return $startOfDay ? $carbon->copy()->startOfDay() : $carbon->copy()->endOfDay();
    }

    private function shiftToLocal(Carbon $timestamp): Carbon
    {
        return $timestamp->copy()->addHours(static::STORAGE_TIME_OFFSET_HOURS);
    }

    private function shiftToStorage(Carbon $timestamp): Carbon
    {
        return $timestamp->copy()->subHours(static::STORAGE_TIME_OFFSET_HOURS);
    }

    private function normalizeDateInput(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
