<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BatchCapacityExceededException;
use App\Exceptions\DuplicateRegistrationException;
use App\Exceptions\PageAllocationContentionException;
use App\Exceptions\RegistrationIdentityBusyException;
use App\Exceptions\VoucherException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\RegistrationResource;
use App\Http\Resources\Api\RegistrationStatusResource;
use App\Jobs\SendRegistrationProofEmail;
use App\Models\Mosque;
use App\Models\PriceCategory;
use App\Models\Registration;
use App\Models\Voucher;
use App\Services\Campaign\RegistrationCampaignService;
use App\Services\Communities\CommunityRegistrationService;
use App\Services\Payments\PaymentTransitionService;
use App\Services\RegistrationService;
use App\Services\Voucher\VoucherService;
use App\Support\CriticalSection;
use App\Support\IndonesianPhone;
use App\Support\OpsLog;
use App\Support\RegistrationIdentity;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RegistrationController extends Controller
{
    /**
     * Jendela deteksi submit ganda. Menutup double-click, retry jaringan, dan
     * user yang mengulang karena respons lama (notifikasi WhatsApp bisa lambat).
     */
    private const DUPLICATE_WINDOW_MINUTES = 10;

    /**
     * Menangani pendaftaran Mushaf dari API luar.
     * Dilindungi oleh Middleware 'check.api.key'.
     */
    public function store(Request $request): JsonResponse
    {
        if (! app(RegistrationCampaignService::class)->isOpen()) {
            return response()->json([
                'success' => false,
                'message' => 'Pendaftaran telah ditutup. Silakan kembali saat pendaftaran dibuka.',
            ], 422);
        }

        // 1. Validasi Input
        // Memastikan data yang dikirim sesuai dengan aturan bisnis Mushaf.
        // NIK & alamat hanya wajib bagi peserta jenjang UMUM (baik VIP maupun
        // Reguler) karena verifikasi tidak bisa lewat institusi sekolah formal.
        // Institusi non-sekolah (masjid/komunitas) diperlakukan sama: tidak ada
        // sekolah yang bisa dijadikan rujukan verifikasi.
        $institutionType = $request->input('institution_type');
        $edition = $request->input('edition');
        $isKampungEdition = $edition === RegistrationService::KAMPUNG_EDITION;
        $isVipEdition = $edition === 'vip';
        $requiresPersonalDocs = $isKampungEdition
            || $request->input('education_level') === 'UMUM'
            || (is_string($institutionType) && in_array($institutionType, ['MASJID', 'KOMUNITAS', 'UNIVERSITAS', 'UMUM', 'PERORANGAN'], true));

        $allowedInstitutionTypes = match (true) {
            $isKampungEdition => ['PERORANGAN', 'KOMUNITAS'],
            $isVipEdition => ['MASJID', 'KOMUNITAS', 'UMUM'],
            default => ['SEKOLAH', 'MASJID', 'KOMUNITAS', 'UNIVERSITAS', 'UMUM'],
        };

        // Mushaf Kampung diikuti perorangan atau komunitas warga, jadi nama
        // institusi sekolah tidak relevan. Untuk edisi lain, aturan lama tetap:
        // wajib kecuali peserta terhubung masjid atau komunitas.
        $isCommunityEnrollment = $institutionType === 'KOMUNITAS' && config('communities.enabled');
        $requiresSchoolName = ! $isKampungEdition && ! $isCommunityEnrollment && blank($request->input('mosque_id'));

        $validator = Validator::make($request->all(), [
            'district_id' => 'required|exists:districts,id',
            'education_level' => 'required|in:SD,SMP,SMA,UMUM',
            'institution_type' => [$isKampungEdition ? 'required' : 'sometimes', 'string', Rule::in($allowedInstitutionTypes)],
            'mosque_id' => ['nullable', 'integer', Rule::exists('mosques', 'id')->where('is_active', true)],
            'edition' => ['required', 'string', 'max:32', Rule::exists('price_categories', 'slug')->where('is_active', true)],
            'edition_pin' => ['sometimes', 'nullable', 'string', 'max:64'],
            'university_id' => ['required_if:institution_type,UNIVERSITAS', 'nullable', 'integer', Rule::exists('universities', 'id')],
            'name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:20',
            'school_name' => [Rule::requiredIf($requiresSchoolName), 'nullable', 'string', 'max:255'],
            'email' => 'required|email|max:255',
            'nik' => [$requiresPersonalDocs ? 'required' : 'nullable', 'string', 'digits:16'],
            'address' => [$requiresPersonalDocs ? 'required' : 'nullable', 'string', 'max:500'],
            'exclude_from_school_suggestions' => 'sometimes|boolean',
            'community_id' => ['required_if:institution_type,KOMUNITAS', 'nullable', 'integer', 'exists:communities,id'],
            'period_id' => ['required_if:institution_type,KOMUNITAS', 'nullable', 'integer', 'exists:community_periods,id'],
            'kampung_eligibility_confirmed' => $isKampungEdition ? ['required', 'accepted'] : ['nullable', 'boolean'],
            'voucher_code' => ['sometimes', 'nullable', 'string', 'max:10'],
        ], [
            'institution_type.in' => 'Kategori pendaftar tidak sesuai dengan edisi yang dipilih.',
            'institution_type.required' => 'Kategori pendaftar wajib dipilih untuk Mushaf Kampung.',
            'university_id.required_if' => 'Pilih universitas/kampus Anda.',
            'kampung_eligibility_confirmed.required' => 'Pernyataan warga non-pelajar dan domisili wajib disetujui.',
            'kampung_eligibility_confirmed.accepted' => 'Pernyataan warga non-pelajar dan domisili wajib disetujui.',
            'nik.required' => 'NIK wajib diisi untuk peserta jenjang UMUM.',
            'nik.digits' => 'NIK harus 16 digit angka sesuai KTP.',
            'address.required' => 'Alamat wajib diisi untuk peserta jenjang UMUM.',
            'address.max' => 'Alamat maksimal 500 karakter.',
            'email.required' => 'Email wajib diisi. Email dipakai untuk mengirim tiket & QR pendaftaran.',
            'email.email' => 'Format email tidak valid.',
        ]);

        // Jika validasi gagal, kirim pesan error yang detail
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $voucherCode = $validated['voucher_code'] ?? null;
        unset($validated['voucher_code']);

        // Kategori terbatas (mis. Mushaf Uji Coba) wajib menyertakan PIN yang
        // benar. Pemeriksaan ini ada di server, jadi PIN tidak bisa dilewati
        // hanya dengan memanipulasi tampilan browser.
        $editionCategory = PriceCategory::query()
            ->where('slug', $validated['edition'])
            ->first();

        if ($editionCategory?->requires_pin) {
            $pinMessage = match (true) {
                ! $editionCategory->pinIsConfigured() => 'PIN belum diatur panitia.',
                ! $editionCategory->verifyPin($validated['edition_pin'] ?? null) => 'PIN salah.',
                default => null,
            };

            if ($pinMessage !== null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data pendaftaran tidak valid.',
                    'errors' => ['edition_pin' => [$pinMessage]],
                ], 422);
            }
        }

        // Pendaftaran komunitas hanya boleh lewat jalur komunitas (Reguler +
        // fitur aktif). Tanpa guard ini, flag nonaktif membuat permintaan jatuh
        // ke jalur reguler lama dan langsung memesan halaman.
        if (($validated['institution_type'] ?? null) === 'KOMUNITAS' && ! $isCommunityEnrollment) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak valid.',
                'errors' => [
                    'institution_type' => ['Pendaftaran komunitas belum dibuka saat ini.'],
                ],
            ], 422);
        }

        if ($isVipEdition && blank($validated['institution_type'] ?? null)) {
            $validated['institution_type'] = 'UMUM';
        }

        // Kombinasi SEKOLAH + UMUM kontradiktif (sekolah tidak punya jenjang UMUM).
        // Klien lama tidak mengirim institution_type sehingga tidak terkena aturan ini.
        if (($validated['institution_type'] ?? null) === 'SEKOLAH' && $validated['education_level'] === 'UMUM') {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak valid.',
                'errors' => [
                    'institution_type' => ['Jenis institusi SEKOLAH tidak boleh memakai jenjang UMUM.'],
                ],
            ], 422);
        }

        if (! empty($validated['mosque_id']) && ($validated['institution_type'] ?? null) !== 'MASJID') {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak valid.',
                'errors' => [
                    'mosque_id' => ['Data masjid hanya boleh dipakai untuk institusi MASJID.'],
                ],
            ], 422);
        }

        if (! empty($validated['mosque_id'])) {
            $mosque = Mosque::query()->active()->findOrFail($validated['mosque_id']);
            // Nama katalog adalah nama kanonik; school_name tetap disimpan untuk
            // kompatibilitas laporan dan clustering batch.
            $validated['school_name'] = $mosque->name;
        }

        try {
            $registration = $voucherCode !== null
                ? $this->createRegistrationWithVoucher($voucherCode, $validated, $isCommunityEnrollment)
                : $this->createRegistrationWithDuplicateGuard($validated, $isCommunityEnrollment);

            // Kirim tiket (kode + QR) ke email sekali per pendaftaran baru.
            if ($registration->wasRecentlyCreated) {
                SendRegistrationProofEmail::dispatch($registration);
            }

            // 3. Eager Loading Relasi
            // Agar hasil JSON menyertakan nama kecamatan, bukan cuma ID-nya saja
            $registration->load(['district', 'batch', 'communityEnrollment.community']);

            // 4. Respon Sukses
            return response()->json([
                'success' => true,
                'message' => $registration->wasRecentlyCreated
                    ? 'Pendaftaran berhasil disimpan ke Mushaf!'
                    : 'Pendaftaran dengan data ini sudah tercatat. Gunakan kode pendaftaran yang sama.',
                'duplicate' => ! $registration->wasRecentlyCreated,
                'data' => RegistrationResource::make($registration),
            ], $registration->wasRecentlyCreated ? 201 : 200);

        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (DuplicateRegistrationException $e) {
            return $this->duplicateRegistrationResponse($e->registration, $voucherCode !== null);
        } catch (RegistrationIdentityBusyException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => ['identity' => [$e->getMessage()]],
            ], 409);
        } catch (VoucherException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran tidak valid.',
                'errors' => ['voucher_code' => [$e->getMessage()]],
            ], 422);
        } catch (BatchCapacityExceededException|PageAllocationContentionException $e) {
            OpsLog::warning('registration.allocation_exhausted', [
                'district_id' => $validated['district_id'] ?? null,
                'education_level' => $validated['education_level'] ?? null,
                'edition' => $validated['edition'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Kuota batch saat ini sedang penuh. Silakan coba lagi beberapa saat lagi atau hubungi panitia.',
            ], 409);
        } catch (UniqueConstraintViolationException $e) {
            // Jaring terakhir bila dua request identitas sama lolos pengecekan
            // aplikasi: transaksi sudah dibatalkan, jadi baris pemenang terlihat.
            $existing = RegistrationIdentity::findBlocking(RegistrationIdentity::hashesFor(
                $validated['nik'] ?? null,
                $validated['name'] ?? null,
                $validated['phone_number'] ?? null,
            ));

            if ($existing !== null) {
                return $this->duplicateRegistrationResponse($existing, $voucherCode !== null);
            }

            return $this->systemErrorResponse($e);
        } catch (\Exception $e) {
            return $this->systemErrorResponse($e);
        }
    }

    private function duplicateRegistrationResponse(Registration $existing, bool $voucherPath): JsonResponse
    {
        $message = DuplicateRegistrationException::messageFor($existing);

        if (! $voucherPath && $existing->payment_status === 'pending') {
            $existing->load(['district', 'batch', 'communityEnrollment.community']);

            return response()->json([
                'success' => true,
                'message' => 'Pendaftaran dengan data ini sudah tercatat. Gunakan kode pendaftaran yang sama.',
                'duplicate' => true,
                'data' => RegistrationResource::make($existing),
            ]);
        }

        if ($voucherPath && $existing->payment_status === 'pending') {
            $message .= ' Voucher tidak dipakai; selesaikan atau batalkan pendaftaran lama terlebih dahulu.';
        }

        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => ['identity' => [$message]],
            'data' => [
                'registration_code' => $existing->registration_code ?: $existing->payment_order_id,
                'payment_status' => $existing->payment_status,
            ],
        ], 409);
    }

    private function systemErrorResponse(\Exception $e): JsonResponse
    {
        $response = [
            'success' => false,
            'message' => 'Terjadi kesalahan sistem saat memproses pendaftaran.',
        ];

        if (config('app.debug')) {
            $response['error'] = $e->getMessage();
        }

        return response()->json($response, 500);
    }

    /**
     * Cek status pendaftaran berdasarkan registration code.
     */
    /**
     * Buat pendaftaran dengan voucher dalam satu transaction.
     *
     * Urutan penting: kunci baris voucher LEBIH DULU (urutan lock konsisten),
     * validasi, buat pendaftaran, tandai voucher terpakai (masih pending agar
     * tidak ditolak guard "sudah lunas"), baru tandai lunas lewat jalur resmi
     * PaymentTransitionService. Kegagalan di titik mana pun membatalkan
     * semuanya, termasuk pemakaian voucher.
     *
     * @param  array<string, mixed>  $validated
     */
    private function createRegistrationWithVoucher(string $voucherCode, array $validated, bool $isCommunityEnrollment): Registration
    {
        $voucherService = app(VoucherService::class);

        return DB::transaction(function () use ($voucherCode, $validated, $isCommunityEnrollment, $voucherService): Registration {
            $voucher = Voucher::query()
                ->where('code', strtoupper(trim($voucherCode)))
                ->lockForUpdate()
                ->first();

            if ($voucher === null) {
                throw new VoucherException('VOUCHER_NOT_FOUND', 'Kode voucher tidak ditemukan');
            }

            $voucherService->validateVoucher($voucher->code, $validated['edition'] ?? null);

            $registration = $this->createRegistrationWithDuplicateGuard($validated, $isCommunityEnrollment);

            // Guard anti-submit-ganda bisa mengembalikan pendaftaran lama;
            // voucher tidak boleh dipakai untuk melunasi pendaftaran lama itu.
            if (! $registration->wasRecentlyCreated) {
                throw new DuplicateRegistrationException($registration);
            }

            $voucherService->redeemVoucher($voucher->code, $registration);

            app(PaymentTransitionService::class)->apply(
                $registration,
                'success',
                'voucher',
                null,
                'voucher',
                $registration->paymentOrderId(),
                'voucher:'.$voucher->code,
            );

            $registration->update([
                'voucher_id' => $voucher->id,
                'payment_method' => 'cash_voucher',
            ]);

            return $registration->refresh();
        });
    }

    /**
     * Buat pendaftaran dengan proteksi submit ganda.
     *
     * Lock per sidik jari (telepon + nama + wilayah + edisi) membuat dua request
     * identik yang datang bersamaan diproses berurutan: yang kedua melihat baris
     * yang baru dibuat dan mengembalikannya, bukan membuat pendaftaran kedua.
     *
     * @param  array<string, mixed>  $validated
     */
    private function createRegistrationWithDuplicateGuard(array $validated, bool $isCommunityEnrollment): Registration
    {
        $fingerprint = $this->registrationFingerprint($validated);

        if ($fingerprint === null) {
            return $this->createNewRegistration($validated, $isCommunityEnrollment);
        }

        try {
            return CriticalSection::run(
                'register:'.$fingerprint,
                90,
                15,
                function () use ($validated, $isCommunityEnrollment): Registration {
                    $existing = $this->findRecentDuplicate($validated);

                    if ($existing !== null) {
                        OpsLog::info('registration.duplicate_submission_blocked', [
                            'registration_id' => $existing->id,
                            'registration_code' => $existing->registration_code,
                            'phone_number' => $existing->phone_number,
                        ]);

                        return $existing;
                    }

                    return $this->createNewRegistration($validated, $isCommunityEnrollment);
                },
            );
        } catch (LockTimeoutException) {
            /*
             * Lock hanya optimisasi anti-duplikat. Sebelum menyerah, periksa
             * sekali lagi: request pertama biasanya sudah commit barisnya
             * meskipun masih mengirim notifikasi WhatsApp.
             */
            return $this->findRecentDuplicate($validated)
                ?? $this->createNewRegistration($validated, $isCommunityEnrollment);
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function createNewRegistration(array $validated, bool $isCommunityEnrollment): Registration
    {
        if ($isCommunityEnrollment) {
            return app(CommunityRegistrationService::class)->register($validated);
        }

        // Service ini menangani harga, kode pendaftaran, dan nomor halaman.
        return RegistrationService::register($validated);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function registrationFingerprint(array $validated): ?string
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget((string) ($validated['phone_number'] ?? ''));

        if ($phone === '') {
            return null;
        }

        $institutionType = (string) ($validated['institution_type'] ?? '');
        $isCommunity = $institutionType === 'KOMUNITAS';

        $parts = [
            $phone,
            $institutionType,
            (string) ($validated['edition'] ?? 'reguler'),
            (string) ($validated['education_level'] ?? ''),
            (string) ($validated['district_id'] ?? ''),
            $this->normalizeComparableValue((string) ($validated['name'] ?? '')),
            $isCommunity
                ? 'community:'.($validated['community_id'] ?? '').':'.($validated['period_id'] ?? '')
                : $this->normalizeComparableValue((string) ($validated['school_name'] ?? '')),
        ];

        return sha1(implode('|', $parts));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function findRecentDuplicate(array $validated): ?Registration
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget((string) ($validated['phone_number'] ?? ''));

        if ($phone === '') {
            return null;
        }

        $institutionType = (string) ($validated['institution_type'] ?? '');
        $isCommunity = $institutionType === 'KOMUNITAS';
        $edition = (string) ($validated['edition'] ?? 'reguler');

        $query = Registration::query()
            ->with(['district', 'batch', 'communityEnrollment.community'])
            ->where('phone_number', $phone)
            ->where('district_id', (int) ($validated['district_id'] ?? 0))
            ->where('edition', $edition)
            ->where('education_level', (string) ($validated['education_level'] ?? ''))
            ->where('payment_status', 'pending')
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->latest('id')
            ->limit(10);

        if ($isCommunity) {
            $query->whereHas('communityEnrollment', function ($relation) use ($validated): void {
                $relation->where('community_id', (int) ($validated['community_id'] ?? 0))
                    ->where('period_id', (int) ($validated['period_id'] ?? 0));
            });
        }

        $name = $this->normalizeComparableValue((string) ($validated['name'] ?? ''));
        $compareSchool = ! $isCommunity && $edition !== RegistrationService::KAMPUNG_EDITION;
        $school = $this->normalizeComparableValue((string) ($validated['school_name'] ?? ''));

        return $query->get()->first(function (Registration $registration) use ($name, $school, $compareSchool): bool {
            if ($this->normalizeComparableValue((string) $registration->name) !== $name) {
                return false;
            }

            if (! $compareSchool) {
                return true;
            }

            return $this->normalizeComparableValue((string) $registration->school_name) === $school;
        });
    }

    private function normalizeComparableValue(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }

    public function statusLookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lookup' => ['required', 'string', 'max:255'],
        ]);

        return $this->lookupRegistrationStatus($validated['lookup']);
    }

    /**
     * Cek status pendaftaran berdasarkan registration code.
     */
    public function status(string $registrationCode): JsonResponse
    {
        return $this->lookupRegistrationStatus($registrationCode);
    }

    private function lookupRegistrationStatus(string $lookupValue): JsonResponse
    {
        try {
            $registrations = $this->findMatchingRegistrations($lookupValue);

            if ($registrations->isEmpty()) {
                throw new ModelNotFoundException;
            }

            $message = $registrations->count() > 1
                ? 'Beberapa pendaftaran ditemukan untuk data ini. Pilih detail di bawah.'
                : 'Status pendaftaran ditemukan.';

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $registrations
                    ->map(fn (Registration $registration) => RegistrationStatusResource::make($registration)->resolve())
                    ->values()
                    ->all(),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Kode pendaftaran atau nomor WhatsApp tidak ditemukan.',
            ], 404);
        } catch (\Exception $e) {
            $response = [
                'success' => false,
                'message' => 'Terjadi kesalahan sistem saat memproses status pendaftaran.',
            ];

            if (config('app.debug')) {
                $response['error'] = $e->getMessage();
            }

            return response()->json($response, 500);
        }
    }

    private function findMatchingRegistrations(string $lookupValue): Collection
    {
        $lookup = mb_strtoupper((string) preg_replace('/\s+/', '', $lookupValue));
        $phoneNorm = IndonesianPhone::normalizeWhatsAppTarget($lookupValue);

        $exactCodeMatches = $this->baseLookupQuery()
            ->where(function ($query) use ($lookup): void {
                $query->where('registration_code', $lookup)
                    ->orWhere('payment_order_id', $lookup)
                    ->orWhere('midtrans_order_id', $lookup);
            })
            ->get();

        if ($exactCodeMatches->isNotEmpty()) {
            return $exactCodeMatches;
        }

        $exactPaymentReferenceMatches = $this->baseLookupQuery()
            ->where('payment_order_id', $lookup)
            ->get();

        if ($exactPaymentReferenceMatches->isNotEmpty()) {
            return $exactPaymentReferenceMatches;
        }

        if ($this->looksLikePhoneLookup($lookupValue, $phoneNorm)) {
            $phoneMatches = $this->baseLookupQuery()
                ->where('phone_number', $phoneNorm)
                ->get();

            if ($phoneMatches->isNotEmpty()) {
                return $phoneMatches;
            }
        }

        if (! $this->looksLikeSuffixLookup($lookup)) {
            return new Collection;
        }

        return $this->baseLookupQuery()
            ->where('registration_code', 'like', '%-'.$lookup)
            ->get()
            ->filter(fn (Registration $registration): bool => $this->extractLastCodeSegment($registration->registration_code) === $lookup)
            ->values();
    }

    private function baseLookupQuery()
    {
        return Registration::query()
            ->with(['district', 'batch', 'communityEnrollment.community'])
            ->orderByDesc('id');
    }

    private function looksLikePhoneLookup(string $lookupValue, string $phoneNorm): bool
    {
        if ($phoneNorm === '' || strlen($phoneNorm) < 9) {
            return false;
        }

        return preg_match('/^[\d\s()+-]+$/', trim($lookupValue)) === 1;
    }

    private function looksLikeSuffixLookup(string $lookup): bool
    {
        if ($lookup === '' || str_contains($lookup, '-')) {
            return false;
        }

        return preg_match('/^[A-Z0-9]{4,16}$/', $lookup) === 1;
    }

    private function extractLastCodeSegment(string $registrationCode): string
    {
        $position = strrpos($registrationCode, '-');

        return $position === false
            ? mb_strtoupper($registrationCode)
            : mb_strtoupper(substr($registrationCode, $position + 1));
    }
}
