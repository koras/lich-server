<?php

namespace App\Services;

use App\Contracts\Models\AppEventInterface;
use App\Contracts\Services\EventServiceInterface;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class EventService implements EventServiceInterface
{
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
        ]);
    }

    public function getEventAnalytics(?string $from = null, ?string $to = null): array
    {
        [$fromDate, $toDate] = $this->resolveRange($from, $to);

        $events = $this->appEvent->newQuery()
            ->select(['user_id', 'level', 'event_type', 'created_at'])
            ->whereNotNull('user_id')
            ->whereNotNull('created_at')
            ->whereBetween('created_at', [$fromDate, $toDate])
            ->orderBy('created_at')
            ->get();

        $series = $events
            ->groupBy('user_id')
            ->map(function ($userEvents, $userId) {
                $data = $userEvents->map(function ($event) {
                    return [
                        $event->created_at->format('Y-m-d H:i'),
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
            ->groupBy(fn ($event) => $event->created_at->format('Y-m-d'))
            ->sortKeys()
            ->map(fn ($dayEvents) => $dayEvents->pluck('user_id')->unique()->count());

        $hourlyCounts = $this->buildHourlyCounts($events, $fromDate, $toDate);
        $levelDistribution = $this->buildLevelDistribution($events);

        return [
            'series' => $series,
            'from' => $fromDate->format('Y-m-d'),
            'to' => $toDate->format('Y-m-d'),
            'daily_unique' => [
                'dates' => $dailyUnique->keys()->values()->toArray(),
                'counts' => $dailyUnique->values()->toArray(),
            ],
            'hourly_counts' => $hourlyCounts,
            'level_distribution' => $levelDistribution,
        ];
    }

    private function buildHourlyCounts(Collection $events, Carbon $from, Carbon $to): array
    {
        if ($events->isEmpty()) {
            return [
                'labels' => [],
                'counts' => [],
            ];
        }

        $countsByHour = $events
            ->groupBy(fn ($event) => $event->created_at->copy()->startOfHour()->format('Y-m-d H:00'))
            ->map(fn ($hourEvents) => $hourEvents->count());

        $start = $from->copy()->startOfHour();
        $end = $to->copy()->endOfHour();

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
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveRange(?string $from, ?string $to): array
    {
        $parsedTo = $this->parseDateInput($to, false);
        $parsedFrom = $this->parseDateInput($from, true);

        if ($parsedFrom === null && $parsedTo === null) {
            $parsedTo = Carbon::now(config('app.timezone'))->endOfDay();
            $parsedFrom = $parsedTo->copy()->subDays(6)->startOfDay();
        } elseif ($parsedFrom !== null && $parsedTo === null) {
            $parsedTo = Carbon::now(config('app.timezone'))->endOfDay();
        } elseif ($parsedFrom === null && $parsedTo !== null) {
            $parsedFrom = $parsedTo->copy()->subDays(6)->startOfDay();
        }

        if ($parsedFrom->greaterThan($parsedTo)) {
            [$parsedFrom, $parsedTo] = [$parsedTo->copy()->startOfDay(), $parsedFrom->copy()->endOfDay()];
        }

        return [$parsedFrom->copy(), $parsedTo->copy()];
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

    private function normalizeDateInput(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
