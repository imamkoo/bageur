<?php

use App\Services\Registration\RegistrationProofQr;
use App\Support\QrPng;

it('renders arbitrary text as a PNG', function () {
    $png = app(QrPng::class)->render('https://wa.me/6281110002222?text=MASUK%20ABC123');

    expect(substr($png, 0, 8))->toBe("\x89PNG\r\n\x1a\n");
});

it('keeps the proof QR verifiable after the refactor', function () {
    $proof = app(RegistrationProofQr::class);

    expect(substr($proof->png('ABC123'), 0, 8))->toBe("\x89PNG\r\n\x1a\n")
        ->and($proof->verify($proof->payload('ABC123')))->toBe('ABC123');
});
