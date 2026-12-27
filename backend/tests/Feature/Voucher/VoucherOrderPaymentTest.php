<?php

use App\Contracts\CreatesSnapPaymentToken;
use App\Models\PriceCategory;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Services\Voucher\VoucherOrderService;
use App\Support\VoucherDataBackfill;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;

/**
 * Buat pesanan voucher menunggu bayar milik Mitra baru.
 *
 * @param  array<string, mixed>  $attributes
 */
function makePayableVoucherOrder(array $attributes = []): VoucherOrder
{
    return VoucherOrder::factory()->create($attributes);
}

/**
 * Payload notifikasi Midtrans yang ditandatangani dengan server key aktif.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function voucherOrderNotificationPayload(VoucherOrder $order, string $transactionStatus, array $overrides = []): array
{
    $payload = array_merge([
        'order_id' => $order->order_code,
        'status_code' => '200',
        'gross_amount' => number_format($order->total_amount, 2, '.', ''),
        'transaction_id' => 'voucher-transaction-'.$order->id,
        'transaction_status' => $transactionStatus,
        'fraud_status' => 'accept',
    ], $overrides);

    $payload['signature_key'] = hash(
        'sha512',
        (string) $payload['order_id'].(string) $payload['status_code'].(string) $payload['gross_amount'].(string) config('midtrans.server_key'),
    );

    return $payload;
}

it('issues a snap token for a payable voucher order and stores it', function () {
    $order = makePayableVoucherOrder();

    $this->mock(CreatesSnapPaymentToken::class, function (MockInterface $mock) use ($order): void {
        $mock->shouldReceive('createTokenForVoucherOrder')
            ->once()
            ->withArgs(fn (VoucherOrder $argument): bool => $argument->is($order))
            ->andReturn('voucher-snap-token');
    });

    $this->postJson("/api/mitra/voucher-orders/{$order->order_code}/snap-token")
        ->assertOk()
        ->assertJsonPath('data.snap_token', 'voucher-snap-token')
        ->assertJsonPath('data.order_code', $order->order_code);

    expect($order->fresh()->snap_token)->toBe('voucher-snap-token');
});

it('refuses a snap token for an order that is no longer payable', function () {
    $order = VoucherOrder::factory()->paid()->create();

    $this->mock(CreatesSnapPaymentToken::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('createTokenForVoucherOrder');
    });

    $this->postJson("/api/mitra/voucher-orders/{$order->order_code}/snap-token")
        ->assertStatus(409)
        ->assertJsonPath('success', false);
});

it('issues exactly the ordered vouchers on a settlement notification', function () {
    $mitra = User::factory()->mitra()->create();
    $order = makePayableVoucherOrder(['user_id' => $mitra->id, 'quantity' => 5]);

    $this->postJson('/api/midtrans/notification', voucherOrderNotificationPayload($order, 'settlement'))
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    $order->refresh();

    expect($order->status)->toBe(VoucherOrder::STATUS_LUNAS)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->midtrans_transaction_id)->toBe('voucher-transaction-'.$order->id);

    $vouchers = Voucher::query()->where('voucher_order_id', $order->id)->get();
    $regulerPrice = (int) PriceCategory::query()->where('slug', 'reguler')->value('amount');

    expect($vouchers)->toHaveCount(5)
        ->and($vouchers->every(fn (Voucher $voucher): bool => $voucher->mitra_id === $mitra->id))->toBeTrue()
        ->and($vouchers->every(fn (Voucher $voucher): bool => $voucher->status === Voucher::STATUS_TERBIT))->toBeTrue()
        ->and($vouchers->every(fn (Voucher $voucher): bool => $voucher->price_category_slug === 'reguler'))->toBeTrue()
        ->and($vouchers->every(fn (Voucher $voucher): bool => $voucher->amount === $regulerPrice))->toBeTrue()
        ->and($vouchers->every(fn (Voucher $voucher): bool => str_starts_with($voucher->code, Voucher::codePrefixFor('reguler'))))->toBeTrue()
        ->and($vouchers->every(fn (Voucher $voucher): bool => mb_strlen($voucher->code) === Voucher::CODE_LENGTH))->toBeTrue()
        ->and($vouchers->pluck('code')->unique())->toHaveCount(5);
});

it('is idempotent when the settlement notification arrives twice', function () {
    $order = makePayableVoucherOrder(['quantity' => 5]);
    $payload = voucherOrderNotificationPayload($order, 'settlement');

    $this->postJson('/api/midtrans/notification', $payload)->assertSuccessful();
    $this->postJson('/api/midtrans/notification', $payload)->assertSuccessful();

    expect(Voucher::query()->where('voucher_order_id', $order->id)->count())->toBe(5)
        ->and($order->fresh()->status)->toBe(VoucherOrder::STATUS_LUNAS);
});

it('rejects a settlement notification whose amount does not match the order', function () {
    $order = makePayableVoucherOrder(['quantity' => 5]);

    $this->postJson('/api/midtrans/notification', voucherOrderNotificationPayload($order, 'settlement', [
        'gross_amount' => number_format($order->total_amount - 1, 2, '.', ''),
    ]))
        ->assertStatus(400)
        ->assertJsonPath('success', false);

    expect($order->fresh()->status)->toBe(VoucherOrder::STATUS_MENUNGGU)
        ->and(Voucher::query()->where('voucher_order_id', $order->id)->count())->toBe(0);
});

it('marks the order expired without issuing vouchers on an expire notification', function () {
    $order = makePayableVoucherOrder(['quantity' => 5]);

    $this->postJson('/api/midtrans/notification', voucherOrderNotificationPayload($order, 'expire'))
        ->assertSuccessful();

    expect($order->fresh()->status)->toBe(VoucherOrder::STATUS_KEDALUWARSA)
        ->and(Voucher::query()->where('voucher_order_id', $order->id)->count())->toBe(0);
});

it('hides voucher codes on the order status page until the order is paid', function () {
    $order = makePayableVoucherOrder(['quantity' => 5]);

    $this->getJson("/api/mitra/voucher-orders/{$order->order_code}")
        ->assertOk()
        ->assertJsonPath('data.status', VoucherOrder::STATUS_MENUNGGU)
        ->assertJsonCount(0, 'data.vouchers');

    $this->postJson('/api/midtrans/notification', voucherOrderNotificationPayload($order, 'settlement'))
        ->assertSuccessful();

    $response = $this->getJson("/api/mitra/voucher-orders/{$order->order_code}")
        ->assertOk()
        ->assertJsonPath('data.status', VoucherOrder::STATUS_LUNAS)
        ->assertJsonCount(5, 'data.vouchers');

    expect($response->json('data.vouchers.0.code'))->toBeString()->toHaveLength(Voucher::CODE_LENGTH);
});

it('issues vouchers when the gateway status is synced manually', function () {
    $order = makePayableVoucherOrder(['quantity' => 5]);

    $statusUrl = 'https://api.sandbox.midtrans.com/v2/'.rawurlencode($order->order_code).'/status';

    Http::fake([
        $statusUrl => Http::response([
            'order_id' => $order->order_code,
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'gross_amount' => (string) $order->total_amount,
        ], 200),
    ]);

    $this->postJson("/api/mitra/voucher-orders/{$order->order_code}/sync")
        ->assertOk()
        ->assertJsonPath('data.status', VoucherOrder::STATUS_LUNAS)
        ->assertJsonCount(5, 'data.vouchers');

    expect(Voucher::query()->where('voucher_order_id', $order->id)->count())->toBe(5);
});

it('rejects a manual sync whose gateway amount does not match the order', function () {
    $order = makePayableVoucherOrder(['quantity' => 5]);

    $statusUrl = 'https://api.sandbox.midtrans.com/v2/'.rawurlencode($order->order_code).'/status';

    Http::fake([
        $statusUrl => Http::response([
            'order_id' => $order->order_code,
            'transaction_status' => 'settlement',
            'gross_amount' => (string) ($order->total_amount - 1),
        ], 200),
    ]);

    $this->postJson("/api/mitra/voucher-orders/{$order->order_code}/sync")
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    expect($order->fresh()->status)->toBe(VoucherOrder::STATUS_MENUNGGU)
        ->and(Voucher::query()->where('voucher_order_id', $order->id)->count())->toBe(0);
});

it('expires an overdue pending order when it is opened', function () {
    $order = makePayableVoucherOrder(['expires_at' => now()->subMinute()]);

    $this->getJson("/api/mitra/voucher-orders/{$order->order_code}")
        ->assertOk()
        ->assertJsonPath('data.status', VoucherOrder::STATUS_KEDALUWARSA)
        ->assertJsonCount(0, 'data.vouchers');

    expect($order->fresh()->status)->toBe(VoucherOrder::STATUS_KEDALUWARSA)
        ->and(Voucher::query()->where('voucher_order_id', $order->id)->count())->toBe(0);
});

it('refuses a snap token once the payment deadline has passed', function () {
    $order = makePayableVoucherOrder(['expires_at' => now()->subMinute()]);

    $this->mock(CreatesSnapPaymentToken::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('createTokenForVoucherOrder');
    });

    $this->postJson("/api/mitra/voucher-orders/{$order->order_code}/snap-token")
        ->assertStatus(409);
});

it('expires overdue pending orders from the scheduled command', function () {
    $overdue = makePayableVoucherOrder(['expires_at' => now()->subMinutes(5)]);
    $active = makePayableVoucherOrder(['expires_at' => now()->addMinutes(30)]);
    $paid = VoucherOrder::factory()->paid()->create(['expires_at' => now()->subHour()]);

    $this->artisan('voucher-orders:expire')->assertSuccessful();

    expect($overdue->fresh()->status)->toBe(VoucherOrder::STATUS_KEDALUWARSA)
        ->and($active->fresh()->status)->toBe(VoucherOrder::STATUS_MENUNGGU)
        ->and($paid->fresh()->status)->toBe(VoucherOrder::STATUS_LUNAS);
});

it('returns 404 for an unknown voucher order code', function () {
    $this->getJson('/api/mitra/voucher-orders/TIDAK-ADA')->assertNotFound()->assertJsonPath('success', false);
    $this->postJson('/api/mitra/voucher-orders/TIDAK-ADA/sync')->assertNotFound()->assertJsonPath('success', false);
});

it('builds midtrans item details that add up to the order total', function () {
    $order = VoucherOrder::factory()->create(['quantity' => 10]);
    $order->items()->delete();
    $order->items()->createMany([
        ['price_category_slug' => 'reguler', 'quantity' => 5, 'unit_price' => 35000, 'cashback_per_voucher' => 2500],
        ['price_category_slug' => 'vip', 'quantity' => 5, 'unit_price' => 50000, 'cashback_per_voucher' => 2500],
    ]);
    $order->update(['total_amount' => 5 * 32500 + 5 * 47500]);

    config([
        'midtrans.server_key' => 'test-server-key',
        'midtrans.client_key' => 'test-client-key',
        'midtrans.is_production' => false,
    ]);
    Http::fake(['*/snap/v1/transactions' => Http::response(['token' => 'snap-token'])]);

    $this->postJson("/api/mitra/voucher-orders/{$order->order_code}/snap-token")->assertOk();

    Http::assertSent(function ($request) use ($order): bool {
        $payload = $request->data();
        $details = collect($payload['item_details']);
        $sum = $details->sum(fn (array $item): int => $item['price'] * $item['quantity']);

        return $details->pluck('price')->all() === [32500, 47500]
            && $sum === $order->total_amount
            && $payload['transaction_details']['gross_amount'] === $order->total_amount;
    });
});

it('issues reguler vouchers for a legacy order after backfill', function () {
    $order = VoucherOrder::factory()->create(['quantity' => 5]);
    $order->items()->delete();
    DB::table('voucher_orders')->where('id', $order->id)->update([
        'unit_price' => 35000,
        'cashback_per_voucher' => 0,
    ]);
    app(VoucherDataBackfill::class)->handle();

    app(VoucherOrderService::class)->markPaid($order->refresh());

    expect(Voucher::query()->where('voucher_order_id', $order->id)->where('price_category_slug', 'reguler')->count())->toBe(5);
});
