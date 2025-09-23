<?php

namespace App\Services;

use YooKassa\Client;

use YooKassa\Helpers\Random;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use YooKassa\Common\Exceptions\ApiException;
use YooKassa\Common\Exceptions\BadApiRequestException;
use App\Contracts\Models\PaymentInterface;
use YooKassa\Common\Exceptions\ForbiddenException;
use YooKassa\Common\Exceptions\InternalServerError;
use YooKassa\Common\Exceptions\NotFoundException;
use YooKassa\Common\Exceptions\ResponseProcessingException;
use YooKassa\Common\Exceptions\TooManyRequestsException;
use YooKassa\Common\Exceptions\UnauthorizedException;
use Illuminate\Support\Facades\Log;
use \YooKassa\Model\Payment\ConfirmationType;

use App\Contracts\Services\YoomoneyServiceInterface;

class YoomoneyService implements YoomoneyServiceInterface
{
    private $shopId;
    private $secretKey;
    const RETURN_URL = '/api/yoomoney/payments/callback';
    private $urlCallback;
    private $guzzleClient;

    /**
     * https://git.yoomoney.ru/projects/SDK/repos/yookassa-sdk-php/browse/README.md
     * https://git.yoomoney.ru/projects/SDK/repos/yookassa-android-sdk/browse
     * @param Client $client
     */
    public function __construct(private readonly PaymentInterface $payment)
    {
        $this->shopId = config('yookassa.shop_id');
        $this->secretKey = config('yookassa.secret_key');

        $this->urlCallback = config('yookassa.shop_domain') . self::RETURN_URL;
        $this->client = new Client();
        $this->client->setAuth($this->shopId, $this->secretKey);
    }



    public function payment($params)
    {
        if (empty($params['token'])) {
            throw new \InvalidArgumentException('Payment token is required');
        }


        if (empty($params['amount'])) {
            throw new \InvalidArgumentException('Amount is required');
        }

        $amountValue = number_format((float) $params['amount'], 2, '.', ''); // совпадает с суммой в чеке
        $idempotenceKey = bin2hex(random_bytes(16));


        // https://chatgpt.com/c/6848b8bf-a05c-8012-8bbc-3110d3803832
        $idempotenceKey = uniqid('', true);
        $paymentData = [
            'amount' => [
                'value' => number_format($params['amount'], 2, '.', ''),
                'currency' => 'RUB',
            ],
            'payment_token' => $params['token'],
            'confirmation' => [
                'type' => 'redirect',
                'return_url' => 'yourapp://payment-return',
            ],
            'capture' => true,
            'description' => "Покупка {$params['count']} подсказок",
            'metadata' => [
                'user_id' => $params['user_id'],
                'count' => $params['count'],
            ],

            'receipt' => [
                // укажи один контакт: либо email, либо phone
                'customer' => [
                    'email' => 'kos6476@yandex.ru',
                    // 'phone' => '+79991112233',
                ],
                // если используете кассу — подставь из конфигурации корректный код системы налогообложения
                'tax_system_code' => (int) (config('yookassa.tax_system_code') ?? 1),
                'items' => [[
                    'description'     => 'Подсказки (цифровая услуга)',
                    'quantity'        => '1.00',
                    'amount'          => ['value' => $amountValue, 'currency' => 'RUB'],
                    'vat_code'        => (int) (config('yookassa.vat_code') ?? 1), // 1 — без НДС
                    'payment_subject' => 'service',          // предмет расчёта
                    'payment_mode'    => 'full_prepayment',  // способ расчёта
                ]],
            ],
        ];

        Log::info('----- Новый платёж ----');
        Log::info('-----paymentData ----',$paymentData);
        try {
            $response = $this->client->createPayment($paymentData, $idempotenceKey);
            $this->savePayment($response, $paymentData);
            Log::debug('YooKassa full response', [
                'response' => $response->jsonSerialize(),
                'payment_status' => $response->getStatus(),
            ]);

            $status = $response->getStatus();

            $responseData = [
                'status' => $status,
                'payment_id' => $response->getId(),
            ];

            Log::info('----- статус ----',$responseData);
            if ($status === 'pending') {
                $confirmation = $response->getConfirmation();
                if (!$confirmation || !$confirmation->getConfirmationUrl()) {
                    throw new \RuntimeException('Платеж ожидает подтверждения, но confirmation_url отсутствует');
                }
                $responseData['confirmation_url'] = $confirmation->getConfirmationUrl();
            }

            // Возвращаем структуру, которую ожидает фронтенд
            return [
                'success' => true,
                'data' => $responseData
            ];


        } catch (BadApiRequestException $e) {
            Log::error('YooKassa Bad Request: ' . $e->getMessage());
            throw new \RuntimeException('Ошибка в запросе к ЮKassa: ' . $e->getMessage());
        } catch (ForbiddenException $e) {
            Log::error('YooKassa Forbidden: ' . $e->getMessage());
            throw new \RuntimeException('Доступ запрещен: проверьте shopId и secretKey');
        } catch (NotFoundException $e) {
            Log::error('YooKassa Not Found: ' . $e->getMessage());
            throw new \RuntimeException('Ресурс не найден');
        } catch (ResponseProcessingException $e) {
            Log::error('YooKassa Response Processing Error: ' . $e->getMessage());
            throw new \RuntimeException('Ошибка обработки ответа от ЮKassa');
        } catch (TooManyRequestsException $e) {
            Log::error('YooKassa Too Many Requests: ' . $e->getMessage());
            throw new \RuntimeException('Слишком много запросов к ЮKassa');
        } catch (UnauthorizedException $e) {
            Log::error('YooKassa Unauthorized: ' . $e->getMessage());
            throw new \RuntimeException('Ошибка авторизации в ЮKassa');
        } catch (InternalServerError $e) {
            Log::error('YooKassa Internal Server Error: ' . $e->getMessage());
            throw new \RuntimeException('Внутренняя ошибка сервера ЮKassa');
        } catch (ApiException $e) {
            Log::error('YooKassa API Error: ' . $e->getMessage());
            throw new \RuntimeException('Ошибка API ЮKassa');
        } catch (\Exception $e) {
            Log::error('Unexpected error in YooKassa payment: ' . $e->getMessage()  .'  '. $e->getCode());
            throw new \RuntimeException('Неожиданная ошибка при обработке платежа');
        }

    }


