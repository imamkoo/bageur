<?php

use App\Models\User;
use App\Models\WhatsAppOtpCode;
use App\Services\WhatsApp\WhatsAppSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

function fakeWhatsAppSender(): object
{
    $fake = new class implements WhatsAppSender
    {
        /** @var array<int, array{to: string, message: string}> */
        public array $texts = [];

        /** @var array<int, array{to: string, image: string, mime: string, caption: string}> */
        public array $images = [];

        public function sendText(string $phoneNumber, string $message): void
        {
            $this->texts[] = ['to' => $phoneNumber, 'message' => $message];
        }

        public function sendImage(string $phoneNumber, string $imageData, string $mimeType, string $caption): void
        {
            $this->images[] = ['to' => $phoneNumber, 'image' => $imageData, 'mime' => $mimeType, 'caption' => $caption];
        }
    };

    app()->instance(WhatsAppSender::class, $fake);

    return $fake;
}

function latestOtpCode(object $fake): string
{
    $message = end($fake->texts)['message'] ?? '';
    preg_match('/\b(\d{6})\b/', $message, $matches);

    return $matches[1] ?? '';
}

it('requests an OTP via WhatsApp and verifies it to create a participant account', function () {
    $fake = fakeWhatsAppSender();

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '0812-3456-7890'])
        ->assertOk()
        ->assertJsonPath('success', true);

    expect($fake->texts)->toHaveCount(1)
        ->and($fake->texts[0]['to'])->toBe('6281234567890')
        ->and($fake->texts[0]['message'])->toContain('Kode OTP');

    $code = latestOtpCode($fake);
    expect($code)->toMatch('/^\d{6}$/');

    $stored = WhatsAppOtpCode::query()->firstOrFail();
    expect($stored->phone_number)->toBe('6281234567890')
        ->and($stored->code_hash)->not->toBe($code)
        ->and(Hash::check($code, $stored->code_hash))->toBeTrue();

    $response = $this->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => '081234567890',
        'code' => $code,
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.phone_number', '6281234567890')
        ->assertJsonPath('data.is_mitra', false);

    $token = $response->json('data.token');
    expect($token)->toBeString()->not->toBeEmpty();

    $user = User::query()->where('phone_number', '6281234567890')->firstOrFail();
    expect($user->role)->toBe('buyer');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/participant/registrations')
        ->assertOk()
        ->assertJsonPath('success', true);
});

it('connects an existing mitra to WhatsApp OTP and grants mitra access', function () {
    $fake = fakeWhatsAppSender();
    $mitra = User::factory()->mitra()->create([
        'phone_number' => '6281112223333',
        'pin_hash' => '123456',
    ]);

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '6281112223333'])->assertOk();
    $code = latestOtpCode($fake);

    $response = $this->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => '6281112223333',
        'code' => $code,
    ])->assertOk()
        ->assertJsonPath('data.is_mitra', true);

    $token = $response->json('data.token');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/mitra/me')
        ->assertOk()
        ->assertJsonPath('data.phone_number', '6281112223333');

    $abilities = DB::table('personal_access_tokens')->where('tokenable_id', $mitra->id)->first()->abilities;
    expect(json_decode($abilities, true))->toContain('peserta', 'mitra');
});

it('never grants admin ability through WhatsApp OTP', function () {
    $fake = fakeWhatsAppSender();
    $admin = User::factory()->create([
        'role' => 'admin',
        'phone_number' => '6289990001111',
    ]);

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '6289990001111'])->assertOk();
    $code = latestOtpCode($fake);

    $response = $this->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => '6289990001111',
        'code' => $code,
    ])->assertOk()
        ->assertJsonPath('data.is_mitra', false);

    $abilities = json_decode(
        DB::table('personal_access_tokens')->where('tokenable_id', $admin->id)->first()->abilities,
        true,
    );

    expect($abilities)->toBe(['peserta']);
});

it('rejects a wrong OTP and locks the code after five attempts', function () {
    $fake = fakeWhatsAppSender();

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '081234567890'])->assertOk();
    $code = latestOtpCode($fake);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/whatsapp/verify-otp', [
            'phone' => '081234567890',
            'code' => '000000',
        ])->assertStatus(422);
    }

    $this->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => '081234567890',
        'code' => $code,
    ])->assertStatus(422);

    expect(WhatsAppOtpCode::query()->firstOrFail()->attempts)->toBe(5)
        ->and(User::query()->where('phone_number', '6281234567890')->exists())->toBeFalse();
});

it('rejects an expired OTP', function () {
    $fake = fakeWhatsAppSender();

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '081234567890'])->assertOk();
    $code = latestOtpCode($fake);

    WhatsAppOtpCode::query()->update(['expires_at' => now()->subMinute()]);

    $this->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => '081234567890',
        'code' => $code,
    ])->assertStatus(422);
});

it('throttles resend within 60 seconds and invalidates older codes', function () {
    $fake = fakeWhatsAppSender();

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '081234567890'])->assertOk();
    $firstCode = latestOtpCode($fake);

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '081234567890'])->assertStatus(429);

    $this->travel(61)->seconds();

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '081234567890'])->assertOk();
    $secondCode = latestOtpCode($fake);

    $this->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => '081234567890',
        'code' => $firstCode,
    ])->assertStatus(422);

    $this->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => '081234567890',
        'code' => $secondCode,
    ])->assertOk();
});

it('rejects an invalid phone number when requesting OTP', function () {
    fakeWhatsAppSender();

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => 'abc'])
        ->assertStatus(422);
});

it('revokes the session token on logout', function () {
    $fake = fakeWhatsAppSender();

    $this->postJson('/api/auth/whatsapp/request-otp', ['phone' => '081234567890'])->assertOk();
    $code = latestOtpCode($fake);
    $token = $this->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => '081234567890',
        'code' => $code,
    ])->json('data.token');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/auth/logout')
        ->assertOk();

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/participant/registrations')
        ->assertStatus(401);
});

it('still allows mitra PIN login', function () {
    User::factory()->mitra()->create([
        'phone_number' => '6281112223333',
        'pin_hash' => '123456',
    ]);

    $this->postJson('/api/mitra/login', [
        'phone' => '081112223333',
        'pin' => '123456',
    ])->assertOk()->assertJsonPath('success', true);
});
