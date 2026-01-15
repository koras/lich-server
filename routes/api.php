<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\YoomoneyController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\EventController;

use App\Http\Controllers\AuthController;

// Sanctum маршруты
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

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

Route::post('feedback', [FeedbackController::class, 'feedback']);
Route::post('event', [EventController::class, 'event']);



