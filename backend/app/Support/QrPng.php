<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Renderer QR ke PNG tanpa ekstensi GD/Imagick: memakai encoder Bacon +
 * kompresi zlib PHP, lalu menyusun chunk PNG sendiri.
 */
final class QrPng
{
    public function render(string $text, int $scale = 8, int $margin = 4): string
    {
        $qr = Encoder::encode($text, ErrorCorrectionLevel::M());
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

    private function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data))
            .$type
            .$data
            .pack('N', crc32($type.$data));
    }
}
