<?php

namespace App\Services;

use App\Exceptions\BatchCapacityExceededException;
use App\Exceptions\PageAllocationContentionException;
use App\Models\AllocationGroup;
use App\Models\Batch;
use App\Models\District;
use App\Models\PriceCategory;
use App\Models\Registration;
use App\Models\University;
use App\Services\Allocation\AllocationGroupResolver;
use App\Services\Allocation\PageAllocationService;
use App\Services\Campaign\RegistrationCampaignService;
use App\Services\Hub\HubOutboxService;
use App\Services\WhatsApp\RegistrationSuccessWhatsAppNotifier;
use App\Support\AfterResponse;
use App\Support\BatchName;
use App\Support\IndonesianPhone;
use App\Support\OpsLog;
use App\Support\RegistrationIdentity;
use App\Support\RetryOnUniqueViolation;
use App\Support\SchoolNameNormalizer;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class RegistrationService
{
    public const BATCH_CAPACITY = 603;

    /**
     * Prefix produk pada Smart Code / `order_id` Midtrans.
     *
     * JEJAKA500 dan GEMMA449 akan berbagi satu akun Midtrans (satu PT), dan Midtrans
     * menyimpan riwayat `order_id` secara global — bukan per produk. Prefix ini
     * memberi namespace eksplisit sehingga kode pendaftaran kedua platform tidak
     * pernah bisa bertabrakan, tanpa bergantung pada fakta bahwa kode wilayah BPS
     * DKI (`31*`) dan Jawa Barat (`32*`) memang berbeda.
     */
    public const KAMPUNG_EDITION = 'kampung';

    /**
     * Kategori terbatas dengan batch tersendiri, mirip VIP global tetapi
     * dipakai untuk uji coba. Aksesnya dijaga PIN di level API.
     */
    public const TRIAL_EDITION = 'uji_coba';

    public const KAMPUNG_DECLARATION_VERSION = '2026-12-06';

    /**
     * Penanda institution_type khusus batch Mushaf Kampung. Membuat batch Kampung
     * tidak pernah cocok dengan filter batch Reguler (yang mencocokkan
     * institution_type pendaftar) maupun hitungan nomor batch numerik Reguler.
     */
    public const KAMPUNG_BATCH_TYPE = 'KAMPUNG';

    public static function register(array $data): Registration
    {
        $context = self::prepareRegistrationContext($data);

        // Aturan satu identitas satu pendaftaran berlaku untuk semua jalur
        // (publik, voucher/relawan, dan admin Filament).
        $hashes = RegistrationIdentity::hashesFor(
            $context['data']['nik'] ?? null,
            $context['data']['name'] ?? null,
            $context['phone'],
        );

        return RegistrationIdentity::guard(
            $hashes,
            fn (): Registration => self::allocateAndPersist($context),
        );
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function allocateAndPersist(array $context): Registration
    {
        $resolved = self::resolveAllocationWithRetry($context);

        try {
            return self::persistRegistration($context, $resolved['batch'], $resolved['allocation_group']);
        } catch (BatchCapacityExceededException|PageAllocationContentionException|ModelNotFoundException $exception) {
            /*
             * Batch yang sudah dipilih bisa keburu penuh / dihapus admin sebelum
             * halaman diklaim. Cari batch baru lalu ulangi sekali; bila tetap
             * gagal, controller menerjemahkannya menjadi 409 (bukan 500).
             */
            OpsLog::warning('registration.allocation_retry', [
                'district_id' => $context['district']->id,
                'education_level' => $context['level'],
                'edition' => $context['edition'],
                'batch_id' => $resolved['batch']->id,
                'error' => $exception->getMessage(),
            ]);

            $resolved = self::resolveAllocationWithRetry($context);

            return self::persistRegistration($context, $resolved['batch'], $resolved['allocation_group']);
        }
    }

    /**
     * Validasi murah + normalisasi dijalankan sebelum batch disentuh, supaya
     * input tidak valid tidak meninggalkan batch kosong baru.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function prepareRegistrationContext(array $data): array
    {
        $edition = (string) ($data['edition'] ?? 'reguler');
        $level = (string) $data['education_level'];

        $phone = IndonesianPhone::normalizeWhatsAppTarget((string) $data['phone_number']);
        if ($phone === '' || strlen($phone) < 11) {
            throw new InvalidArgumentException('Nomor WhatsApp tidak valid. Gunakan 628… atau 08….');
        }

        if ($edition === self::KAMPUNG_EDITION && ! ($data['kampung_eligibility_confirmed'] ?? false)) {
            throw new InvalidArgumentException('Pernyataan warga non-pelajar dan domisili wajib disetujui.');
        }

        // Klien lama belum mengirim institution_type. Turunkan dari jenjang agar
        // peserta UMUM tidak masuk batch sekolah.
        $institutionType = (string) ($data['institution_type'] ?? ($level === 'UMUM' ? 'UMUM' : 'SEKOLAH'));
        $schoolName = trim((string) ($data['school_name'] ?? ''));

        $registrantDistrict = District::findOrFail($data['district_id']);

        // Peserta Mushaf Kampung umumnya individu tanpa institusi. Kolom school_name
        // tetap diisi supaya segmen Smart Code dan laporan admin tidak kosong.
        if ($edition === self::KAMPUNG_EDITION && $schoolName === '') {
            $schoolName = "Mushaf Kampung {$registrantDistrict->name}";
        }

        // Identitas universitas dikunci pada kampus terdaftar, bukan nama yang
        // diketik peserta, agar satu kampus tidak pecah menjadi beberapa mushaf.
        if ($institutionType === 'UNIVERSITAS') {
            $university = University::query()->find($data['university_id'] ?? null);
            if ($university === null) {
                throw new InvalidArgumentException('Pilih universitas/kampus terdaftar.');
            }
            $schoolName = $university->name;
        }

        $priceCategory = PriceCategory::query()
            ->where('slug', $edition)
            ->active()
            ->first();

        if ($priceCategory === null) {
            throw new InvalidArgumentException("Kategori harga \"{$edition}\" tidak aktif atau tidak ditemukan.");
        }

        $usesAllocationGroup = $edition === 'reguler'
            && (in_array($institutionType, ['SEKOLAH', 'KOMUNITAS', 'UNIVERSITAS', 'UMUM'], true)
                || ($institutionType === 'MASJID' && ! empty($data['mosque_id'])));

        return [
            'data' => $data,
            'edition' => $edition,
            'level' => $level,
            'institution_type' => $institutionType,
            'school_name' => $schoolName,
            'school_name_normalized' => SchoolNameNormalizer::normalize($schoolName),
            'district' => $registrantDistrict,
            'base_price' => $priceCategory->amount,
            'phone' => $phone,
            'uses_allocation_group' => $usesAllocationGroup,
        ];
    }

    /**
     * Resolusi batch/group berjalan di transaksi pendek tersendiri dan diulang
     * bila dua pendaftar pertama berbarengan membuat baris yang sama (unique
     * index slug / canonical_key). Dengan begitu pendaftaran tidak perlu
     * diserialkan global hanya untuk membuat batch.
     *
     * @param  array<string, mixed>  $context
     * @return array{batch: Batch, allocation_group: ?AllocationGroup}
     */
    private static function resolveAllocationWithRetry(array $context): array
    {
        return RetryOnUniqueViolation::run(function () use ($context): array {
            return DB::transaction(function () use ($context): array {
                if ($context['uses_allocation_group']) {
                    $resolver = app(AllocationGroupResolver::class);
                    $group = $resolver->resolve([
                        ...$context['data'],
                        'edition' => $context['edition'],
                        'institution_type' => $context['institution_type'],
                        'district_id' => $context['district']->id,
                        'school_name' => $context['school_name'],
                    ]);

                    return ['batch' => $resolver->resolveBatch($group), 'allocation_group' => $group];
                }

                $batch = match ($context['edition']) {
                    'vip' => self::resolveVipGlobalBatch(),
                    self::TRIAL_EDITION => self::resolveTrialBatch(),
                    self::KAMPUNG_EDITION => self::resolveKampungBatch($context['district']),
                    default => self::resolveRegulerBatch(
                        $context['level'],
                        $context['institution_type'],
                        $context['school_name_normalized'],
                        $context['district'],
                    ),
                };

                return ['batch' => $batch, 'allocation_group' => null];
            });
        });
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function persistRegistration(
        array $context,
        Batch $batch,
        ?AllocationGroup $allocationGroup,
    ): Registration {
        $data = $context['data'];
        $registrantDistrict = $context['district'];

        return DB::transaction(function () use ($context, $batch, $allocationGroup, $data, $registrantDistrict): Registration {
            app(RegistrationCampaignService::class)->assertOpen();

            // Klaim halaman mengunci baris batch dan menghitung ulang okupansi,
            // sehingga aman meski batch baru saja terisi oleh request lain.
            $reservation = app(PageAllocationService::class)->claim($batch);
            $pageNumber = $reservation->page_number;

            // Smart Code: pakai kecamatan & jenjang ASLI pendaftar
            $schoolClean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $context['school_name']));
            $schoolId = substr((string) $schoolClean, 0, 6);
            $randomId = strtoupper(Str::random(4));
            $editionCode = strtoupper((string) $context['edition']);

            $smartCode = sprintf(
                '%s-%s-%s-%s-MUSHAF%s-%03d-%s-%s',
                self::programName(),
                $registrantDistrict->code,
                $editionCode,
                $context['level'],
                $batch->batch_number,
                $pageNumber,
                $schoolId,
                $randomId
            );

            $registration = Registration::create([
                'batch_id' => $batch->id,
                'allocation_group_id' => $allocationGroup?->id,
                'district_id' => $registrantDistrict->id,
                'education_level' => $context['level'],
                'institution_type' => $context['institution_type'],
                'university_id' => $data['university_id'] ?? null,
                'mosque_id' => $data['mosque_id'] ?? null,
                'name' => $data['name'],
                'phone_number' => $context['phone'],
                'email' => $data['email'] ?? null,
                'nik' => $data['nik'] ?? null,
                'address' => $data['address'] ?? null,
                'school_name' => $context['school_name'],
                'exclude_from_school_suggestions' => (bool) ($data['exclude_from_school_suggestions'] ?? false),
                'registration_code' => $smartCode,
                'page_number' => $pageNumber,
                'edition' => $context['edition'],
                'base_price' => $context['base_price'],
                'total_payment' => $context['base_price'],
                'payment_status' => 'pending',
                // Tenggat bayar tetap: kode pendaftaran dan popup Snap sama-sama
                // kedaluwarsa setelah jendela ini, tidak diperpanjang saat popup
                // dibuka ulang.
                'payment_expires_at' => now()->addMinutes(max(5, (int) config('registration.unpaid_expiry_minutes', 60))),
                'kampung_eligibility_confirmed_at' => $context['edition'] === self::KAMPUNG_EDITION ? now() : null,
                'kampung_declaration_version' => $context['edition'] === self::KAMPUNG_EDITION ? self::KAMPUNG_DECLARATION_VERSION : null,
            ]);

            // Link the held slot to the immutable registration before any
            // occupancy calculation. Legacy rows are counted only while they
            // have no reservation, so this prevents the new row being counted
            // twice and ensures rollback removes the reservation with it.
            app(PageAllocationService::class)->assignTo($reservation, $registration);
            app(HubOutboxService::class)->recordRegistrationSynced(
                $registration->registration_code,
                'pending',
                $registration->page_number,
                (string) $batch->batch_number,
                $registration,
            );

            // Sinkronkan flag penuh dengan okupansi aktif batch.
            $batch->syncFullness();

            DB::afterCommit(function () use ($registration): void {
                AfterResponse::run(fn () => self::sendRegistrationSuccessWhatsApp($registration));
            });

            return $registration;
        });
    }

    private static function programName(): string
    {
        return strtoupper((string) config('services.hub.program'));
    }

    /**
     * Cari atau buat batch VIP global (1 batch untuk seluruh DKI Jakarta,
     * mencampur semua jenjang).
     */
    private static function resolveVipGlobalBatch(): Batch
    {
        $batch = Batch::query()
            ->whereFullByOccupancy(false)
            ->where('name', 'like', 'Mushaf VIP%')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($batch) {
            return $batch;
        }

        // withTrashed: slug batch unik termasuk baris soft-deleted, jadi nomor
        // berikutnya harus melewati batch yang pernah dihapus.
        $existingVipGlobalCount = Batch::withTrashed()
            ->where('name', 'like', 'Mushaf VIP%')
            ->count();

        $nextNumber = $existingVipGlobalCount + 1;

        return Batch::create([
            'district_id' => null,
            'education_level' => null,
            'batch_number' => 'V'.$nextNumber,
            'name' => BatchName::vip('V'.$nextNumber),
            'max_capacity' => self::BATCH_CAPACITY,
            'is_full' => false,
        ]);
    }

    /**
     * Cari atau buat batch Mushaf Uji Coba. Batch ini global (lintas kecamatan)
     * dan mencampur semua jenis institusi, tetapi terpisah total dari batch
     * Reguler/VIP agar kursi uji coba tidak bercampur dengan kursi peserta umum.
     */
    private static function resolveTrialBatch(): Batch
    {
        $batch = Batch::query()
            ->whereFullByOccupancy(false)
            ->where('name', 'like', Batch::TRIAL_PREFIX.'%')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($batch) {
            return $batch;
        }

        // withTrashed: slug batch unik termasuk baris soft-deleted, jadi nomor
        // berikutnya harus melewati batch yang pernah dihapus.
        $nextNumber = Batch::withTrashed()
            ->where('name', 'like', Batch::TRIAL_PREFIX.'%')
            ->count() + 1;

        return Batch::create([
            'district_id' => null,
            'education_level' => null,
            'batch_number' => 'U'.$nextNumber,
            'name' => BatchName::ujiCoba('U'.$nextNumber),
            'max_capacity' => self::BATCH_CAPACITY,
            'is_full' => false,
        ]);
    }

    /**
     * Cari atau buat batch Mushaf Kampung per kecamatan (mencampur semua jenjang
     * dan jenis institusi). Format cetak A3 berwarna berbeda dari Reguler A4,
     * sehingga batch-nya tidak boleh tercampur dengan batch Reguler/VIP.
     */
    public static function kampungBatchForDistrict(int $districtId): Batch
    {
        $registrantDistrict = District::query()->findOrFail($districtId);

        return RetryOnUniqueViolation::run(
            fn (): Batch => DB::transaction(fn (): Batch => self::resolveKampungBatch($registrantDistrict)),
        );
    }

    private static function resolveKampungBatch(District $registrantDistrict): Batch
    {
        // Kunci baris kecamatan agar dua pendaftar Kampung pertama yang datang
        // bersamaan tidak sama-sama membuat batch baru (bentrok slug unik).
        District::query()->whereKey($registrantDistrict->id)->lockForUpdate()->first();

        $batch = Batch::query()
            ->whereFullByOccupancy(false)
            ->where('institution_type', self::KAMPUNG_BATCH_TYPE)
            ->where('district_id', $registrantDistrict->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($batch) {
            return $batch;
        }

        // withTrashed: slug batch unik termasuk baris soft-deleted, jadi nomor
        // berikutnya harus melewati batch yang pernah dihapus.
        $nextNumber = Batch::withTrashed()
            ->where('institution_type', self::KAMPUNG_BATCH_TYPE)
            ->where('district_id', $registrantDistrict->id)
            ->count() + 1;

        return Batch::create([
            'district_id' => $registrantDistrict->id,
            'education_level' => 'UMUM',
            'institution_type' => self::KAMPUNG_BATCH_TYPE,
            'batch_number' => 'K'.$nextNumber,
            'name' => BatchName::kampung($registrantDistrict->name, 'K'.$nextNumber),
            'max_capacity' => self::BATCH_CAPACITY,
            'is_full' => false,
        ]);
    }

    /**
     * Cari atau buat batch Reguler dengan urutan prioritas:
     *   1) Batch yang sudah berisi institusi persis sama (cocok via school_name_normalized
     *      supaya variasi penulisan tidak memecah klaster)
     *   2) Batch yang sudah berisi pendaftar dari kecamatan yang sama
     *   3) Batch yang sudah berisi pendaftar satu kota (4 digit pertama kode kecamatan)
     *   4) Batch kosong yang dibuat admin untuk kecamatan tersebut
     *   5) Batch baru, anchor pada kecamatan pendaftar
     *
     * Batch sekolah dipisah per jenjang (SD/SMP/SMA). Batch institusi non-sekolah
     * (MASJID/KOMUNITAS/UMUM) dipisah per jenis institusi, bukan per jenjang.
     * Batch lama tanpa institution_type tetap dianggap batch sekolah.
     */
    private static function resolveRegulerBatch(
        string $level,
        string $institutionType,
        ?string $schoolNameNormalized,
        District $registrantDistrict,
    ): Batch {
        $kotaCode = substr((string) $registrantDistrict->code, 0, 4);
        $isSchool = $institutionType === 'SEKOLAH';

        $filterInstitutionType = function ($query) use ($institutionType, $isSchool): void {
            $query->where('institution_type', $institutionType);

            if ($isSchool) {
                $query->orWhereNull('institution_type');
            }
        };

        $baseQuery = fn () => Batch::query()
            ->whereFullByOccupancy(false)
            ->where($filterInstitutionType)
            ->when($isSchool, fn ($query) => $query->where('education_level', $level))
            ->where('name', 'not like', 'Mushaf VIP%');

        // Priority 1: same school (normalized)
        $batch = $schoolNameNormalized !== null
            ? (clone $baseQuery())
                ->whereHas('registrations', fn ($q) => $q->where('school_name_normalized', $schoolNameNormalized))
                ->orderBy('id')
                ->lockForUpdate()
                ->first()
            : null;

        // Priority 2: same kecamatan (district_id)
        if (! $batch) {
            $batch = (clone $baseQuery())
                ->whereHas('registrations', fn ($q) => $q->where('district_id', $registrantDistrict->id))
                ->orderBy('id')
                ->lockForUpdate()
                ->first();
        }

        // Priority 3: same kota (district.code prefix)
        if (! $batch && $kotaCode !== '') {
            $batch = (clone $baseQuery())
                ->whereHas(
                    'registrations.district',
                    fn ($q) => $q->where('code', 'like', $kotaCode.'%')
                )
                ->orderBy('id')
                ->lockForUpdate()
                ->first();
        }

        // Priority 4: batch yang baru dibuat admin dan belum punya pendaftar.
        // Tanpa langkah ini, batch kosong tidak pernah dipakai dan sistem membuat
        // batch duplikat pada pendaftaran pertama.
        if (! $batch) {
            $batch = (clone $baseQuery())
                ->where('district_id', $registrantDistrict->id)
                ->whereDoesntHave('registrations')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();
        }

        if ($batch) {
            return $batch;
        }

        // Priority 5: new batch anchored to registrant district
        // Cast eksplisit ke integer agar tidak lex-sort
        // (mis. "9" > "10") setelah 10+ batch sejenis tercipta.
        // Nama tipe cast berbeda per driver: PostgreSQL/SQLite memakai INTEGER,
        // MySQL/MariaDB menolak INTEGER dan memakai UNSIGNED.
        $castType = match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb' => 'UNSIGNED',
            default => 'INTEGER',
        };

        $lastNumberQuery = Batch::withTrashed()
            ->where($filterInstitutionType)
            ->where('name', 'not like', 'Mushaf VIP%');

        if ($isSchool) {
            $lastNumberQuery->where('education_level', $level);
        }

        $lastNumber = (int) $lastNumberQuery->max(DB::raw("CAST(batch_number AS {$castType})"));

        $nextNumber = $lastNumber + 1;
        $label = $isSchool
            ? $level
            : ($institutionType === 'KOMUNITAS' ? 'Komunitas' : $institutionType);

        return Batch::create([
            'district_id' => $registrantDistrict->id,
            'education_level' => $level,
            'institution_type' => $institutionType,
            'batch_number' => (string) $nextNumber,
            'name' => BatchName::forDistrict($label, $registrantDistrict->name, (string) $nextNumber),
            'max_capacity' => self::BATCH_CAPACITY,
            'is_full' => false,
        ]);
    }

    private static function sendRegistrationSuccessWhatsApp(Registration $registration): void
    {
        try {
            app(RegistrationSuccessWhatsAppNotifier::class)->send($registration);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
