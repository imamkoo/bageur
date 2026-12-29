<?php

namespace App\Services\Registration;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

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
        $qr = Encoder::encode($this->payload($registrationCode), ErrorCorrectionLevel::M());
        $matrix = $qr->getMatrix();
        $modules = $matrix->getWidth();
        $size = ($modules + ($margin * 2)) * $scale;

        $rows = [];
        for ($y = 0; $y < $size; $y++) {
            $row = "\x00";
            $my = intdiv($y, $scale) - $margin;

            for ($x = 0; $x < $size; $x++) {
                $mx = intdiv($x, $scale) - $margin;
                $dark = $mx >= 0 && $my >= 0 && $mx < $modules && $my < $modules
                    && $matrix->get($mx, $my) === 1;

                $row .= $dark ? "\x00" : "\xFF";
            }

            $rows[] = $row;
        }

        $ihdr = pack('NNCCCCC', $size, $size, 8, 0, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n"
            .$this->chunk('IHDR', $ihdr)
            .$this->chunk('IDAT', gzcompress(implode('', $rows), 9))
            .$this->chunk('IEND', '');
    }

    public function dataUrl(string $registrationCode): string
    {
        return 'data:image/png;base64,'.base64_encode($this->png($registrationCode));
    }

    private function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data))
            .$type
            .$data
            .pack('N', crc32($type.$data));
    }

    private function secret(): string
    {
        $secret = trim((string) config('whatsapp.proof_qr.secret'));

        return $secret !== '' ? $secret : (string) config('app.key');
    }
}
