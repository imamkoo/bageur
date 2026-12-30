<?php

use App\Models\User;
use App\Models\WhatsAppOtpCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('whatsapp.meta.business_phone', '6281110002222');
    config()->set('whatsapp.meta.verify_token', 'verify-token-test');
    config()->set('whatsapp.meta.app_secret', 'app-secret-test');
    config()->set('whatsapp.meta.phone_number_id', '');
    config()->set('whatsapp.meta.access_token', '');
});

function reverseOtpWebhookPayload(string $from, string $text): array
{
    return [
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => '123',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'messages' => [[
                        'from' => $from,
                        'id' => 'wamid.test',
                        'timestamp' => (string) time(),
                        'type' => 'text',
                        'text' => ['body' => $text],
                    ]],
                ],
            ]],
        ]],
    ];
}

function sendReverseOtpWebhook($test, array $payload, ?string $signature = null)
{
    $body = json_encode($payload);
    $signature ??= 'sha256='.hash_hmac('sha256', $body, 'app-secret-test');

    return $test->call('POST', '/api/webhooks/whatsapp/meta', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $signature,
    ], $body);
}

it('logs in a participant via reverse OTP webhook without typing a code', function () {
    $start = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '0812-3456-7890'])
        ->assertOk()
        ->assertJsonPath('success', true);

    $code = $start->json('data.code');
    $pollToken = $start->json('data.token');

    expect($code)->toMatch('/^[A-Z0-9]{6}$/')
        ->and($start->json('data.phone'))->toBe('6281234567890')
        ->and($start->json('data.wa_url'))->toContain('https://wa.me/6281110002222')
        ->and($start->json('data.wa_url'))->toContain(rawurlencode('MASUK '.$code))
        ->and($start->json('data.qr_data_url'))->toStartWith('data:image/png;base64,')
        ->and($start->json('data.expires_in'))->toBe(600);

    $stored = WhatsAppOtpCode::query()->firstOrFail();
    expect($stored->channel)->toBe('reverse')
        ->and($stored->poll_token_hash)->toBe(hash('sha256', $pollToken))
        ->and($stored->code_hash)->not->toBe($code);

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$pollToken)
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281234567890', 'MASUK '.$code))
        ->assertOk()
        ->assertJsonPath('status', 'ok');

    $status = $this->getJson('/api/auth/whatsapp/reverse/status?token='.$pollToken)
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.phone_number', '6281234567890')
        ->assertJsonPath('data.is_mitra', false);

    $token = $status->json('data.token');
    expect($token)->toBeString()->not->toBeEmpty();

    $user = User::query()->where('phone_number', '6281234567890')->firstOrFail();
    expect($user->role)->toBe('buyer');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/participant/registrations')
        ->assertOk()
        ->assertJsonPath('success', true);

    // Token polling hanya bisa dipakai sekali setelah terkonfirmasi.
    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$pollToken)
        ->assertOk()
        ->assertJsonPath('data.status', 'expired');
});

it('does not reply on WhatsApp unless the confirmation reply is enabled', function () {
    Http::fake();
    config()->set('whatsapp.meta.phone_number_id', '123');
    config()->set('whatsapp.meta.access_token', 'token');

    $start = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])->assertOk();
    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281234567890', 'MASUK '.$start->json('data.code')))->assertOk();

    Http::assertNothingSent();

    config()->set('whatsapp.meta.confirm_reply_enabled', true);

    $this->travel(16)->seconds();

    $second = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])->assertOk();
    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281234567890', 'MASUK '.$second->json('data.code')))->assertOk();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/messages'));
});

it('does not confirm when the WhatsApp sender phone does not match', function () {
    $start = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])->assertOk();
    $code = $start->json('data.code');
    $pollToken = $start->json('data.token');

    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('628999888777', 'MASUK '.$code))->assertOk();

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$pollToken)
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');
});

it('does not confirm with a wrong code and locks the challenge after five attempts', function () {
    $start = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])->assertOk();
    $code = $start->json('data.code');
    $pollToken = $start->json('data.token');

    for ($i = 0; $i < 5; $i++) {
        sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281234567890', 'MASUK ABCDEF'))->assertOk();
    }

    expect(WhatsAppOtpCode::query()->firstOrFail()->attempts)->toBe(5);

    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281234567890', 'MASUK '.$code))->assertOk();

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$pollToken)
        ->assertOk()
        ->assertJsonPath('data.status', 'expired');
});

