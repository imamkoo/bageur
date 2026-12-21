<?php

namespace App\Services\Midtrans;

use Illuminate\Support\Facades\Http;
use Midtrans\Config;
use Throwable;

final class MidtransReconciliationClient
{
    public function checkStatus(string $orderId): MidtransReconciliationResult
    {
        MidtransConfigurator::apply();

        $baseUrl = Config::getBaseUrl();
        $url = $baseUrl.'/v2/'.rawurlencode($orderId).'/status';
        $serverKey = (string) config('midtrans.server_key');

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->withOptions(['verify' => MidtransConfigurator::guzzleVerify()])
                ->get($url);
        } catch (Throwable $e) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Transport error: '.$e->getMessage()
            );
        }

        if ($response->status() === 404) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'not_found',
                errorMessage: 'Transaction not found on gateway'
            );
        }

        if (! $response->successful()) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Midtrans HTTP '.$response->status().': '.$response->body()
            );
        }

        /** @var array<string, mixed>|null $body */
        $body = $response->json();
        if (! is_array($body)) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Invalid gateway response body'
            );
        }

        if (! isset($body['order_id'])) {
            $statusCode = isset($body['status_code']) ? (string) $body['status_code'] : '';
            $statusMessage = isset($body['status_message']) && is_string($body['status_message'])
                ? mb_strtolower($body['status_message'])
                : '';

            // Midtrans membalas HTTP 200 dengan status_code 404 saat order tidak
            // ada di environment aktif (mis. transaksi lama dari sandbox).
            if ($statusCode === '404'
                || str_contains($statusMessage, "doesn't exist")
                || str_contains($statusMessage, 'not found')) {
                return new MidtransReconciliationResult(
                    orderId: $orderId,
                    status: 'not_found',
                    errorMessage: 'Transaction not found on gateway'
                );
            }

            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Gateway response order_id missing'
            );
        }

        if (mb_strtoupper((string) $body['order_id']) !== mb_strtoupper($orderId)) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                errorMessage: 'Gateway response order_id mismatch'
            );
        }

        $rawStatus = isset($body['transaction_status']) && is_string($body['transaction_status'])
            ? $body['transaction_status']
            : '';
        $fraudStatus = isset($body['fraud_status']) && is_string($body['fraud_status'])
            ? $body['fraud_status']
            : null;
        $observedAt = isset($body['transaction_time']) && is_string($body['transaction_time'])
            ? $body['transaction_time']
            : null;

        if ($rawStatus === '' || ! isset($body['gross_amount']) || ! is_numeric($body['gross_amount'])) {
            return new MidtransReconciliationResult(
                orderId: $orderId,
                status: 'error',
                rawStatus: $rawStatus ?: null,
                fraudStatus: $fraudStatus,
                observedAt: $observedAt,
                errorMessage: 'Gateway response missing a valid transaction_status or gross_amount'
            );
        }

        return new MidtransReconciliationResult(
            orderId: $orderId,
            status: $rawStatus,
            rawStatus: $rawStatus,
            fraudStatus: $fraudStatus,
            observedAt: $observedAt,
            grossAmount: (float) $body['gross_amount']
        );
    }
}
