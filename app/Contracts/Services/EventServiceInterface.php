<?php

namespace App\Contracts\Services;

interface EventServiceInterface
{
    /**
     * Persist incoming event data.
     *
     * @param mixed $request
     * @return void
     */
    public function event($request);

    /**
     * Retrieve analytics-ready event data grouped by user within the given range.
     *
     * @param string|null $from
     * @param string|null $to
     * @return array
     */
    public function getEventAnalytics(?string $from = null, ?string $to = null): array;
}
