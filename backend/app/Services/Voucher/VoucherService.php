<?php

namespace App\Services\Voucher;

use App\Exceptions\VoucherException;
use App\Models\PriceCategory;
use App\Models\Registration;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class VoucherService
{
    /**
     * Validasi kode voucher tanpa mengunci baris. Pemanggil yang membutuhkan
     * atomisitas harus mengunci baris voucher lebih dulu di dalam transaction.
     */
    public function validateVoucher(string $code, ?string $edition = null): Voucher
    {
        $voucher = Voucher::query()->where('code', strtoupper(trim($code)))->first();

        if ($voucher === null) {
            throw new VoucherException('VOUCHER_NOT_FOUND', 'Kode voucher tidak ditemukan');
        }

        return $this->assertVoucherUsable($voucher, $edition);
    }

    /**
     * Kunci voucher, validasi ulang di dalam lock, lalu tandai terpakai dan
     * catat audit trail. Transaction milik pemanggil tetap berlaku (nested
     * transaction Laravel memakai savepoint), sehingga kegagalan setelah ini
     * membatalkan seluruhnya.
     */
    public function redeemVoucher(string $code, Registration $registration, ?User $user = null): Voucher
    {
        return DB::transaction(function () use ($code, $registration, $user) {
            $voucher = Voucher::query()
                ->where('code', strtoupper(trim($code)))
                ->lockForUpdate()
                ->first();

            if ($voucher === null) {
                throw new VoucherException('VOUCHER_NOT_FOUND', 'Kode voucher tidak ditemukan');
            }

            $this->assertVoucherUsable($voucher, $registration->edition);

            $registration->refresh();

            if ($registration->payment_status === 'success' || $registration->voucher_id !== null) {
                throw new VoucherException(
                    'VOUCHER_TARGET_ALREADY_PAID',
                    'Voucher tidak dapat dipakai untuk pendaftaran yang sudah lunas atau sudah memakai voucher',
                );
            }

            $voucher->markAsRedeemed($registration, $user);

            return $voucher->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, Voucher>
     */
    public function createVouchers(array $data, ?User $admin = null): Collection
    {
        $type = (string) ($data['price_category_slug'] ?? '');

        if ($type === '') {
            throw new InvalidArgumentException('Jenis voucher wajib dipilih.');
        }

        $amount = $data['amount']
            ?? PriceCategory::query()->where('slug', $type)->value('amount');

        return DB::transaction(function () use ($data, $admin, $type, $amount): Collection {
            $quantity = max(1, (int) ($data['quantity'] ?? 1));
            $vouchers = collect();

            for ($i = 0; $i < $quantity; $i++) {
                $vouchers->push(Voucher::query()->create([
                    'code' => Voucher::generateCode(Voucher::codePrefixFor($type)),
                    'status' => Voucher::STATUS_TERSEDIA,
                    'amount' => $amount,
                    'expired_at' => $data['expired_at'] ?? null,
                    'mitra_id' => $data['mitra_id'] ?? null,
                    'voucher_order_id' => $data['voucher_order_id'] ?? null,
                    'batch_id' => $data['batch_id'] ?? null,
                    'price_category_slug' => $type,
                    'created_by' => $admin?->id,
                    'notes' => $data['notes'] ?? null,
                ]));
            }

            return new Collection($vouchers->all());
        });
    }

    private function assertVoucherUsable(Voucher $voucher, ?string $edition): Voucher
    {
        if ($voucher->status === Voucher::STATUS_BATAL) {
            throw new VoucherException('VOUCHER_CANCELLED', 'Voucher sudah dibatalkan');
        }

        if ($voucher->status === Voucher::STATUS_TERPAKAI) {
            throw new VoucherException('VOUCHER_ALREADY_USED', 'Voucher sudah digunakan');
        }

        if ($voucher->expired_at !== null && $voucher->expired_at->lessThanOrEqualTo(now())) {
            throw new VoucherException('VOUCHER_EXPIRED', 'Voucher sudah kedaluwarsa');
        }

        $type = $voucher->price_category_slug ?? 'reguler';

        if ($edition !== null && $type !== $edition) {
            $typeName = PriceCategory::query()->where('slug', $type)->value('name') ?? ucfirst($type);
            $editionName = PriceCategory::query()->where('slug', $edition)->value('name') ?? ucfirst($edition);

            throw new VoucherException(
                'VOUCHER_INVALID_FOR_EDITION',
                "Voucher jenis {$typeName} hanya bisa dipakai untuk peserta {$editionName}.",
            );
        }

        return $voucher;
    }
}
