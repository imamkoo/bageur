<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ilustrasi untuk poin panduan menulis mushaf.
 *
 * Peta kata kunci -> gambar bawaan disamakan dengan
 * `frontend/src/lib/writing-guide.mjs` agar pratinjau di admin sama dengan
 * yang tampil di halaman Bantuan & Informasi.
 */
class WritingGuideImages
{
    /**
     * @var array<int, array{keywords: array<int, string>, file: string, alt: string}>
     */
    public const DEFAULTS = [
        ['keywords' => ['suci', 'hadas', 'najis'], 'file' => 'suci-hadas-najis.webp', 'alt' => 'Tangan bersuci di bawah keran air'],
        ['keywords' => ['pakaian', 'tempat'], 'file' => 'pakaian-tempat.webp', 'alt' => 'Pakaian suci dan tempat menulis yang bersih'],
        ['keywords' => ['tenang', 'konsentrasi'], 'file' => 'tenangkan-diri.webp', 'alt' => 'Meja menulis yang tenang dan tertata'],
        ['keywords' => ['pensil', '2b'], 'file' => 'pensil-2b.webp', 'alt' => 'Pensil 2B berwarna hitam'],
        ['keywords' => ['arah', 'kanan', 'kiri'], 'file' => 'arah-tulisan.webp', 'alt' => 'Pensil menulis huruf Arab dari kanan ke kiri'],
        ['keywords' => ['pojok', 'panduan'], 'file' => 'quran-pojok.webp', 'alt' => "Al-Qur'an pojok sebagai panduan menulis"],
        ['keywords' => ['tuntas', 'ayat'], 'file' => 'tuntas-satu-ayat.webp', 'alt' => 'Satu ayat selesai ditulis utuh'],
    ];

    /**
     * Gambar bawaan berdasarkan judul poin.
     *
     * @return array{url: string, alt: string, source: 'default'}|null
     */
    public static function defaultForTitle(?string $title): ?array
    {
        $normalized = Str::lower((string) $title);

        if ($normalized === '') {
            return null;
        }

        foreach (self::DEFAULTS as $default) {
            foreach ($default['keywords'] as $keyword) {
                if (str_contains($normalized, $keyword)) {
                    return [
                        'url' => url('images/panduan/'.$default['file']),
                        'alt' => $default['alt'],
                        'source' => 'default',
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Gambar yang sedang berlaku untuk satu poin panduan: upload admin bila
     * ada, selain itu gambar bawaan berdasarkan judul.
     *
     * @return array{url: string, alt: string, source: 'upload'|'default'}|null
     */
    public static function current(?string $title, mixed $state): ?array
    {
        foreach (self::files($state) as $file) {
            $url = self::uploadedUrl($file);

            if ($url !== null) {
                return [
                    'url' => $url,
                    'alt' => 'Ilustrasi '.($title ?: 'panduan menulis mushaf'),
                    'source' => 'upload',
                ];
            }
        }

        return self::defaultForTitle($title);
    }

    /**
     * @return array<int, mixed>
     */
    private static function files(mixed $state): array
    {
        if ($state === null || $state === '') {
            return [];
        }

        return array_values(array_filter((array) $state, static fn (mixed $file): bool => filled($file)));
    }

    private static function uploadedUrl(mixed $file): ?string
    {
        if (is_object($file) && method_exists($file, 'temporaryUrl')) {
            try {
                if (method_exists($file, 'isPreviewable') && ! $file->isPreviewable()) {
                    return null;
                }

                return $file->temporaryUrl();
            } catch (\Throwable) {
                return null;
            }
        }

        if (! is_string($file) || $file === '') {
            return null;
        }

        if (Str::startsWith($file, ['http://', 'https://', '/'])) {
            return $file;
        }

        return Storage::disk('public')->url($file);
    }
}
