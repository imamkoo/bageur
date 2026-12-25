<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const KEY_MIN_VOUCHER_QTY = 'mitra.min_voucher_qty';

    public const KEY_CASHBACK_PER_VOUCHER = 'mitra.cashback_per_voucher';

    public const KEY_MIN_CASHBACK_QTY = 'mitra.min_cashback_qty';

    public const DEFAULT_MIN_VOUCHER_QTY = 5;

    public const DEFAULT_CASHBACK_PER_VOUCHER = 2500;

    public const DEFAULT_MIN_CASHBACK_QTY = 5;

    public const KEY_SUPPORT_WRITING_GUIDE = 'support.writing_guide';

    public const KEY_SUPPORT_PROGRAM_STAGES = 'support.program_stages';

    public const KEY_SUPPORT_TUTORIAL_VIDEOS = 'support.tutorial_videos';

    /**
     * @var array<int, array{title: string, body: string}>
     */
    public const DEFAULT_WRITING_GUIDE = [
        [
            'title' => 'Persiapan lembaran',
            'body' => 'Terima lembaran mushaf dan alat tulis dari koordinator. Periksa lembaran tidak terlipat, masih bersih, dan nomor halamannya sesuai dengan kode pendaftaran Anda.',
        ],
        [
            'title' => 'Tulis sesuai kaidah',
            'body' => "Tulis ayat Al-Qur'an dengan huruf yang jelas dan hati-hati mengikuti contoh pada panduan. Jangan menambah tulisan atau gambar lain di area mushaf.",
        ],
        [
            'title' => 'Jaga kesucian dan kebersihan',
            'body' => 'Cuci tangan sebelum menulis, letakkan lembaran di meja yang bersih, dan hindari makan atau minum di atas lembaran.',
        ],
        [
            'title' => 'Serah terima',
            'body' => 'Setelah tinta kering, hitung kembali lembaran lalu serahkan ke koordinator wilayah sebelum tenggat. Simpan bukti serah terima bersama kode pendaftaran.',
        ],
    ];

    /**
     * @var array<int, array{title: string, body: string}>
     */
    public const DEFAULT_PROGRAM_STAGES = [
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
     * @return array<int, array{title: string, body: string}>
     */
    public static function programStages(): array
    {
        return static::getJson(self::KEY_SUPPORT_PROGRAM_STAGES, self::DEFAULT_PROGRAM_STAGES);
    }

    /**
     * @return array<int, array{title: string, url: string}>
     */
    public static function tutorialVideos(): array
    {
        return static::getJson(self::KEY_SUPPORT_TUTORIAL_VIDEOS, []);
    }

    /**
     * Konten publik halaman Bantuan & Informasi.
     *
     * @return array{writing_guide: array<int, mixed>, program_stages: array<int, mixed>, tutorial_videos: array<int, mixed>}
     */
    public static function supportInformation(): array
    {
        return [
            'writing_guide' => static::writingGuide(),
            'program_stages' => static::programStages(),
            'tutorial_videos' => static::tutorialVideos(),
        ];
    }
}
