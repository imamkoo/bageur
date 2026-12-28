<?php

namespace App\Support;

final class EducationLevel
{
    /**
     * Label jenjang untuk dropdown: nilai data tetap SD/SMP/SMA, teksnya
     * menyebut sekolah sederajat agar peserta MI/MTs/MA tidak bingung.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'SD' => 'SD-MI',
        'SMP' => 'SMP-MTs',
        'SMA' => 'SMA-MA',
        'UMUM' => 'UMUM',
    ];

    public static function label(?string $level): string
    {
        if (blank($level)) {
            return '-';
        }

        $key = strtoupper((string) $level);

        return self::LABELS[$key] ?? (string) $level;
    }

    /**
     * @return array<string, string>
     */
    public static function options(bool $includeUmum = true): array
    {
        return $includeUmum
            ? self::LABELS
            : array_slice(self::LABELS, 0, 3, preserve_keys: true);
    }
}
