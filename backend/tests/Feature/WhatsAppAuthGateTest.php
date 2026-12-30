<?php

use App\Models\User;

function authGateToken(User $user, array $abilities = ['peserta']): string
{
    return $user->createToken('feature-test', $abilities)->plainTextToken;
}

it('returns the logged in participant summary without private fields', function () {
    $user = User::factory()->create([
        'name' => 'Aisyah Peserta',
        'phone_number' => '6281234567890',
        'role' => 'buyer',
    ]);

    $this->withHeader('Authorization', 'Bearer '.authGateToken($user))
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.name', 'Aisyah Peserta')
        ->assertJsonPath('data.phone_number', '6281234567890')
        ->assertJsonPath('data.is_mitra', false)
        ->assertJsonMissingPath('data.email')
        ->assertJsonMissingPath('data.nik')
        ->assertJsonMissingPath('data.address');
});

it('marks a mitra account as mitra', function () {
    $user = User::factory()->mitra()->create(['name' => 'Mitra Bageur']);

    $this->withHeader('Authorization', 'Bearer '.authGateToken($user, ['peserta', 'mitra']))
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('data.name', 'Mitra Bageur')
        ->assertJsonPath('data.is_mitra', true);
});

it('rejects requests without a valid token', function () {
    $this->getJson('/api/auth/me')->assertUnauthorized();

    $this->withHeader('Authorization', 'Bearer token-tidak-valid')
        ->getJson('/api/auth/me')
        ->assertUnauthorized();
});

it('reports WhatsApp login as unavailable until configured', function () {
    config()->set('whatsapp.meta.business_phone', '');
    config()->set('whatsapp.driver', 'green_api');
    config()->set('whatsapp.green_api.url', '');
    config()->set('whatsapp.green_api.id_instance', '');
    config()->set('whatsapp.green_api.api_token', '');

    $this->getJson('/api/auth/whatsapp/status')
        ->assertOk()
        ->assertJsonPath('data.configured', false);
});

it('reports WhatsApp login as available with the official Meta reverse OTP number', function () {
    config()->set('whatsapp.meta.business_phone', '6281110002222');
    config()->set('whatsapp.driver', 'green_api');
    config()->set('whatsapp.green_api.url', '');
    config()->set('whatsapp.green_api.id_instance', '');
    config()->set('whatsapp.green_api.api_token', '');

    $this->getJson('/api/auth/whatsapp/status')
        ->assertOk()
        ->assertJsonPath('data.configured', true);
});

it('reports WhatsApp login as available when Green API text OTP is configured', function () {
    config()->set('whatsapp.meta.business_phone', '');
    config()->set('whatsapp.driver', 'green_api');
    config()->set('whatsapp.green_api.url', 'https://api.green-api.com');
    config()->set('whatsapp.green_api.id_instance', '123456');
    config()->set('whatsapp.green_api.api_token', 'green-token');

    $this->getJson('/api/auth/whatsapp/status')
        ->assertOk()
        ->assertJsonPath('data.configured', true);
});
