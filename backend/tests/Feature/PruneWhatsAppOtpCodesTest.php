<?php

use App\Models\WhatsAppOtpCode;

it('prunes only old consumed or expired OTP codes', function () {
    $old = WhatsAppOtpCode::query()->create([
        'phone_number' => '6281234567890', 'channel' => 'reverse',
        'code_hash' => 'x', 'attempts' => 0, 'consumed_at' => now()->subDays(8),
        'expires_at' => now()->subDays(9),
    ]);
    $fresh = WhatsAppOtpCode::query()->create([
        'phone_number' => '6281234567890', 'channel' => 'reverse',
        'code_hash' => 'y', 'attempts' => 0, 'expires_at' => now()->addMinutes(5),
    ]);

    $this->artisan('whatsapp:prune-otp-codes')->assertSuccessful();

    expect(WhatsAppOtpCode::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(WhatsAppOtpCode::query()->whereKey($fresh->id)->exists())->toBeTrue();
});
