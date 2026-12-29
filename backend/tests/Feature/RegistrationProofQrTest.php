<?php

use App\Services\Registration\RegistrationProofQr;

it('builds and verifies a signed registration proof QR payload', function () {
    $qr = app(RegistrationProofQr::class);
    $payload = $qr->payload('REG-123456');

    expect($payload)->toStartWith('BAGEUR:REG-123456:')
        ->and($qr->verify($payload))->toBe('REG-123456')
        ->and($qr->verify($payload.'x'))->toBeNull()
        ->and($qr->verify('BAGEUR:REG-999999:'.$qr->signature('REG-123456')))->toBeNull();
});

it('renders the QR payload as a PNG image and data URL', function () {
    $qr = app(RegistrationProofQr::class);
    $png = $qr->png('REG-123456');

    expect($png)->toStartWith("\x89PNG\r\n\x1a\n")
        ->and($qr->dataUrl('REG-123456'))->toStartWith('data:image/png;base64,')
        ->and(base64_decode(substr($qr->dataUrl('REG-123456'), strlen('data:image/png;base64,'))))->toBe($png);
});
