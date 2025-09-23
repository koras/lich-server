<?php

namespace App\Models;

use App\Contracts\Models\PaymentInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment  extends Model implements PaymentInterface
{
    use HasFactory;

    protected $table = 'payment';

    protected $with = [];

    protected $fillable = [
        'user_id',
        'count',
        'amount',
        'first6',
        'last4',
        'card_type',
        'currency',
        'response_id',
        'payment_status',
        'payment_method',
        'description',
        'income_amount',
        'test_mode'
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at'
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'income_amount' => 'decimal:2',
        'count' => 'integer',
        'test_mode' => 'boolean'
    ];

    public function send(array $params)
    {
        return self::create($params);
    }

    /**
     * Создает запись о платеже на основе ответа от YooKassa
     */
    public static function createFromYooKassaResponse(array $response, array $paymentData): self
    {
        $paymentMethod = $response['payment_method'] ?? [];
        $cardInfo = $paymentMethod['card'] ?? [];

        return self::create([
            'user_id' => $response['metadata']['user_id'] ?? $paymentData['metadata']['user_id'] ?? null,
            'count' => $response['metadata']['count'] ?? $paymentData['metadata']['count'] ?? 0,
            'amount' => $response['amount']['value'] ?? 0,
            'first6' => $cardInfo['first6'] ?? null,
            'last4' => $cardInfo['last4'] ?? null,
            'card_type' => $cardInfo['card_type'] ?? null,
            'currency' => $response['amount']['currency'] ?? 'RUB',
            'response_id' => $response['id'] ?? null,
            'payment_status' => $response['status'] ?? 'unknown',
            'payment_method' => $paymentMethod['type'] ?? null,
            'income_amount' => $response['income_amount']['value'] ?? null,
            'test_mode' => $response['test'] ?? false
        ]);
    }

    public static function updateFromYooKassaResponse(array $response): int
    {
        $paymentMethod = $response['payment_method'] ?? [];
        $cardInfo = $paymentMethod['card'] ?? [];

        return self::where('response_id', $response['id'] ?? null)->update([
            'payment_status' => $response['status'] ?? 'unknown',
            'income_amount'  => $response['income_amount']['value'] ?? null,
            'amount'         => $response['amount']['value'] ?? null,
            'currency'       => $response['amount']['currency'] ?? 'RUB',
            'payment_method' => $paymentMethod['type'] ?? null,
            'first6'         => $cardInfo['first6'] ?? null,
            'last4'          => $cardInfo['last4'] ?? null,
            'test_mode'      => $response['test'] ?? false,
        ]);
    }
}
