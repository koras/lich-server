<?php

namespace App\Http\Controllers;

//use App\Contracts\Services\DamageServiceInterface;
use Illuminate\Http\Request;

use App\Contracts\Services\SessionsGameServiceInterface;
class SessionsGameController
{
    public function __construct(private SessionsGameServiceInterface $sessionsGameservice)
    {

    }


    public function sessionsGame(Request $request)
    {
        return response()->json([
            'success' => true,
            'message' => 'User session registered',
            'data' => $this->sessionsGameservice->getGameSession($request)
        ], 201);

    }

}
