<?php

use App\Contracts\CreatesSnapPaymentToken;
use App\Models\District;
use App\Models\Registration;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;

function makeMidtransPendingRegistration(): Registration
{
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $registrationResponse = test()->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'email' => 'peserta@example.com',
        'phone_number' => '6281234567890',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    return Registration::query()
        ->where('registration_code', $registrationResponse->json('data.registration_code'))
        ->firstOrFail();
}

/**
 * Extract the order id from a Midtrans reconciliation fake URL of the form
 * `{base}/v2/{orderId}/status` (or `/expire`).
 */
function orderIdFromReconciliationUrl(Request $request): string
{
    $segments = explode('/', trim((string) parse_url($request->url(), PHP_URL_PATH), '/'));

    return rawurldecode($segments[1] ?? '');
}

it('validates snap token request input', function () {
    $this->postJson('/api/midtrans/snap-token', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['registration_code']);
});

it('returns not found when registration code does not exist', function () {
    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => 'UNKNOWN-CODE',
    ])
        ->assertNotFound()
        ->assertJsonPath('success', false);
});

it('rejects snap token when payment is already successful', function () {
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $registrationResponse = $this->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'email' => 'peserta@example.com',
        'phone_number' => '6281234567890',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    $code = $registrationResponse->json('data.registration_code');

    Registration::query()
        ->where('registration_code', $code)
        ->update(['payment_status' => 'success']);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $code,
    ])
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('returns snap token and client key for a pending registration', function () {
    $this->mock(CreatesSnapPaymentToken::class, function (MockInterface $mock) {
        $mock->shouldReceive('createTokenForRegistration')
            ->once()
            ->andReturn('test-snap-token-abc');
    });

    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $registrationResponse = $this->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'email' => 'peserta@example.com',
        'phone_number' => '6281234567890',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    $code = $registrationResponse->json('data.registration_code');

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $code,
    ])
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.snap_token', 'test-snap-token-abc')
        ->assertJsonPath('data.order_id', $code)
        ->assertJsonPath('data.client_key', config('midtrans.client_key'));

    $registration = Registration::query()->where('registration_code', $code)->firstOrFail();

    expect($registration->snap_token)->toBe('test-snap-token-abc')
        ->and($registration->midtrans_order_id)->toBe($code)
        ->and($registration->snap_token_expires_at)->not->toBeNull();
});

it('stores a payment deadline when a registration is created', function () {
    $registration = makeMidtransPendingRegistration();

    expect($registration->payment_expires_at)->not->toBeNull()
        ->and($registration->payment_expires_at->lessThanOrEqualTo($registration->created_at->copy()->addMinutes(60)))->toBeTrue();
});

it('anchors the snap expiry to the registration window instead of restarting it', function () {
    Queue::fake();

    $registration = makeMidtransPendingRegistration();
    $this->travel(30)->minutes();

    $captured = null;
    Http::fake([
        '*/snap/v1/transactions' => function (Request $request) use (&$captured) {
            $captured = $request->data();

            return Http::response(['token' => 'anchored-snap-token'], 200);
        },
    ]);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])->assertSuccessful();

    $expiry = $captured['expiry'] ?? null;

    expect($expiry)->not->toBeNull()
        ->and($expiry['unit'])->toBe('minutes')
        ->and($expiry['duration'])->toBeLessThanOrEqual(30);
});

it('blocks a new snap token after the payment window has passed', function () {
    Queue::fake();

    $registration = makeMidtransPendingRegistration();
    $this->travel(61)->minutes();

    Http::fake();

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    Http::assertNothingSent();
});

it('rejects Midtrans notifications with an invalid signature', function () {
    $this->postJson('/api/midtrans/notification', [
        'order_id' => 'ANY',
        'status_code' => '200',
        'gross_amount' => '10000',
        'signature_key' => 'invalid',
    ])
        ->assertStatus(400)
        ->assertJsonPath('success', false);
});

