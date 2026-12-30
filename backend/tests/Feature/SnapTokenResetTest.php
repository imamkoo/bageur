<?php

use App\Models\District;
use App\Models\Registration;
use Illuminate\Support\Facades\Queue;

function jejakaSnapResetDistrict(string $name, string $code): District
{
    return District::query()->create([
        'name' => $name,
        'code' => $code,
    ]);
}

function jejakaSnapResetRegistration(District $district, array $overrides = []): Registration
{
    Queue::fake();

    $response = test()->postJson('/api/register', array_merge([
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Uji Reset JEJAKA',
        'email' => 'peserta@example.com',
        'phone_number' => '6281100000301',
        'school_name' => 'SMAN 60 Jakarta',
    ], $overrides))->assertCreated();

    return Registration::query()
        ->where('registration_code', $response->json('data.registration_code'))
        ->firstOrFail();
}

it('reports midtrans mode and cached snap tokens through the payment health command', function () {
    $district = jejakaSnapResetDistrict('Jatinegara', '317201');
    $registration = jejakaSnapResetRegistration($district);

    Registration::query()->whereKey($registration->id)->update([
        'snap_token' => 'stale-sandbox-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);

    $this->artisan('ops:payment-health', ['--json' => true])
        ->expectsOutputToContain('"midtrans_mode": "sandbox"')
        ->expectsOutputToContain('"snap_tokens_cached": 1')
        ->assertSuccessful();
});

it('keeps snap tokens when run without --force', function () {
    $district = jejakaSnapResetDistrict('Kemayoran', '317202');
    $registration = jejakaSnapResetRegistration($district);

    Registration::query()->whereKey($registration->id)->update([
        'snap_token' => 'stale-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);

    $this->artisan('payments:reset-snap-tokens')
        ->expectsOutputToContain('Mode uji (dry-run)')
        ->assertSuccessful();

    expect($registration->fresh()->snap_token)->toBe('stale-token');
});

it('resets snap tokens only for pending registrations when forced', function () {
    $district = jejakaSnapResetDistrict('Kebon Jeruk', '317203');
    $pending = jejakaSnapResetRegistration($district);

    $paid = jejakaSnapResetRegistration($district, [
        'name' => 'Uji Reset Paid',
        'email' => 'peserta@example.com',
        'phone_number' => '6281100000302',
    ]);

    Registration::query()->whereKey($pending->id)->update([
        'snap_token' => 'pending-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);

    Registration::query()->whereKey($paid->id)->update([
        'payment_status' => 'success',
        'snap_token' => 'paid-token',
        'snap_token_expires_at' => now()->addHour(),
    ]);

    $this->artisan('payments:reset-snap-tokens', ['--force' => true])
        ->assertSuccessful();

    expect($pending->fresh()->snap_token)->toBeNull()
        ->and($pending->fresh()->snap_token_expires_at)->toBeNull()
        ->and($paid->fresh()->snap_token)->toBe('paid-token');
});
