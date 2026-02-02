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

    public function damage(Request $request)
    {
      //  return $this->eventService->event($request);
    }





    public function analytics(Request $request)
    {
        $rawFrom = $this->sanitizeDateInput($request->query('from'));
        $rawTo = $this->sanitizeDateInput($request->query('to'));

        $chartData = $this->eventService->getEventAnalytics($rawFrom, $rawTo);

        return view('events.analytics', [
            'chartData' => $chartData,
            'filters' => [
                'from' => $rawFrom ?? $chartData['from'],
                'to' => $rawTo ?? $chartData['to'],
            ],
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
