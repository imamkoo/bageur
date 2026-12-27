<?php

namespace App\Models;

use App\Support\RegistrationIdentity;
use App\Support\SchoolNameNormalizer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Registration extends Model
{
    use HasFactory, SoftDeletes;

    private ?int $originalBatchIdBeforeSave = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'exclude_from_school_suggestions' => 'boolean',
            'whatsapp_payment_notified_at' => 'datetime',
            'payment_status_updated_at' => 'datetime',
            'payment_expires_at' => 'datetime',
            'snap_token_expires_at' => 'datetime',
            'first_payment_success_at' => 'datetime',
            'kampung_eligibility_confirmed_at' => 'datetime',
        ];
    }

    protected $fillable = [
        'batch_id',
        'voucher_id',
        'allocation_group_id',
        'district_id',
        'university_id',
        'mosque_id',
        'education_level',
        'institution_type',
        'edition',
        'name',
        'phone_number',
        'email',
        'nik',
        'address',
        'school_name',
        'school_name_normalized',
        'exclude_from_school_suggestions',
        'registration_code',
        'payment_order_id',
        'midtrans_order_id',
        'snap_token',
        'snap_token_expires_at',
        'payment_expires_at',
        'first_payment_success_at',
        'page_number',
        'base_price',
        'total_payment',
        'payment_status',
        'payment_method',
        'whatsapp_payment_notified_at',
        'payment_exception_reason', 'payment_status_updated_at',
        'payment_receipt',
        'kampung_eligibility_confirmed_at',
        'kampung_declaration_version',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $registration): void {
            if ((! $registration->exists || $registration->isDirty('page_number')) && $registration->page_number !== null) {
                Validator::make(
                    ['page_number' => $registration->page_number],
                    ['page_number' => ['required', 'integer', 'between:1,603']],
                )->validate();
            }

            if ($registration->isDirty('school_name') || $registration->school_name_normalized === null) {
                $registration->school_name_normalized = SchoolNameNormalizer::normalize($registration->school_name);
            }

            $registration->syncIdentityHashes();
        });

        static::updating(function (self $registration): void {
            if ($registration->isDirty('batch_id')) {
                $registration->originalBatchIdBeforeSave = $registration->getOriginal('batch_id');
            }

            if (($registration->isDirty('batch_id') || $registration->isDirty('page_number') || $registration->isDirty('allocation_group_id'))
                && \DB::table('community_allocations')->where('registration_id', $registration->id)->whereNotNull('allocated_at')->exists()) {
                throw new \LogicException('Finalized community mushaf allocations cannot be changed.');
            }
        });

        static::saved(function (self $registration): void {
            $registration->syncTouchedBatchFullness();
        });

        static::deleting(function (self $registration): void {
            if (\DB::table('community_allocations')->where('registration_id', $registration->id)->whereNotNull('allocated_at')->exists()) {
                throw new \LogicException('Finalized community mushaf allocations cannot be deleted.');
            }

            if (! $registration->isForceDeleting()) {
                $reservation = $registration->pageReservation()->whereIn('status', ['held', 'paid'])->first();
                if ($reservation) {
                    $reservation->update(['status' => 'released', 'active_slot' => null, 'released_at' => now(), 'release_reason' => 'registration_soft_deleted', 'released_by' => 'system']);
                    \DB::table('page_allocation_events')->insert(['page_reservation_id' => $reservation->id, 'registration_id' => $registration->id, 'from_page' => $reservation->page_number, 'action' => 'released', 'actor' => 'system', 'reason' => 'registration_soft_deleted', 'created_at' => now()]);
                }

                // Identitas ikut dilepas agar peserta bisa mendaftar lagi;
                // restore akan mencoba mengambilnya kembali.
                if ($registration->nik_hash !== null || $registration->phone_name_hash !== null) {
                    $registration->nik_hash = null;
                    $registration->phone_name_hash = null;
                    $registration->saveQuietly();
                }
            }
        });

        static::deleted(function (self $registration): void {
            $registration->syncCurrentBatchFullness();
        });

        static::restoring(function (self $registration): void {
            if (! RegistrationIdentity::isBlockingStatus($registration->payment_status)) {
                return;
            }

            $hashes = RegistrationIdentity::hashesFor($registration->nik, $registration->name, $registration->phone_number);
            $owner = RegistrationIdentity::findBlocking($hashes, $registration->id);

            if ($owner !== null) {
                $code = $owner->registration_code ?: ($owner->payment_order_id ?: '-');

                throw ValidationException::withMessages([
                    'nik' => ["Pendaftaran tidak dapat dipulihkan: identitas ini sudah dipakai pendaftaran lain (kode {$code})."],
                ]);
            }

            $registration->nik_hash = $hashes['nik_hash'];
            $registration->phone_name_hash = $hashes['phone_name_hash'];
        });

        static::restored(function (self $registration): void {
            $registration->syncCurrentBatchFullness();
        });

        static::forceDeleted(function (self $registration): void {
            $registration->syncCurrentBatchFullness();
        });
    }

    public function paymentOrderId(): string
    {
        return $this->payment_order_id ?? $this->registration_code;
    }

    /**
     * Tenggat pembayaran tetap untuk pendaftaran ini.
     *
     * Registrasi komunitas menyimpan tenggatnya sendiri di `payment_expires_at`.
     * Registrasi biasa memakai jendela bayar (tahan kursi) dihitung dari
     * `created_at`, sehingga membuka ulang popup Snap tidak pernah memperpanjang
     * waktu bayar maupun masa berlaku kode pendaftaran.
     */
    /**
     * Jendela bayar dalam menit: batas tetap yang sama untuk Snap, kode
     * pendaftaran, dan hitungan admin.
     */
    public static function paymentWindowMinutes(): int
    {
        return max(5, min(
            (int) config('midtrans.snap_expiry_minutes', 60),
            (int) config('registration.unpaid_expiry_minutes', 60),
        ));
    }

    public function paymentDeadline(): ?CarbonInterface
    {
        if ($this->payment_expires_at !== null) {
            return $this->payment_expires_at;
        }

        if ($this->created_at === null) {
            return null;
        }

        return $this->created_at->copy()->addMinutes(self::paymentWindowMinutes());
    }

    /**
     * Pendaftaran yang masih benar-benar menunggu pembayaran.
     *
     * Mirrors paymentDeadline(): tenggat tersimpan diutamakan, lalu jendela
     * dari created_at. Baris pending yang sudah lewat tenggat tidak dihitung.
     */
    public function scopeAwaitingPayment(Builder $query): Builder
    {
        $minutes = self::paymentWindowMinutes();

        return $query->where('payment_status', 'pending')
            ->where(function (Builder $query) use ($minutes): void {
                $query->where('payment_expires_at', '>', now())
                    ->orWhere(function (Builder $query) use ($minutes): void {
                        $query->whereNull('payment_expires_at')
                            ->where('created_at', '>', now()->subMinutes($minutes));
                    });
            });
    }

    /**
     * Status pembayaran yang ditampilkan, termasuk kedaluwarsa.
     *
     * Baris `pending` yang sudah melewati tenggat ditampilkan sebagai
     * `expired` walau scheduler belum sempat mengubah status tersimpannya.
     * Status final lain (success, failed, canceled, perlu tinjauan) tidak
     * pernah ditimpa.
     */
    public function effectivePaymentStatus(): string
    {
        if ($this->payment_status !== 'pending') {
            return (string) $this->payment_status;
        }

        $deadline = $this->paymentDeadline();

        if ($deadline !== null && $deadline->isPast()) {
            return 'expired';
        }

        return 'pending';
    }

    /**
     * Order ID yang dipakai untuk transaksi Midtrans. Dipisahkan dari
     * payment_order_id agar referensi publik (kode komunitas) tidak berubah
     * saat transaksi lama harus diganti dengan order ID baru.
     */
    public function midtransOrderId(): string
    {
        return $this->midtrans_order_id ?: $this->paymentOrderId();
    }

    public function hasReusableSnapToken(): bool
    {
        return is_string($this->snap_token)
            && $this->snap_token !== ''
            && ($this->snap_token_expires_at === null || $this->snap_token_expires_at->isFuture());
    }

    public function allocationGroup(): BelongsTo
    {
        return $this->belongsTo(AllocationGroup::class);
    }

    public function communityEnrollment(): HasOne
    {
        return $this->hasOne(CommunityEnrollment::class);
    }

    public function pageReservation(): HasOne
    {
        return $this->hasOne(PageReservation::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * Voucher yang dipakai pendaftaran ini. Bisa kosong bila voucher sudah
     * diganti atau pendaftaran memakai pembayaran biasa.
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /**
     * Riwayat pemakaian voucher; dipakai sebagai cadangan bila tautan
     * voucher_id pada pendaftaran sudah dilepas.
     */
    public function voucherUses(): HasMany
    {
        return $this->hasMany(VoucherUse::class);
    }

    // Jika Anda ingin memastikan district juga terhubung
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function mosque(): BelongsTo
    {
        return $this->belongsTo(Mosque::class);
    }

    public function scopeWhereUmum(Builder $query): Builder
    {
        return $query->where('education_level', 'UMUM');
    }

    public function scopeWhereNonUmum(Builder $query): Builder
    {
        return $query
            ->whereNotNull('education_level')
            ->where('education_level', '!=', 'UMUM');
    }

    public function scopeWhereLegacyOrUnknownLevel(Builder $query): Builder
    {
        return $query->whereNull('education_level');
    }

    /**
     * Jaga invariant: hash non-null berarti pendaftaran memblokir identitas.
     *
     * Hash diisi saat dibuat dan dilepas saat status menjadi non-blocking.
     * Status blocking yang didapat dari transisi non-blocking (mis. late
     * settlement setelah canceled) sengaja dibiarkan tanpa hash; kasus itu
     * diselesaikan admin.
     */
    private function syncIdentityHashes(): void
    {
        if (! RegistrationIdentity::isBlockingStatus($this->payment_status)) {
            $this->nik_hash = null;
            $this->phone_name_hash = null;

            return;
        }

        if ($this->exists) {
            if ($this->isDirty('payment_status')
                && ! RegistrationIdentity::isBlockingStatus((string) $this->getOriginal('payment_status'))) {
                return;
            }

            // Tidak ada perubahan identitas: hash lama (atau null pada kasus
            // late settlement) dibiarkan apa adanya.
            if (! $this->isDirty(['nik', 'name', 'phone_number'])) {
                return;
            }
        }

        $hashes = RegistrationIdentity::hashesFor($this->nik, $this->name, $this->phone_number);
        $this->nik_hash = $hashes['nik_hash'];
        $this->phone_name_hash = $hashes['phone_name_hash'];
    }

    private function syncTouchedBatchFullness(): void
    {
        $batchIds = collect([
            $this->batch_id,
            $this->originalBatchIdBeforeSave,
        ])
            ->filter()
            ->unique()
            ->values();

        if ($batchIds->isEmpty()) {
            $this->originalBatchIdBeforeSave = null;

            return;
        }

        Batch::query()
            ->whereIn('id', $batchIds)
            ->get()
            ->each(fn (Batch $batch) => $batch->syncFullness());

        $this->originalBatchIdBeforeSave = null;
    }

    private function syncCurrentBatchFullness(): void
    {
        if ($this->batch_id === null) {
            return;
        }

        Batch::query()
            ->whereKey($this->batch_id)
            ->get()
            ->each(fn (Batch $batch) => $batch->syncFullness());
    }
}
