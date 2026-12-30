<?php

namespace BaconQrCode\Encoder;

/**
 * Polyfill tes untuk lingkungan PHP tanpa ekstensi iconv (mis. lokal).
 * Di server/CI dengan iconv asli, fungsi ini mendelegasikan ke sana sehingga
 * hasil tes identik dengan produksi.
 */
function iconv(string $from, string $to, string $value): string|false
{
    if (\function_exists('iconv')) {
        return \iconv($from, $to, $value);
    }

    if (\function_exists('mb_convert_encoding')) {
        return \mb_convert_encoding($value, $to, $from);
    }

    return false;
}
