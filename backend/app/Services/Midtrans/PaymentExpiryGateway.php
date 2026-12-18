<?php

namespace App\Services\Midtrans;

use Illuminate\Support\Facades\Http;
use Midtrans\Config;
use Throwable;

final class PaymentExpiryGateway
{
    public function __construct(private readonly MidtransReconciliationClient $reconciliationClient) {}

    public function expire(string $orderId): MidtransReconciliationResult
    {
        MidtransConfigurator::apply();

        $url = Config::getBaseUrl().'/v2/'.rawurlencode($orderId).'/expire';
        $serverKey = (string) config('midtrans.server_key');

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->withOptions(['verify' => MidtransConfigurator::guzzleVerify()])
                ->post($url);
        } catch (Throwable $exception) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Transport error: '.$exception->getMessage(),
            );
        }

        if ($response->status() === 404) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'not_found',
                errorMessage: 'Transaction not found on gateway',
            );
        }

        if (! $response->successful()) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Midtrans HTTP '.$response->status().': '.$response->body(),
            );
        }

        /** @var array<string, mixed>|null $body */
        $body = $response->json();
        if (! is_array($body)) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Invalid gateway response body',
            );
        }

        $rawStatus = isset($body['transaction_status']) && is_string($body['transaction_status'])
            ? $body['transaction_status']
            : '';
        if ($rawStatus === '') {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Gateway response missing transaction_status',
            );
        }

        return $this->reconciliationClient->checkStatus($orderId);
    }
}
