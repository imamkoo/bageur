<?php

use App\Jobs\SendRegistrationProofEmail;
use App\Models\District;
use App\Models\Registration;
use App\Services\Auth\WhatsAppOtpService;
use Illuminate\Support\Facades\Queue;

function registerOnce(string $phone, string $email): Registration
{
    $district = District::query()->firstOrCreate(['code' => '310003'], ['name' => 'Gambir']);

    test()->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'phone_number' => $phone,
        'email' => $email,
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    return Registration::query()->latest('id')->firstOrFail();
}

it('resends the proof email to the owner', function () {
    $registration = registerOnce('6281234567890', 'raya@example.com');
    $session = app(WhatsAppOtpService::class)->issueSession('6281234567890');

    Queue::fake();

    $this->withToken($session['token'])
        ->postJson('/api/registrations/'.$registration->id.'/resend-proof-email')
        ->assertAccepted();

    Queue::assertPushed(SendRegistrationProofEmail::class);
});

it('hides registrations that belong to another participant', function () {
    $registration = registerOnce('6281234567890', 'raya@example.com');
    $session = app(WhatsAppOtpService::class)->issueSession('6289999999999');

    Queue::fake();

    $this->withToken($session['token'])
        ->postJson('/api/registrations/'.$registration->id.'/resend-proof-email')
        ->assertNotFound();

    Queue::assertNothingPushed();
});
