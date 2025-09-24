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
        $toDate = $this->resolveEndDate($to);
        $fromDate = $this->resolveStartDate($from, $toDate);

        if ($fromDate->greaterThan($toDate)) {
            [$fromDate, $toDate] = [$toDate->copy()->startOfDay(), $fromDate->copy()->endOfDay()];
        }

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

    private function resolveEndDate(?string $date): Carbon
    {
        $value = $this->normalizeDateInput($date);

        if ($value === null) {
            return Carbon::now();
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->endOfDay();
        } catch (\Throwable) {
            try {
                return Carbon::parse($value)->endOfDay();
            } catch (\Throwable) {
                return Carbon::now();
            }
        }
    }

    private function resolveStartDate(?string $date, Carbon $reference): Carbon
    {
        $value = $this->normalizeDateInput($date);

        if ($value === null) {
            return $reference->copy()->subDays(6)->startOfDay();
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (\Throwable) {
            try {
                return Carbon::parse($value)->startOfDay();
            } catch (\Throwable) {
                return $reference->copy()->subDays(6)->startOfDay();
            }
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
