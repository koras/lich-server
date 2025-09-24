<?php

namespace App\Services;

use App\Contracts\Models\AppEventInterface;
use App\Contracts\Services\EventServiceInterface;
use Carbon\Carbon;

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
            ->select(['user_id', 'level', 'created_at'])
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

        return [
            'series' => $series,
            'from' => $fromDate->format('Y-m-d'),
            'to' => $toDate->format('Y-m-d'),
            'daily_unique' => [
                'dates' => $dailyUnique->keys()->values()->toArray(),
                'counts' => $dailyUnique->values()->toArray(),
            ],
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
            $parsedTo = Carbon::now()->endOfDay();
            $parsedFrom = $parsedTo->copy()->subDays(6)->startOfDay();
        } elseif ($parsedFrom !== null && $parsedTo === null) {
            $parsedTo = Carbon::now()->endOfDay();
        } elseif ($parsedFrom === null && $parsedTo !== null) {
            $parsedFrom = $parsedTo->copy()->subDays(6)->startOfDay();
        }

        if ($parsedFrom->greaterThan($parsedTo)) {
            [$parsedFrom, $parsedTo] = [$parsedTo->copy()->startOfDay(), $parsedFrom->copy()->endOfDay()];
        }

        return [$parsedFrom, $parsedTo];
    }

    private function parseDateInput(?string $value, bool $startOfDay): ?Carbon
    {
        $normalized = $this->normalizeDateInput($value);

        if ($normalized === null) {
            return null;
        }

        $parsed = $this->tryParseExactFormat($normalized) ?? $this->tryParseLoose($normalized);

        if ($parsed === null) {
            return null;
        }

        return $startOfDay ? $parsed->startOfDay() : $parsed->endOfDay();
    }

    private function tryParseExactFormat(string $value): ?Carbon
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function tryParseLoose(string $value): ?Carbon
    {
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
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
