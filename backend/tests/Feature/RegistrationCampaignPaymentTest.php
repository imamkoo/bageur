<?php

use App\Contracts\CreatesSnapPaymentToken;
use App\Models\District;
use App\Models\PageReservation;
use App\Models\Registration;
use App\Models\User;
use App\Services\Campaign\RegistrationCampaignService;
use App\Services\Midtrans\SnapTokenService;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;

it('generates snap token using community payment_order_id when registration_code is null', function () {
    $this->mock(CreatesSnapPaymentToken::class, function (MockInterface $mock) {
        $mock->shouldReceive('createTokenForRegistration')
            ->once()
            ->withArgs(fn (Registration $reg) => $reg->paymentOrderId() === 'G449-COM-TEST-001')
            ->andReturn('test-community-snap-token');
    });

    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $reg = Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Komunitas',
        'phone_number' => '6281234567891',
        'school_name' => 'Komunitas Literasi Gambir',
        'registration_code' => null,
        'payment_order_id' => 'G449-COM-TEST-001',
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => 'G449-COM-TEST-001',
    ])
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.snap_token', 'test-community-snap-token')
        ->assertJsonPath('data.order_id', 'G449-COM-TEST-001');
});

it('resolves midtrans webhook notification by payment_order_id', function () {
    $serverKey = (string) config('midtrans.server_key');
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $reg = Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Komunitas Webhook',
        'phone_number' => '6281234567892',
        'school_name' => 'Komunitas Webhook',
        'registration_code' => null,
        'payment_order_id' => 'G449-COM-NOTIF-001',
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $orderId = 'G449-COM-NOTIF-001';
    $total = '30000';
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

    expect($reg->fresh()->payment_status)->toBe('success');
});

it('rejects midtrans notification when gross_amount does not match community registration total', function () {
    $serverKey = (string) config('midtrans.server_key');
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $reg = Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Mismatch',
        'phone_number' => '6281234567893',
        'school_name' => 'Komunitas Mismatch',
        'registration_code' => null,
        'payment_order_id' => 'G449-COM-MISMATCH-001',
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $orderId = 'G449-COM-MISMATCH-001';
    $tamperedAmount = '20000';
    $signature = hash('sha512', $orderId.'200'.$tamperedAmount.$serverKey);

    $this->postJson('/api/midtrans/notification', [
        'order_id' => $orderId,
        'status_code' => '200',
        'gross_amount' => $tamperedAmount,
        'transaction_status' => 'settlement',
        'signature_key' => $signature,
    ])
        ->assertStatus(400)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Jumlah pembayaran tidak cocok.');

    expect($reg->fresh()->payment_status)->toBe('pending');
});

it('syncs community payment status via midtrans status api using payment_order_id', function () {
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $reg = Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Sync',
        'phone_number' => '6281234567894',
        'school_name' => 'Komunitas Sync',
        'registration_code' => null,
        'payment_order_id' => 'G449-COM-SYNC-001',
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $orderId = 'G449-COM-SYNC-001';
    $statusUrl = 'https://api.sandbox.midtrans.com/v2/'.rawurlencode($orderId).'/status';

    Http::fake([
        $statusUrl => Http::response([
            'order_id' => $orderId,
            'gross_amount' => '30000.00',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
        ], 200),
    ]);

    $this->postJson('/api/midtrans/sync-status', [
        'registration_code' => $orderId,
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.payment_status', 'success');

    expect($reg->fresh()->payment_status)->toBe('success');
});

it('rejects snap token request for community payment order after campaign is closed', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    app(RegistrationCampaignService::class)->close($admin);

    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Terlambat',
        'phone_number' => '6281234567895',
        'school_name' => 'Komunitas Terlambat',
        'registration_code' => null,
        'payment_order_id' => 'G449-COM-CLOSED-001',
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => 'G449-COM-CLOSED-001',
    ])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Pendaftaran telah ditutup. Pembayaran tidak dapat diproses.');
});

it('rejects snap token request when registration is already canceled', function () {
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $reg = Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Batal Snap',
        'phone_number' => '6281234567897',
        'school_name' => 'Komunitas Batal Snap',
        'registration_code' => null,
        'payment_order_id' => 'G449-COM-CANCELED-001',
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'canceled',
    ]);

    $this->postJson('/api/midtrans/snap-token', [
        'registration_code' => 'G449-COM-CANCELED-001',
    ])
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('builds snap token payload using paymentOrderId as transaction order_id', function () {
    Http::fake([
        '*/snap/v1/transactions' => Http::response(['token' => 'snap-token-real-com'], 200),
    ]);

    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $reg = Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Snap Payload',
        'phone_number' => '6281234567898',
        'school_name' => 'Komunitas Snap Payload',
        'registration_code' => null,
        'payment_order_id' => 'G449-COM-PAYLOAD-001',
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $token = (new SnapTokenService)->createTokenForRegistration($reg);

    expect($token)->toBe('snap-token-real-com');

    Http::assertSent(function ($request) {
        return ($request->data()['transaction_details']['order_id'] ?? null) === 'G449-COM-PAYLOAD-001';
    });
});

it('routes late successful community payment on canceled registration to needs_review without allocating pages', function () {
    $serverKey = (string) config('midtrans.server_key');
    $district = District::query()->create([
        'name' => 'Gambir',
        'code' => '310003',
    ]);

    $reg = Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'UMUM',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Batal Sukses Nanti',
        'phone_number' => '6281234567896',
        'school_name' => 'Komunitas Batal',
        'registration_code' => null,
        'payment_order_id' => 'G449-COM-LATE-001',
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'canceled',
        'payment_exception_reason' => 'campaign_closed',
    ]);

    $orderId = 'G449-COM-LATE-001';
    $total = '30000';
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

    $reg->refresh();
    expect($reg->payment_status)->toBe('payment_exception_needs_review')
        ->and($reg->payment_exception_reason)->toBe('campaign_close_late_settlement_needs_review')
        ->and($reg->page_number)->toBeNull()
        ->and(PageReservation::where('registration_id', $reg->id)->count())->toBe(0);
});
