<?php

use App\Models\District;
use App\Models\PageReservation;
use App\Models\Registration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function jejakaUnpaidDistrict(string $name, string $code): District
{
    return District::query()->create([
        'name' => $name,
        'code' => $code,
    ]);
}

function jejakaUnpaidRegistration(District $district, array $overrides = []): Registration
{
    Queue::fake();

    $response = test()->postJson('/api/register', array_merge([
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Peserta Telat Bayar',
        'email' => 'peserta@example.com',
        'phone_number' => '6281200000300',
        'school_name' => 'SMAN 8 Jakarta',
    ], $overrides))->assertCreated();

    return Registration::query()
        ->where('registration_code', $response->json('data.registration_code'))
        ->firstOrFail();
}

function ageJejakaUnpaidRegistration(Registration $registration, string $age = '-2 days'): void
{
    Registration::query()->whereKey($registration->id)->update([
        'created_at' => now()->modify($age),
    ]);
}

it('cancels an unpaid registration after the window and releases its seat', function () {
    $district = jejakaUnpaidDistrict('Gambir', '317104');
    $registration = jejakaUnpaidRegistration($district);
    $total = (int) $registration->total_payment;
    $orderId = strtoupper((string) config('services.hub.program')).'-R'.$registration->id.'-EXPIRED1';

    Registration::query()->whereKey($registration->id)->update([
        'midtrans_order_id' => $orderId,
        'snap_token' => 'stale-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);
    ageJejakaUnpaidRegistration($registration);

    Http::fake([
        '*/v2/*/status' => Http::response([
            'order_id' => $orderId,
            'transaction_status' => 'expire',
            'gross_amount' => (string) $total,
        ], 200),
    ]);

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    $registration->refresh();
    $reservation = PageReservation::query()->where('registration_id', $registration->id)->firstOrFail();

    expect($registration->payment_status)->toBe('canceled')
        ->and($reservation->status)->toBe('released')
        ->and($reservation->active_slot)->toBeNull()
        ->and(DB::table('payment_transitions')
            ->where('registration_id', $registration->id)
            ->where('source', 'unpaid_expiry')
            ->where('to_status', 'canceled')
            ->exists())->toBeTrue();
});

it('keeps the seat and records success when the gateway already received the payment', function () {
    $district = jejakaUnpaidDistrict('Menteng', '317105');
    $registration = jejakaUnpaidRegistration($district);
    $total = (int) $registration->total_payment;
    $orderId = strtoupper((string) config('services.hub.program')).'-R'.$registration->id.'-LATEPAY1';

    Registration::query()->whereKey($registration->id)->update([
        'midtrans_order_id' => $orderId,
        'snap_token' => 'stale-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);
    ageJejakaUnpaidRegistration($registration);

    Http::fake([
        '*/v2/*/status' => Http::response([
            'order_id' => $orderId,
            'transaction_status' => 'settlement',
            'gross_amount' => (string) $total,
        ], 200),
    ]);

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    $registration->refresh();
    $reservation = PageReservation::query()->where('registration_id', $registration->id)->firstOrFail();

    expect($registration->payment_status)->toBe('success')
        ->and($reservation->status)->toBe('paid')
        ->and($reservation->active_slot)->not->toBeNull();

    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/expire'));
});

it('leaves an unpaid registration alone while the gateway status is unknown', function () {
    $district = jejakaUnpaidDistrict('Senen', '317106');
    $registration = jejakaUnpaidRegistration($district);
    $orderId = strtoupper((string) config('services.hub.program')).'-R'.$registration->id.'-UNKNOWN1';

    Registration::query()->whereKey($registration->id)->update([
        'midtrans_order_id' => $orderId,
        'snap_token' => 'stale-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);
    ageJejakaUnpaidRegistration($registration);

    Http::fake([
        '*/v2/*/status' => Http::response(['error' => 'gateway down'], 500),
    ]);

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    $registration->refresh();
    $reservation = PageReservation::query()->where('registration_id', $registration->id)->firstOrFail();

    expect($registration->payment_status)->toBe('pending')
        ->and($reservation->status)->toBe('held')
        ->and(DB::table('payment_transitions')
            ->where('registration_id', $registration->id)
            ->where('source', 'unpaid_expiry')
            ->exists())->toBeFalse();
});

it('cancels an unpaid registration that never opened a payment without calling the gateway', function () {
    $district = jejakaUnpaidDistrict('Cempaka Putih', '317107');
    $registration = jejakaUnpaidRegistration($district);

    ageJejakaUnpaidRegistration($registration);

    Http::fake();

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    $registration->refresh();

    expect($registration->payment_status)->toBe('canceled')
        ->and($registration->midtrans_order_id)->toBeNull();

    Http::assertNothingSent();
});

it('does not touch registrations still inside the payment window', function () {
    $district = jejakaUnpaidDistrict('Johar Baru', '317108');
    $registration = jejakaUnpaidRegistration($district);

    Http::fake();

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    $registration->refresh();
    $reservation = PageReservation::query()->where('registration_id', $registration->id)->firstOrFail();

    expect($registration->payment_status)->toBe('pending')
        ->and($reservation->status)->toBe('held');

    Http::assertNothingSent();
});

it('is idempotent when the expiry command runs twice', function () {
    $district = jejakaUnpaidDistrict('Kemayoran', '317109');
    $registration = jejakaUnpaidRegistration($district);
    $total = (int) $registration->total_payment;
    $orderId = strtoupper((string) config('services.hub.program')).'-R'.$registration->id.'-TWICE1';

    Registration::query()->whereKey($registration->id)->update([
        'midtrans_order_id' => $orderId,
        'snap_token' => 'stale-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);
    ageJejakaUnpaidRegistration($registration);

    Http::fake([
        '*/v2/*/status' => Http::response([
            'order_id' => $orderId,
            'transaction_status' => 'expire',
            'gross_amount' => (string) $total,
        ], 200),
    ]);

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();
    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    expect(DB::table('payment_transitions')
        ->where('registration_id', $registration->id)
        ->where('source', 'unpaid_expiry')
        ->where('applied', true)
        ->count())->toBe(1);
});

it('supports a dry run without changing any registration', function () {
    $district = jejakaUnpaidDistrict('Sawah Besar', '317110');
    $registration = jejakaUnpaidRegistration($district);

    ageJejakaUnpaidRegistration($registration);

    Http::fake();

    $this->artisan('registrations:expire-unpaid', ['--dry-run' => true])
        ->expectsOutputToContain('Kandidat kedaluwarsa: 1')
        ->assertSuccessful();

    expect($registration->fresh()->payment_status)->toBe('pending');

    Http::assertNothingSent();
});

it('holds an unpaid seat for sixty minutes by default', function () {
    $district = jejakaUnpaidDistrict('Cempaka Putih', '317112');
    $registration = jejakaUnpaidRegistration($district);
    $total = (int) $registration->total_payment;
    $orderId = strtoupper((string) config('services.hub.program')).'-R'.$registration->id.'-SIXTY1';

    Registration::query()->whereKey($registration->id)->update([
        'midtrans_order_id' => $orderId,
        'snap_token' => 'stale-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);
    ageJejakaUnpaidRegistration($registration, '-59 minutes');

    Http::fake([
        '*/v2/*/status' => Http::response([
            'order_id' => $orderId,
            'transaction_status' => 'expire',
            'gross_amount' => (string) $total,
        ], 200),
    ]);

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    expect($registration->fresh()->payment_status)->toBe('pending');

    ageJejakaUnpaidRegistration($registration, '-61 minutes');

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    expect($registration->fresh()->payment_status)->toBe('canceled');
});

it('reports stale pending payments through the payment health command', function () {
    $district = jejakaUnpaidDistrict('Tanah Abang', '317111');
    $registration = jejakaUnpaidRegistration($district);

    ageJejakaUnpaidRegistration($registration);

    $this->artisan('ops:payment-health', ['--json' => true])
        ->expectsOutputToContain('"pending_stale": 1')
        ->assertSuccessful();
});
