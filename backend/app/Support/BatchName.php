<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Format nama batch Mushaf yang seragam untuk semua edisi.
 *
 * Pola: "Mushaf {Kategori} {Identitas} {Gelombang Romawi}".
 * - Sekolah   : jenjang (SD/SMP/SMA) + nama sekolah + kecamatan.
 * - Masjid    : "MASJID" + nama masjid.
 * - Kampung   : "Kampung" + nama kecamatan/kampung.
 * - Umum      : "UMUM" + nama wilayah/kecamatan.
 * - Komunitas : "Komunitas" + nama komunitas.
 * - VIP       : "VIP" + gelombang.
 */
final class BatchName
{
    private const MAX_ROMAN = 3999;

    public static function school(string $level, string $schoolName, string $districtName, string $batchNumber): string
    {
        $school = trim($schoolName);
        $district = trim($districtName);

        if ($school === '') {
            return self::forDistrict($level, $district, $batchNumber);
        }

        $identity = self::schoolHasLevelPrefix($level, $school)
            ? $school
            : trim($level.' '.$school);

        if ($district !== '' && ! self::containsPlace($identity, $district)) {
            $identity = trim($identity.' '.$district);
        }

        return self::join('Mushaf', $identity, self::wave($batchNumber));
    }

    public static function mosque(string $mosqueName, string $batchNumber): string
    {
        return self::join(
            'Mushaf',
            'MASJID',
            self::withoutPrefix($mosqueName, 'Masjid'),
            self::wave($batchNumber),
        );
    }

    public static function community(string $communityName, string $batchNumber): string
    {
        return self::join(
            'Mushaf',
            'Komunitas',
            self::withoutPrefix($communityName, 'Komunitas'),
            self::wave($batchNumber),
        );
    }

    public static function university(string $universityName, string $batchNumber): string
    {
        // Nama kampus sudah mengandung "Universitas/Institut/UIN/Politeknik",
        // jadi dipakai apa adanya tanpa prefiks tambahan.
        return self::join('Mushaf', $universityName, self::wave($batchNumber));
    }

    public static function forDistrict(string $label, string $districtName, string $batchNumber): string
    {
        return self::join('Mushaf', $label, $districtName, self::wave($batchNumber));
    }

    public static function kampung(string $districtName, string $batchNumber): string
    {
        return self::forDistrict('Kampung', $districtName, $batchNumber);
    }

    public static function umum(string $districtName, string $batchNumber): string
    {
        return self::forDistrict('UMUM', $districtName, $batchNumber);
    }

    public static function vip(string $batchNumber): string
    {
        return self::join('Mushaf', 'VIP', self::wave($batchNumber));
    }

    public static function ujiCoba(string $batchNumber): string
    {
        return self::join('Mushaf', 'Uji Coba', self::wave($batchNumber));
    }

    /**
     * Ubah nomor batch internal ("12", "V2", "K1") menjadi angka Romawi.
     */
    public static function wave(string $batchNumber): string
    {
        $digits = preg_replace('/\D+/', '', $batchNumber) ?? '';
        $number = max(1, (int) $digits);

        // Romawi klasik hanya sampai 3999. Di atas itu nama batch bisa
        // membengkak (mis. 1000000 = seribu huruf M) dan melewati batas kolom.
        return $number > self::MAX_ROMAN ? (string) $number : self::roman($number);
    }

    private static function schoolHasLevelPrefix(string $level, string $schoolName): bool
    {
        $normalized = SchoolNameNormalizer::normalize($schoolName) ?? '';
        $pattern = match ($level) {
            'SD' => '/^(sd|mi)[ns]?\b/',
            'SMP' => '/^(smp|mts)[ns]?\b/',
            'SMA' => '/^(sma|smk|ma)[ns]?\b/',
            default => null,
        };

        return $pattern !== null && preg_match($pattern, $normalized) === 1;
    }

    private static function containsPlace(string $identity, string $districtName): bool
    {
        $identity = Str::lower(Str::ascii($identity));
        $district = Str::lower(Str::ascii($districtName));

        if (Str::contains($identity, $district)) {
            return true;
        }

        // "Kebayoran Baru" sering ditulis cukup "Kebayoran" pada nama sekolah.
        $firstToken = Str::before($district, ' ');

        return $firstToken !== ''
            && preg_match('/\b'.preg_quote($firstToken, '/').'\b/', $identity) === 1;
    }

    private static function withoutPrefix(string $value, string $prefix): string
    {
        $trimmed = trim($value);
        $stripped = preg_replace('/^'.preg_quote($prefix, '/').'\s+/i', '', $trimmed);

        return ($stripped === null || $stripped === '') ? $trimmed : $stripped;
    }

    private static function join(string ...$parts): string
    {
        $parts = array_filter(array_map('trim', $parts), fn (string $part): bool => $part !== '');

        return implode(' ', $parts);
    }

    private static function roman(int $number): string
    {
        $map = [
            1000 => 'M', 900 => 'CM', 500 => 'D', 400 => 'CD',
            100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL',
            10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I',
        ];

        $result = '';

        foreach ($map as $value => $symbol) {
            while ($number >= $value) {
                $result .= $symbol;
                $number -= $value;
            }
        }

        return $result;
    }
}
