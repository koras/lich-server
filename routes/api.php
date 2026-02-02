<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\YoomoneyController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\DamageController;
use App\Http\Controllers\SessionsGameController;
use App\Http\Controllers\StatController;

use App\Http\Controllers\AuthController;

// Sanctum маршруты
Route::prefix('auth')->group(function () {


    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/refresh', [AuthController::class, 'refresh']);

        // Дополнительные маршруты для управления токенами
        Route::post('/tokens', [AuthController::class, 'createTokenWithAbilities']);
        Route::get('/tokens', [AuthController::class, 'getUserTokens']);
        Route::delete('/tokens/{tokenId}', [AuthController::class, 'revokeToken']);
    });




});


Route::middleware('auth:sanctum')->group(function () {


    Route::get('profile', [StatController::class, 'me']);

    Route::post('sessions/start', [SessionsGameController::class, 'sessionsGame']);
    Route::post('feedback', [FeedbackController::class, 'feedback']);
    Route::post('event', [EventController::class, 'event']);
  //  Route::post('damage', [DamageController::class, 'setData']);
    Route::post('stats/final', [DamageController::class, 'setData']);




    Route::prefix('game')->group(function () {




        Route::prefix('stats')->group(function () {
            Route::get('/leaderboard', [StatController::class, 'leaderboard']);
            Route::get('/leaderboard-with-user', [StatController::class, 'leaderboardWithUserStats']);
            Route::get('/user-stats', [StatController::class, 'userStats']);
            Route::get('/user-stats/{userId}', [StatController::class, 'userStats']);
            Route::get('/user-history', [StatController::class, 'userGameHistory']);
            Route::get('/leaderboard-around-user', [StatController::class, 'leaderboardAroundUser']);
        });

        Route::get('/stats/top10', [StatController::class, 'top10']);
        Route::get('/stats/top10-centered', [StatController::class, 'top10Centered']);

        Route::post('/stats/save', [DamageController::class, 'saveStats']);
        // Для обратной совместимости
        Route::post('/stats/old', [DamageController::class, 'setData']);
        Route::get('/stats/leaderboard', [DamageController::class, 'leaderBoard']);
    });
});





//Route::group(['prefix' => 'yoomoney'], function () {
//
//    Route::get('redirect', [YoomoneyController::class, 'redirect']);
//    Route::get('notification', [YoomoneyController::class, 'notification']);
//    Route::match(['GET', 'POST'], 'payment-status', [YoomoneyController::class, 'paymentStatus'])
//        ->name('yoomoney.payment-status');
//    Route::post('webhook', [YoomoneyController::class, 'handleWebhook']);
//    Route::any('payments/callback', [YoomoneyController::class, 'paymentsCallback'])->name('payment.callback');
//    Route::post('process-payment', [YoomoneyController::class, 'processPayment'])->name('payment.process');
//    Route::get('process-payment', [YoomoneyController::class, 'processPaymentGet']);
//    Route::get('payment', [YoomoneyController::class, 'payment']);
//    Route::get('payment/info/{paymentId}', [YoomoneyController::class, 'getPaymentInfo']);
//    Route::any('payment/error', [YoomoneyController::class, 'paymentError'])->name('payment.error');
//});

