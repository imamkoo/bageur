<?php

use App\Services\Auth\WhatsAppOtpService;
use Illuminate\Support\Facades\DB;

it('keeps an active session alive with sliding tokens', function () {
    config()->set('auth.tokens.ttl_days', 90);
    config()->set('auth.tokens.refresh_after_days', 30);

    $session = app(WhatsAppOtpService::class)->issueSession('6281234567890');
    $this->withToken($session['token'])->getJson('/api/auth/me')
        ->assertOk()->assertJsonPath('data.should_refresh', false);

    $this->travel(31)->days();
    $this->withToken($session['token'])->getJson('/api/auth/me')
        ->assertOk()->assertJsonPath('data.should_refresh', true);

    $renewed = $this->withToken($session['token'])->postJson('/api/auth/refresh')
        ->assertOk()->json('data.token');

    expect($renewed)->not->toBe($session['token']);
    expect(DB::table('personal_access_tokens')->count())->toBe(1);
    $this->withToken($renewed)->getJson('/api/auth/me')->assertOk();

    // Guard Sanctum menyimpan user per instance aplikasi; di produksi tiap
    // request punya proses sendiri, jadi paksa resolusi ulang sebelum cek token lama.
    $this->app['auth']->forgetGuards();
    $this->withToken($session['token'])->getJson('/api/auth/me')->assertUnauthorized();
});
