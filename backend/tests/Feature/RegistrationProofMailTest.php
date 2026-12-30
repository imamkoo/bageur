<?php

use App\Mail\RegistrationProofMail;
use App\Models\District;
use App\Models\Registration;

it('renders the proof email with the registration code and QR attachment', function () {
    $district = District::query()->create(['name' => 'Gambir', 'code' => '310003']);

    $this->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'phone_number' => '6281234567890',
        'email' => 'raya@example.com',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    $registration = Registration::query()->latest('id')->firstOrFail();
    $mailable = new RegistrationProofMail($registration);

    expect($mailable->render())
        ->toContain($registration->registration_code)
        ->toContain('Raya Pratama');

    expect($mailable->attachments())->toHaveCount(1);
});
