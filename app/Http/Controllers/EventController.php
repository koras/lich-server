<?php

namespace App\Http\Controllers;

use App\Contracts\Services\EventServiceInterface;
use Carbon\Carbon;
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
        $defaultTo = Carbon::now();
        $defaultFrom = $defaultTo->copy()->subDays(6);

        $chartData = $this->eventService->getEventAnalytics(
            $request->query('from', $defaultFrom->format('Y-m-d')),
            $request->query('to', $defaultTo->format('Y-m-d'))
        );

        return view('events.analytics', [
            'chartData' => $chartData,
        ]);
    }
}
