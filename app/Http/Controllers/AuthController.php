<?php

namespace App\Http\Controllers;
use App\Models\User;
class AuthController extends Controller
{

    public function getToken()
    {
        $user = User::find(1);
        $token = $user->createToken('token-name')->plainTextToken;

// Или с разрешениями
        $token = $user->createToken('token-name', ['server:update'])->plainTextToken;
        return response()->json([$token])
    }

}
