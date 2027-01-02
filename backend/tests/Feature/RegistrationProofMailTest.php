<?php

use App\Mail\RegistrationProofMail;
use App\Models\District;
use App\Models\Registration;
use Illuminate\Support\Facades\Mail;

function createRegistrationForProofMail(): Registration
{
    $district = District::query()->firstOrCreate(['name' => 'Gambir', 'code' => '310003']);

    test()->postJson('/api/register', [
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'edition' => 'reguler',
        'name' => 'Raya Pratama',
        'phone_number' => '6281234567890',
        'email' => 'raya@example.com',
        'school_name' => 'SMAN 1 Jakarta',
    ])->assertCreated();

    return Registration::query()->latest('id')->firstOrFail();
}

it('renders a branded Indonesian proof email with inline QR CID and no data URI', function () {
    $registration = createRegistrationForProofMail();
    $mailable = new RegistrationProofMail($registration);

    $detailsUrl = config('mail.proof.site_url').'/booking/details?code='.rawurlencode($registration->registration_code);

    expect($mailable->render())
        ->toContain($registration->registration_code)
        ->toContain('Raya Pratama')
        ->toContain('lang="id"')
        ->toContain(config('mail.proof.color'))
        ->toContain('cid:qr@followtheline.id')
        ->toContain($detailsUrl)
        ->toContain('support@followtheline.id')
        ->not->toContain('data:image');

    expect($mailable->envelope()->replyTo)->toHaveCount(1)
        ->and($mailable->envelope()->replyTo[0]->address)->toBe('support@followtheline.id');

    expect($mailable->headers()->text)->toMatchArray(['Content-Language' => 'id']);
    expect($mailable->content()->text)->toBe('mail.registration-proof-text');

    $text = view($mailable->content()->text, $mailable->buildViewData())->render();
    expect($text)
        ->toContain($registration->registration_code)
        ->toContain($detailsUrl)
        ->not->toContain('<html');
});

it('embeds QR as inline CID and keeps qr.png attached', function () {
    $registration = createRegistrationForProofMail();
    $mailable = new RegistrationProofMail($registration);
    $transport = Mail::mailer('array')->getSymfonyTransport();
    $transport->flush();

    Mail::mailer('array')->send($mailable);

    $email = $transport->messages()->first()->getOriginalMessage();

    expect($email->getHtmlBody())
        ->toContain('cid:qr@followtheline.id')
        ->not->toContain('data:image');

    $parts = collect($email->getAttachments());

    expect($parts->contains(fn ($part) => $part->getContentId() === 'qr@followtheline.id'
        && $part->getContentType() === 'image/png'))->toBeTrue();
    expect($parts->contains(fn ($part) => $part->getFilename() === 'qr.png'
        && $part->getContentType() === 'image/png'))->toBeTrue();
});
