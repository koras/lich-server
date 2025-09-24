<?php

namespace App\Http\Controllers;

use App\Contracts\Services\EventServiceInterface;
use Illuminate\Http\Request;

class EventController
{
    public function __construct(public EventServiceInterface $eventService)
    {
    }

    public function event(Request $request)
    {
        return $this->eventService->event($request);
    }

    public function analytics(Request $request)
    {
        $sanitizedFrom = $this->sanitizeDateInput($request->query('from'));
        $sanitizedTo = $this->sanitizeDateInput($request->query('to'));

        $chartData = $this->eventService->getEventAnalytics($sanitizedFrom, $sanitizedTo);

        $filters = [
            'from' => $sanitizedFrom ?? $chartData['from'],
            'to' => $sanitizedTo ?? $chartData['to'],
        ];

        return view('events.analytics', [
            'chartData' => $chartData,
            'filters' => $filters,
        ]);
    }

    private function sanitizeDateInput(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
