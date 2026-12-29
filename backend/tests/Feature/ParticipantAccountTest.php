<?php

use App\Models\District;
use App\Models\Registration;
use App\Services\WhatsApp\WhatsAppSender;

function participantOtpToken(string $phone): string
{
    $fake = new class implements WhatsAppSender
    {
        public array $texts = [];

        public function sendText(string $phoneNumber, string $message): void
        {
            $this->texts[] = ['to' => $phoneNumber, 'message' => $message];
        }

        public function sendImage(string $phoneNumber, string $imageData, string $mimeType, string $caption): void {}
    };
    app()->instance(WhatsAppSender::class, $fake);

    test()->postJson('/api/auth/whatsapp/request-otp', ['phone' => $phone])->assertOk();
    preg_match('/\b(\d{6})\b/', $fake->texts[0]['message'], $matches);

    return test()->postJson('/api/auth/whatsapp/verify-otp', [
        'phone' => $phone,
        'code' => $matches[1],
    ])->assertOk()->json('data.token');
}

function participantAccountRegistration(string $phone, array $extra = []): Registration
{
    $suffix = (string) random_int(100000, 999999);
    $district = District::query()->create([
        'name' => 'Kecamatan Akun '.$suffix,
        'code' => $suffix,
    ]);

    return Registration::query()->create(array_merge([
        'name' => 'Peserta Akun',
        'phone_number' => $phone,
        'nik' => '3273'.random_int(100000000000, 999999999999),
        'email' => 'rahasia'.$suffix.'@example.test',
        'address' => 'Jalan Rahasia No. 1',
        'edition' => 'reguler',
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'school_name' => 'SMAN Akun',
        'registration_code' => 'REG-'.$suffix,
        'total_payment' => 35000,
        'payment_status' => 'pending',
    ], $extra));
}

it('lists only the logged in phone registrations without private fields', function () {
    config()->set('whatsapp.event.schedule', 'Sabtu, 10 Januari 2027');
    config()->set('whatsapp.event.location', 'Gedung Sate');

    $token = participantOtpToken('081234567890');
    $pending = participantAccountRegistration('6281234567890', [
        'name' => 'Peserta Pending',
        'payment_status' => 'pending',
    ]);
    $paid = participantAccountRegistration('6281234567890', [
        'name' => 'Peserta Lunas',
        'payment_status' => 'success',
    ]);
    participantAccountRegistration('6281111111111', [
        'name' => 'Orang Lain',
    ]);

    $response = $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/participant/registrations')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(2, 'data');

    $rows = collect($response->json('data'))->keyBy('id');

    expect($rows[$pending->id]['registration_code'])->toBe($pending->registration_code)
        ->and($rows[$pending->id]['name'])->toBe('Peserta Pending')
        ->and($rows[$pending->id]['payment_status'])->toBe('pending')
        ->and($rows[$pending->id]['qr_image'])->toBeNull()
        ->and($rows[$pending->id]['schedule'])->toBe('Sabtu, 10 Januari 2027')
        ->and($rows[$pending->id]['location'])->toBe('Gedung Sate')
        ->and($rows[$paid->id]['payment_status'])->toBe('success')
        ->and($rows[$paid->id]['qr_image'])->toStartWith('data:image/png;base64,');

    $payload = json_encode($response->json('data'));
    expect($payload)->not->toContain('3273')
        ->not->toContain('Jalan Rahasia')
        ->not->toContain('rahasia')
        ->not->toContain('6281111111111');
});

it('requires authentication for participant registrations', function () {
    $this->getJson('/api/participant/registrations')->assertStatus(401);
});
