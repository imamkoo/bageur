<?php

use App\Services\Midtrans\MidtransReconciliationClient;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'midtrans.server_key' => 'test-server-key',
        'midtrans.client_key' => 'test-client-key',
        'midtrans.is_production' => false,
    ]);
});

it('classifies a Midtrans 404 body as not found even when HTTP is 200', function (): void {
    Http::fake([
        '*/v2/ORDER-1/status' => Http::response([
            'status_code' => '404',
            'status_message' => "Transaction doesn't exist.",
            'id' => 'd55af0f4-3ede-42a7-927c-3b74d9dfabeb',
        ]),
    ]);

    $result = app(MidtransReconciliationClient::class)->checkStatus('ORDER-1');

    expect($result->status)->toBe('not_found');
});

it('keeps a mismatched order id as an error', function (): void {
    Http::fake([
        '*/v2/ORDER-1/status' => Http::response([
            'status_code' => '200',
            'order_id' => 'ORDER-LAIN',
            'transaction_status' => 'pending',
        ]),
    ]);

    $result = app(MidtransReconciliationClient::class)->checkStatus('ORDER-1');

    expect($result->status)->toBe('error');
});

it('reads a matching pending transaction normally', function (): void {
    Http::fake([
        '*/v2/ORDER-1/status' => Http::response([
            'status_code' => '200',
            'order_id' => 'ORDER-1',
            'transaction_status' => 'pending',
            'gross_amount' => '10000.00',
        ]),
    ]);

    $result = app(MidtransReconciliationClient::class)->checkStatus('ORDER-1');

    expect($result->status)->toBe('pending');
});
