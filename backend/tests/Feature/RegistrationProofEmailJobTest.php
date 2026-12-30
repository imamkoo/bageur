<?php

use App\Jobs\SendRegistrationProofEmail;
use App\Mail\RegistrationProofMail;
use App\Models\District;
use App\Models\Registration;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

function createRegistrationForProofEmail(string $email = 'raya@example.com'): Registration
{
    $district = District::query()->firstOrCreate(['code' => '310003'], ['name' => 'Gambir']);

    test()->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'phone_number' => '6281234567890',
        'email' => $email,
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    return Registration::query()->latest('id')->firstOrFail();
}

it('dispatches the proof email job after a registration', function () {
    Queue::fake();
    $registration = createRegistrationForProofEmail();

    Queue::assertPushed(
        SendRegistrationProofEmail::class,
        fn (SendRegistrationProofEmail $job) => $job->registration->is($registration),
    );
});

it('sends the proof email when the job runs', function () {
    Queue::fake();
    $registration = createRegistrationForProofEmail();
    Mail::fake();

    (new SendRegistrationProofEmail($registration))->handle();

    Mail::assertSent(RegistrationProofMail::class, fn (RegistrationProofMail $mail) => $mail->hasTo($registration->email));
});

it('rejects a registration without email', function () {
    $district = District::query()->create(['name' => 'Gambir', 'code' => '310003']);

    $this->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'phone_number' => '6281234567890',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});
