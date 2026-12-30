<?php

namespace App\Services\Registration;

use App\Support\QrPng;

/**
 * QR bukti pendaftaran: payload bertanda tangan HMAC dan PNG yang dirender
 * tanpa ekstensi GD/Imagick (memakai encoder QR Bacon + zlib PHP).
 */
final class RegistrationProofQr
{
    public const PREFIX = 'BAGEUR';

    public function payload(string $registrationCode): string
    {
        $code = strtoupper($registrationCode);

        return self::PREFIX.':'.$code.':'.$this->signature($code);
    }

    /**
     * Tanda tangan heksadesimal huruf besar agar seluruh payload memakai mode
     * alfanumerik QR (tanpa butuh ekstensi iconv).
     */
    public function signature(string $registrationCode): string
    {
        return strtoupper(hash_hmac('sha256', strtoupper($registrationCode), $this->secret()));
    }

    public function verify(string $payload): ?string
    {
        $parts = explode(':', $payload, 3);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX || $parts[1] === '') {
            return null;
        }

        [, $code, $signature] = $parts;

        return hash_equals($this->signature($code), $signature) ? $code : null;
    }

    public function png(string $registrationCode, int $scale = 8, int $margin = 4): string
    {
        return app(QrPng::class)->render($this->payload($registrationCode), $scale, $margin);
    }

    public function dataUrl(string $registrationCode): string
    {
        return 'data:image/png;base64,'.base64_encode($this->png($registrationCode));
    }

    private function secret(): string
    {
        $secret = trim((string) config('whatsapp.proof_qr.secret'));

        return $secret !== '' ? $secret : (string) config('app.key');
    }
}
