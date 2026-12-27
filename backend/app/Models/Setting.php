<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Setting extends Model
{
    public const KEY_MIN_VOUCHER_QTY = 'mitra.min_voucher_qty';

    public const KEY_CASHBACK_PER_VOUCHER = 'mitra.cashback_per_voucher';

    public const KEY_MIN_CASHBACK_QTY = 'mitra.min_cashback_qty';

    public const DEFAULT_MIN_VOUCHER_QTY = 5;

    public const DEFAULT_CASHBACK_PER_VOUCHER = 2500;

    public const DEFAULT_MIN_CASHBACK_QTY = 5;

    public const KEY_SUPPORT_WRITING_GUIDE = 'support.writing_guide';

    public const KEY_SUPPORT_WRITING_TECHNIQUE = 'support.writing_technique';

    public const KEY_SUPPORT_REGISTRATION_STAGES = 'support.registration_stages';

    public const KEY_SUPPORT_MITRA_JOIN_STAGES = 'support.mitra_join_stages';

    public const KEY_SUPPORT_MITRA_VOUCHER_STAGES = 'support.mitra_voucher_stages';

    public const KEY_SUPPORT_TUTORIAL_VIDEOS = 'support.tutorial_videos';

    /**
     * @var array{title: string, body: string}
     */
    public const DEFAULT_WRITING_TECHNIQUE = [
        'title' => 'Teknik penulisan',
        'body' => 'Mulai dari tubuh huruf, lanjut titik terakhir kharakat',
    ];

    /**
     * @var array<int, array{title: string, body: string}>
     */
    public const DEFAULT_WRITING_GUIDE = [
        [
            'title' => 'Suci dari hadas dan najis',
            'body' => "Menulis Al-Qur'an adalah menulis kalimat Allah Subhanahu wa Ta'ala, Zat Yang Maha Suci. Sudah semestinya penulis Al-Qur'an juga dalam keadaan suci, baik dari hadas besar, hadas kecil, maupun najis.",
        ],
        [
            'title' => 'Pakaian dan tempat',
            'body' => "Pakaian harus suci dan menutup aurat. Demikian juga tempat menulis, harus bersih serta layak untuk menulis Al-Qur'an.",
        ],
        [
            'title' => 'Tenangkan diri dan berkonsentrasi',
            'body' => "Tenangkan diri dan berkonsentrasi. Sadarilah bahwa Anda akan dan sedang menuliskan firman Allah Subhanahu wa Ta'ala yang tidak bisa dibuat main-main.",
        ],
        [
            'title' => 'Gunakan pensil 2B',
            'body' => 'Gunakan pensil 2B yang berkualitas baik, tahan lama, dan berwarna hitam.',
        ],
        [
            'title' => 'Ikuti arah penulisan huruf Arab',
            'body' => 'Ikuti konvensi penulisan huruf Arab yang dimulai dari kanan mengarah ke kiri. Jangan sekali-kali menuliskan dari belakang ke depan atau dari kiri ke kanan. Metode Follow the Line bukan sekadar mempertegas garis yang sama saja, tetapi pada arah penulisannya.',
        ],
        [
            'title' => "Gunakan Al-Qur'an pojok sebagai panduan",
            'body' => "Ketika sedang menulis, sebaiknya menggunakan Al-Qur'an pojok sebagai panduan.",
        ],
        [
            'title' => 'Tuntas dalam satu ayat',
            'body' => 'Penulisan harus tuntas dalam satu ayat. Jangan sampai mengakhiri penulisan ketika belum selesai satu ayat, sebab sebuah ayat adalah satu kesatuan yang utuh.',
        ],
    ];

    /**
     * @var array<int, array{title: string, body: string}>
     */
    public const DEFAULT_REGISTRATION_STAGES = [
        [
            'title' => 'Pendaftaran & pembayaran',
            'body' => 'Pilih paket, lengkapi data peserta, dan selesaikan pembayaran. Kode pendaftaran tampil di halaman status.',
        ],
        [
            'title' => 'Penulisan mushaf',
            'body' => 'Peserta menerima lembaran mushaf lalu menulis sesuai tata cara penulisan.',
        ],
        [
            'title' => 'Pengumpulan lembaran',
            'body' => 'Lembaran yang telah ditulis diserahkan ke koordinator wilayah atau sekolah.',
        ],
        [
            'title' => 'Verifikasi & pengemasan',
            'body' => 'Panitia memeriksa kelengkapan lembaran, lalu mengemas dan menjilid mushaf.',
        ],
        [
            'title' => 'Distribusi',
            'body' => 'Mushaf disalurkan kepada penerima manfaat di wilayah Bandung.',
        ],
    ];

    /**
     * @var array<int, array{title: string, body: string}>
     */
    public const DEFAULT_MITRA_JOIN_STAGES = [
        [
            'title' => 'Daftar sebagai Mitra',
            'body' => 'Hubungi panitia untuk mendaftar sebagai Mitra. Anda akan mendapatkan nomor HP dan PIN Mitra untuk masuk ke menu Mitra.',
        ],
        [
            'title' => 'Masuk ke menu Mitra',
            'body' => 'Buka menu Mitra lalu masuk dengan nomor HP dan PIN Mitra Anda.',
        ],
        [
            'title' => 'Beli voucher',
            'body' => 'Pilih jenis voucher dan jumlahnya di halaman Beli, lengkapi data, lalu selesaikan pembayaran.',
        ],
        [
            'title' => 'Voucher terbit otomatis',
            'body' => 'Setelah pembayaran lunas, kode voucher terbit otomatis dan muncul di daftar voucher Anda.',
        ],
        [
            'title' => 'Daftarkan peserta',
            'body' => 'Gunakan voucher untuk mendaftarkan peserta lewat menu Daftar di menu Mitra.',
        ],
    ];

    /**
     * @var array<int, array{title: string, body: string}>
     */
    public const DEFAULT_MITRA_VOUCHER_STAGES = [
        [
            'title' => 'Lihat daftar voucher',
            'body' => 'Semua voucher Anda tampil di menu Mitra lengkap dengan jenis, nominal, status, dan masa berlakunya.',
        ],
        [
            'title' => 'Beli voucher tambahan',
            'body' => 'Buka menu Beli di menu Mitra kapan saja untuk membeli voucher tambahan sesuai jenis dan jumlah yang dibutuhkan.',
        ],
        [
            'title' => 'Daftarkan peserta',
            'body' => 'Buka menu Daftar, lalu lengkapi data peserta yang akan didaftarkan.',
        ],
        [
            'title' => 'Scan QR atau ketik kode voucher',
            'body' => 'Scan QR pada voucher atau ketik 6 karakter kode voucher, pilih kategori pendaftaran, lalu kirim.',
        ],
        [
            'title' => 'Pantau status pemakaian',
            'body' => 'Status voucher berubah setelah dipakai sehingga sisa voucher yang masih tersedia selalu terlihat.',
        ],
    ];

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getInt(string $key, int $default): int
    {
        $value = static::query()->where('key', $key)->value('value');

        return $value === null || $value === '' ? $default : (int) $value;
    }

    public static function put(string $key, int|string|null $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value === null ? null : (string) $value],
        );
    }

    public static function minVoucherQty(): int
    {
        return max(1, static::getInt(self::KEY_MIN_VOUCHER_QTY, self::DEFAULT_MIN_VOUCHER_QTY));
    }

    public static function cashbackPerVoucher(): int
    {
        return max(0, static::getInt(self::KEY_CASHBACK_PER_VOUCHER, self::DEFAULT_CASHBACK_PER_VOUCHER));
    }

    public static function minCashbackQty(): int
    {
        return max(1, static::getInt(self::KEY_MIN_CASHBACK_QTY, self::DEFAULT_MIN_CASHBACK_QTY));
    }

    /**
     * Baca nilai JSON tersimpan; default dipakai saat belum diisi atau rusak.
     *
     * @param  array<int, mixed>  $default
     * @return array<int, mixed>
     */
    public static function getJson(string $key, array $default): array
    {
        $value = static::query()->where('key', $key)->value('value');

        if ($value === null || $value === '') {
            return $default;
        }

        $decoded = json_decode((string) $value, true);

        if (! is_array($decoded)) {
            return $default;
        }

        return array_values(array_filter($decoded, 'is_array'));
    }

    /**
     * Baca satu objek JSON tersimpan; default dipakai saat belum diisi atau rusak.
     *
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    public static function getJsonObject(string $key, array $default): array
    {
        $value = static::query()->where('key', $key)->value('value');

        if ($value === null || $value === '') {
            return $default;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : $default;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    public static function putJsonObject(string $key, array $value): void
    {
        static::put($key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param  array<int, array<string, mixed>>  $value
     */
    public static function putJson(string $key, array $value): void
    {
        static::put($key, json_encode(array_values($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return array<int, array{title: string, body: string}>
     */
    public static function writingGuide(): array
    {
        return static::getJson(self::KEY_SUPPORT_WRITING_GUIDE, self::DEFAULT_WRITING_GUIDE);
    }

    /**
     * @return array<string, mixed>
     */
    public static function writingTechnique(): array
    {
        return static::getJsonObject(self::KEY_SUPPORT_WRITING_TECHNIQUE, self::DEFAULT_WRITING_TECHNIQUE);
    }

    /**
     * @return array<int, array{title: string, body: string}>
     */
    public static function registrationStages(): array
    {
        return static::getJson(self::KEY_SUPPORT_REGISTRATION_STAGES, self::DEFAULT_REGISTRATION_STAGES);
    }

    /**
     * @return array<int, array{title: string, body: string}>
     */
    public static function mitraJoinStages(): array
    {
        return static::getJson(self::KEY_SUPPORT_MITRA_JOIN_STAGES, self::DEFAULT_MITRA_JOIN_STAGES);
    }

    /**
     * @return array<int, array{title: string, body: string}>
     */
    public static function mitraVoucherStages(): array
    {
        return static::getJson(self::KEY_SUPPORT_MITRA_VOUCHER_STAGES, self::DEFAULT_MITRA_VOUCHER_STAGES);
    }

    /**
     * @return array<int, array{title: string, url: string}>
     */
    public static function tutorialVideos(): array
    {
        return static::getJson(self::KEY_SUPPORT_TUTORIAL_VIDEOS, []);
    }

    /**
     * Konten publik halaman Bantuan & Informasi. Path file yang di-upload dari
     * admin (disk `public`) diubah menjadi URL siap pakai: `image_url` untuk
     * gambar poin panduan, `video_url` untuk video tutorial, dan
     * `video_browser_url`/`video_hp_url` untuk video tahapan.
     *
     * Tahapan kelola voucher hanya disertakan bila diminta oleh sesi Mitra.
     *
     * @return array<string, mixed>
     */
    public static function supportInformation(bool $includeMitraVoucherStages = false): array
    {
        $writingGuide = array_map(static function (mixed $item): mixed {
            if (! is_array($item)) {
                return $item;
            }

            $item['image_url'] = static::publicStorageUrl($item['image'] ?? null);

            return $item;
        }, static::writingGuide());

        $tutorialVideos = array_map(static function (mixed $item): mixed {
            if (! is_array($item)) {
                return $item;
            }

            $item['video_url'] = static::publicStorageUrl($item['video'] ?? null);

            return $item;
        }, static::tutorialVideos());

        $technique = static::writingTechnique();
        $technique['image_url'] = static::publicStorageUrl($technique['image'] ?? null);
        $technique['video_url'] = static::publicStorageUrl($technique['video'] ?? null);

        $information = [
            'writing_guide' => $writingGuide,
            'writing_technique' => $technique,
            'registration_stages' => static::stageItemsWithVideos(static::registrationStages()),
            'mitra_join_stages' => static::stageItemsWithVideos(static::mitraJoinStages()),
            'tutorial_videos' => $tutorialVideos,
        ];

        if ($includeMitraVoucherStages) {
            $information['mitra_voucher_stages'] = static::stageItemsWithVideos(static::mitraVoucherStages());
        }

        return $information;
    }

    /**
     * @param  array<int, mixed>  $stages
     * @return array<int, mixed>
     */
    private static function stageItemsWithVideos(array $stages): array
    {
        return array_map(static function (mixed $item): mixed {
            if (! is_array($item)) {
                return $item;
            }

            $item['video_browser_url'] = static::publicStorageUrl($item['video_browser'] ?? null);
            $item['video_hp_url'] = static::publicStorageUrl($item['video_hp'] ?? null);

            return $item;
        }, $stages);
    }

    private static function publicStorageUrl(mixed $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }
}