it('updates registration to success on a valid settlement notification', function () {
    $serverKey = (string) config('midtrans.server_key');

    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $registrationResponse = $this->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'email' => 'peserta@example.com',
        'phone_number' => '6281234567890',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    $code = $registrationResponse->json('data.registration_code');
    $total = (string) $registrationResponse->json('data.financial.total_payment');

    $signature = hash('sha512', $code.'200'.$total.$serverKey);

    $this->postJson('/api/midtrans/notification', [
        'order_id' => $code,
        'status_code' => '200',
        'gross_amount' => $total,
        'transaction_status' => 'settlement',
        'signature_key' => $signature,
    ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    expect(Registration::query()->where('registration_code', $code)->value('payment_status'))->toBe('success');
});

it('processes settlement after pending notification for the same gateway transaction', function () {
    Queue::fake();
    $serverKey = (string) config('midtrans.server_key');
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $registrationResponse = $this->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'email' => 'peserta@example.com',
        'phone_number' => '6281234567890',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    $code = $registrationResponse->json('data.registration_code');
    $total = (string) $registrationResponse->json('data.financial.total_payment');
    $signature = hash('sha512', $code.'200'.$total.$serverKey);

    foreach (['pending', 'settlement'] as $status) {
        $this->postJson('/api/midtrans/notification', [
            'order_id' => $code,
            'status_code' => '200',
            'gross_amount' => $total,
            'transaction_id' => 'midtrans-transaction-123',
            'transaction_status' => $status,
            'signature_key' => $signature,
        ])->assertSuccessful();
    }

    expect(Registration::query()->where('registration_code', $code)->value('payment_status'))->toBe('success');
});

it('syncs payment status via Midtrans Status API when settlement is returned', function () {
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $registrationResponse = $this->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'email' => 'peserta@example.com',
        'phone_number' => '6281234567890',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    $code = $registrationResponse->json('data.registration_code');

    $statusUrl = 'https://api.sandbox.midtrans.com/v2/'.rawurlencode($code).'/status';

    Http::fake([
        $statusUrl => Http::response([
            'order_id' => $code,
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
        ], 200),
    ]);

    $this->postJson('/api/midtrans/sync-status', [
        'registration_code' => $code,
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.payment_status', 'success');

    expect(Registration::query()->where('registration_code', $code)->value('payment_status'))->toBe('success');
});

it('acknowledges a valid notification for an order that belongs to another program', function () {
    $serverKey = (string) config('midtrans.server_key');
    $foreignOrderId = 'FOREIGN-PROGRAM-9999-FOREIGN-ORDER';
    $total = '40000';
    $signature = hash('sha512', $foreignOrderId.'200'.$total.$serverKey);

    $this->postJson('/api/midtrans/notification', [
        'order_id' => $foreignOrderId,
        'status_code' => '200',
        'gross_amount' => $total,
        'transaction_status' => 'settlement',
        'signature_key' => $signature,
    ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    expect(Registration::query()->where('registration_code', $foreignOrderId)->exists())->toBeFalse();
});

it('reuses a stored snap token instead of creating a duplicate order', function () {
    $registration = makeMidtransPendingRegistration();
    $registration->update([
        'midtrans_order_id' => $registration->paymentOrderId(),
        'snap_token' => 'stored-snap-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);

    $this->mock(CreatesSnapPaymentToken::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('createTokenForRegistration');
    });

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.snap_token', 'stored-snap-token')
        ->assertJsonPath('data.order_id', $registration->paymentOrderId());
});

it('creates and stores a fresh snap token when the stored token has expired', function () {
    $registration = makeMidtransPendingRegistration();
    $registration->update([
        'snap_token' => 'expired-snap-token',
        'snap_token_expires_at' => now()->subMinute(),
    ]);

    $this->mock(CreatesSnapPaymentToken::class, function (MockInterface $mock): void {
        $mock->shouldReceive('createTokenForRegistration')
            ->once()
            ->andReturn('fresh-snap-token');
    });

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.snap_token', 'fresh-snap-token');

    $registration->refresh();

    expect($registration->snap_token)->toBe('fresh-snap-token')
        ->and($registration->snap_token_expires_at)->not->toBeNull();
});

it('recovers from an existing Midtrans order id by expiring it and creating a new order', function () {
    Queue::fake();

    $registration = makeMidtransPendingRegistration();
    $oldOrderId = $registration->paymentOrderId();
    $grossAmount = (string) $registration->total_payment;

    Http::fake([
        '*/snap/v1/transactions' => Http::sequence()
            ->push([
                'error_messages' => ['transaction_details.order_id has already been taken'],
            ], 400)
            ->push(['token' => 'fresh-snap-token'], 200),
        '*/v2/*/status' => function (Request $request) use ($grossAmount) {
            static $call = 0;
            $call++;

            return Http::response([
                'order_id' => orderIdFromReconciliationUrl($request),
                'transaction_status' => $call === 1 ? 'pending' : 'expire',
                'gross_amount' => $grossAmount,
            ], 200);
        },
        '*/v2/*/expire' => function (Request $request) use ($grossAmount) {
            return Http::response([
                'order_id' => orderIdFromReconciliationUrl($request),
                'transaction_status' => 'expire',
                'gross_amount' => $grossAmount,
            ], 200);
        },
        '*/functions/v1/sync-event' => Http::response(['status' => 'applied'], 200),
    ]);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.snap_token', 'fresh-snap-token');

    $registration->refresh();

    expect($registration->snap_token)->toBe('fresh-snap-token')
        ->and($registration->midtrans_order_id)->not->toBe($oldOrderId)
        ->and($registration->midtrans_order_id)->toStartWith(strtoupper((string) config('services.hub.program')).'-R');
});

it('does not create a new payment when the existing order is already paid', function () {
    Queue::fake();

    $registration = makeMidtransPendingRegistration();
    $oldOrderId = $registration->paymentOrderId();
    $grossAmount = (string) $registration->total_payment;

    Http::fake([
        '*/snap/v1/transactions' => Http::response([
            'error_messages' => ['transaction_details.order_id has already been taken'],
        ], 400),
        '*/v2/*/status' => fn (Request $request) => Http::response([
            'order_id' => orderIdFromReconciliationUrl($request),
            'transaction_status' => 'settlement',
            'gross_amount' => $grossAmount,
        ], 200),
        '*/v2/*/expire' => Http::response([], 500),
    ]);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Pembayaran untuk pendaftaran ini sudah berhasil.');

    expect($registration->fresh()->payment_status)->toBe('success');

    Http::assertNotSent(fn ($request): bool => str_ends_with($request->url(), '/expire'));
});

it('does not create a new payment when the previous Midtrans status cannot be checked', function () {
    $registration = makeMidtransPendingRegistration();
    $oldOrderId = $registration->paymentOrderId();

    Http::fake([
        '*/snap/v1/transactions' => Http::response([
            'error_messages' => ['transaction_details.order_id has already been taken'],
        ], 400),
        '*/v2/*/status' => Http::response(['error' => 'gateway unavailable'], 500),
    ]);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])
        ->assertStatus(502)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Gagal memeriksa status pembayaran sebelumnya. Silakan coba lagi.');

    expect($registration->fresh()->midtrans_order_id)->toBeNull();

    Http::assertNotSent(fn ($request): bool => str_ends_with($request->url(), '/expire'));
});

it('matches a Midtrans notification to a rotated Midtrans order id', function () {
    Queue::fake();

    $registration = makeMidtransPendingRegistration();
    $orderId = strtoupper((string) config('services.hub.program')).'-R'.$registration->id.'-TESTWEB1';
    $registration->update(['midtrans_order_id' => $orderId]);

    $total = (string) $registration->total_payment;
    $serverKey = (string) config('midtrans.server_key');
    $signature = hash('sha512', $orderId.'200'.$total.$serverKey);

    $this->postJson('/api/midtrans/notification', [
        'order_id' => $orderId,
        'status_code' => '200',
        'gross_amount' => $total,
        'transaction_status' => 'settlement',
        'signature_key' => $signature,
    ])
        ->assertSuccessful()
        ->assertJsonPath('success', true);

    expect($registration->fresh()->payment_status)->toBe('success');
});

it('returns a clear configuration error when Midtrans keys are missing', function () {
    $registration = makeMidtransPendingRegistration();

    config()->set('midtrans.server_key', '');
    config()->set('midtrans.client_key', '');

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => $registration->registration_code,
    ])
        ->assertStatus(503)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Konfigurasi pembayaran (Midtrans) belum lengkap. Hubungi panitia.');
});
