<?php

use App\Models\User;
use App\Models\Voucher;
use App\Support\IndonesianPhone;

function tokenMitraUser(string $phone = '081200000101'): User
{
    return User::factory()->create([
        'phone_number' => IndonesianPhone::normalizeWhatsAppTarget($phone),
        'pin_hash' => '123456',
    ]);
}

it('issues a bearer token that authenticates mitra endpoints', function () {
    $user = tokenMitraUser();
    $voucher = Voucher::factory()->create(['mitra_id' => $user->id]);

    $token = $this->postJson('/api/mitra/login', [
        'phone' => '081200000101',
        'pin' => '123456',
    ])->assertOk()->json('data.token');

    expect($token)->toBeString()->not->toBeEmpty();

    $this->withToken($token)
        ->getJson('/api/mitra/me')
        ->assertOk()
        ->assertJsonPath('data.phone_number', $user->phone_number);

    $this->withToken($token)
        ->postJson('/api/mitra/my-vouchers')
        ->assertOk()
        ->assertJsonPath('data.0.code', $voucher->code);
});

it('revokes the token on logout', function () {
    $user = tokenMitraUser();
    $token = $this->postJson('/api/mitra/login', [
        'phone' => '081200000101',
        'pin' => '123456',
    ])->json('data.token');

    $this->withToken($token)->postJson('/api/mitra/logout')->assertOk();

    expect($user->tokens()->count())->toBe(0);

    // Guard yang sama menyimpan user dari request sebelumnya di app test yang sama.
    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/mitra/me')->assertUnauthorized();
});

it('prefers the bearer token over an existing web session', function () {
    $mitra = tokenMitraUser();
    $voucher = Voucher::factory()->create(['mitra_id' => $mitra->id]);
    $admin = User::factory()->create(['role' => 'admin']);

    $token = $this->postJson('/api/mitra/login', [
        'phone' => '081200000101',
        'pin' => '123456',
    ])->json('data.token');

    $this->actingAs($admin)
        ->withToken($token)
        ->postJson('/api/mitra/my-vouchers')
        ->assertOk()
        ->assertJsonPath('data.0.code', $voucher->code);
});

it('rejects an invalid bearer token instead of falling back to pin validation', function () {
    $this->withToken('token-tidak-valid')
        ->postJson('/api/mitra/my-vouchers')
        ->assertUnauthorized();
});

it('rejects a peserta token on mitra endpoints', function () {
    $peserta = User::factory()->create();
    $token = $peserta->createToken('whatsapp-otp', ['peserta'])->plainTextToken;

    $this->withToken($token)->getJson('/api/mitra/me')->assertForbidden();
    $this->withToken($token)->postJson('/api/mitra/my-vouchers')->assertUnauthorized();
    $this->withToken($token)->postJson('/api/mitra/logout')->assertForbidden();

    // Token Peserta tidak ikut dicabut oleh endpoint Mitra.
    expect($peserta->tokens()->count())->toBe(1);
});

it('still accepts phone and pin for legacy clients', function () {
    $user = tokenMitraUser();
    $voucher = Voucher::factory()->create(['mitra_id' => $user->id]);

    $this->postJson('/api/mitra/my-vouchers', [
        'phone' => '081200000101',
        'pin' => '123456',
    ])->assertOk()->assertJsonPath('data.0.code', $voucher->code);
});