it('rejects webhook calls with an invalid signature', function () {
    $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])->assertOk();

    sendReverseOtpWebhook(
        $this,
        reverseOtpWebhookPayload('6281234567890', 'MASUK ABCDEF'),
        'sha256='.str_repeat('0', 64)
    )->assertForbidden();
});

it('verifies the Meta webhook subscription token', function () {
    $this->get('/api/webhooks/whatsapp/meta?hub_mode=subscribe&hub_verify_token=verify-token-test&hub_challenge=challenge-123')
        ->assertOk()
        ->assertSee('challenge-123');

    $this->get('/api/webhooks/whatsapp/meta?hub_mode=subscribe&hub_verify_token=salah&hub_challenge=challenge-123')
        ->assertForbidden();
});

it('rejects an expired reverse OTP challenge', function () {
    $start = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])->assertOk();
    $code = $start->json('data.code');
    $pollToken = $start->json('data.token');

    $this->travel(11)->minutes();

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$pollToken)
        ->assertOk()
        ->assertJsonPath('data.status', 'expired');

    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281234567890', 'MASUK '.$code))->assertOk();

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$pollToken)
        ->assertOk()
        ->assertJsonPath('data.status', 'expired');
});

it('connects an existing mitra and never grants admin ability via reverse OTP', function () {
    $mitra = User::factory()->mitra()->create([
        'phone_number' => '6281112223333',
        'pin_hash' => '123456',
    ]);

    $start = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '6281112223333'])->assertOk();
    $code = $start->json('data.code');
    $pollToken = $start->json('data.token');

    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281112223333', 'MASUK '.$code))->assertOk();

    $status = $this->getJson('/api/auth/whatsapp/reverse/status?token='.$pollToken)
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.is_mitra', true);

    $abilities = json_decode(
        DB::table('personal_access_tokens')->where('tokenable_id', $mitra->id)->first()->abilities,
        true,
    );
    expect($abilities)->toContain('peserta', 'mitra');

    $admin = User::factory()->create([
        'role' => 'admin',
        'phone_number' => '6289990001111',
    ]);

    $adminStart = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '6289990001111'])->assertOk();
    $adminCode = $adminStart->json('data.code');
    $adminPoll = $adminStart->json('data.token');

    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6289990001111', 'MASUK '.$adminCode))->assertOk();

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$adminPoll)->assertOk();

    $adminAbilities = json_decode(
        DB::table('personal_access_tokens')->where('tokenable_id', $admin->id)->first()->abilities,
        true,
    );
    expect($adminAbilities)->toBe(['peserta']);
});

it('throttles repeated reverse OTP starts and invalidates older codes', function () {
    $first = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])->assertOk();
    $firstCode = $first->json('data.code');
    $firstPoll = $first->json('data.token');

    $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])
        ->assertStatus(429);

    $this->travel(16)->seconds();

    $second = $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])->assertOk();
    $secondCode = $second->json('data.code');
    $secondPoll = $second->json('data.token');

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$firstPoll)
        ->assertOk()
        ->assertJsonPath('data.status', 'expired');

    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281234567890', 'MASUK '.$firstCode))->assertOk();

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$secondPoll)
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    sendReverseOtpWebhook($this, reverseOtpWebhookPayload('6281234567890', 'MASUK '.$secondCode))->assertOk();

    $this->getJson('/api/auth/whatsapp/reverse/status?token='.$secondPoll)
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed');
});

it('returns service unavailable when the official WhatsApp number is not configured', function () {
    config()->set('whatsapp.meta.business_phone', '');

    $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => '081234567890'])
        ->assertStatus(503)
        ->assertJsonPath('success', false);
});

it('rejects an invalid phone number on reverse OTP start', function () {
    $this->postJson('/api/auth/whatsapp/reverse/start', ['phone' => 'abc'])
        ->assertStatus(422);
});

it('returns not found for an unknown reverse OTP poll token', function () {
    $this->getJson('/api/auth/whatsapp/reverse/status?token=tidak-ada')
        ->assertStatus(404)
        ->assertJsonPath('success', false);
});