    public function paymentStatus(array $params = []): array
    {
        Log::info('paymentStatus');
        Log::info('-------------------------------------------------------------------------------------------------------------------------');
        $paymentId = $params['payment_id'] ?? $params['paymentId'] ?? null;
        Log::info('paymentStatus',$params );
        if (!$paymentId) {
            Log::error('payment_id_required', );
            return ['success' => false, 'error' => 'payment_id_required'];
        }

        try {
            $payment = $this->client->getPaymentInfo($paymentId); // метод SDK
            $data    = $payment->jsonSerialize();
            $status  = $payment->getStatus();

            // необязательно, но удобно: обновим запись в БД, если есть
            try {
                if (method_exists($this->payment, 'where')) {
                    $this->payment->where('response_id', $paymentId)->update([
                        'payment_status' => $status,
                        'income_amount'  => $data['income_amount']['value'] ?? null,
                        'amount'         => $data['amount']['value'] ?? null,
                        'currency'       => $data['amount']['currency'] ?? 'RUB',
                        'payment_method' => $data['payment_method']['type'] ?? null,
                        'first6'         => $data['payment_method']['card']['first6'] ?? null,
                        'last4'          => $data['payment_method']['card']['last4'] ?? null,
                        'test_mode'      => $data['test'] ?? false,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to update payment row', ['payment_id' => $paymentId, 'e' => $e->getMessage()]);
            }

            // минимальный ответ для твоего Flutter-поллинга
            $response = [
                'success' => true,
                'data' => [
                    'payment_id' => $arr['id'] ?? $paymentId,
                    'status'     => $status, // pending | waiting_for_capture | succeeded | canceled
                    'paid'       => $arr['paid'] ?? null,
                    'amount'     => $arr['amount']['value'] ?? null,
                    'currency'   => $arr['amount']['currency'] ?? null,
                ]
            ];
            Log::warning('response', $response);

            return $response;

        } catch (NotFoundException $e) {
            return ['success' => false, 'error' => 'payment_not_found'];
        } catch (UnauthorizedException $e) {
            return ['success' => false, 'error' => 'unauthorized'];
        } catch (TooManyRequestsException $e) {
            return ['success' => false, 'error' => 'rate_limited'];
        } catch (ApiException|\Throwable $e) {
            Log::error('paymentStatus error: '.$e->getMessage(), ['payment_id' => $paymentId]);
            return ['success' => false, 'error' => 'internal_error'];
        }
    }


    /**
     * Сохраняет данные платежа в базу
     */
    private function savePayment($response, array $paymentData): PaymentInterface
    {
        try {
            $responseArray = $response->jsonSerialize();

            return $this->payment-> createFromYooKassaResponse($responseArray, $paymentData);

        } catch (\Exception $e) {
            Log::error('Failed to save payment: ' . $e->getMessage(), [
                'response_id' => $response->getId() ?? 'unknown',
                'exception' => $e
            ]);

            // Продолжаем выполнение, даже если не удалось сохранить в базу
            throw new \RuntimeException('Ошибка сохранения платежа: ' . $e->getMessage());
        }
    }
    // Обработка возврата пользователя после оплаты
    public function callback(Request $request)
    {
        $paymentId = $request->input('paymentId');

        if (empty($paymentId)) {
            Log::error('Callback called without paymentId', $request->all());
            return redirect()->route('payment.error')->with('error', 'Неверные параметры платежа');
        }

        try {
            // 1. Проверяем статус платежа через API ЮKassa
            $paymentInfo = $this->yoomoneyService->getPaymentInfo($paymentId);

            // 2. Обрабатываем результат
            if ($paymentInfo['status'] === 'succeeded') {
                // Платеж успешен
                return redirect()->route('payment.success')
                    ->with('payment', $paymentInfo);
            } else {
                // Платеж в другом статусе (waiting_for_capture, pending, canceled)
                return redirect()->route('payment.process')
                    ->with('payment', $paymentInfo);
            }

        } catch (\Exception $e) {
            Log::error('Payment callback error: ' . $e->getMessage(), [
                'paymentId' => $paymentId,
                'exception' => $e
            ]);

            return redirect()->route('payment.error')
                ->with('error', 'Ошибка при проверке статуса платежа');
        }
    }


    public function getPaymentInfo($paymentId = 0)
    {
        Log::info('Payment callback error: ' . $paymentId);
        return [$paymentId];
    }


    private function normalizePaymentMethod(string $method): string
    {
        return str_replace('PaymentMethod.', '', $method);
    }
}
