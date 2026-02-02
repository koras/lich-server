<?php

namespace App\Services;

use App\Contracts\Models\GameSessionsInterface;
use App\Contracts\Services\DamageServiceInterface;
use App\Contracts\Services\SessionsGameServiceInterface;
class SessionsGameService implements SessionsGameServiceInterface
{
    public function __construct(public GameSessionsInterface $gameSessions)
    {
    }
    public function getGameSession($request): GameSessionsInterface
    {
        return $this->gameSessions->create([
            'user_id'    => $request->user_id,
            'game'       => $request->game,
            'started_at' => now(),
            'status'     => $request->status ?? "started",
        ]);
    }
}
