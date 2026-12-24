<?php

namespace App\Services\Voucher;

use App\Contracts\CreatesSnapPaymentToken;
use App\Exceptions\VoucherException;
use App\Models\Setting;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Services\Midtrans\MidtransReconciliationClient;
use App\Support\IndonesianPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Satu pintu pesanan voucher Mitra: pembuatan akun + pesanan, penerbitan
 * token Snap, dan penerbitan voucher setelah pembayaran dikonfirmasi.
 *
 * Nominal pesanan adalah snapshot saat dibuat, sehingga perubahan harga
 * atau cashback oleh admin tidak mengubah pesanan yang sudah menunggu bayar.
 */
final class VoucherOrderService
{
    public function __construct(
        private readonly CreatesSnapPaymentToken $snapTokenService,
    ) {}

    /**
     * @return array{order: VoucherOrder, created_user: bool}
     */
    public function createOrder(string $name, string $phone, string $pin, int $quantity): array
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget($phone);

        if ($phone === '') {
            throw ValidationException::withMessages(['phone' => 'Nomor HP tidak valid.']);
        }

        $minimum = Setting::minVoucherQty();

        if ($quantity < $minimum) {
            throw ValidationException::withMessages([
                'quantity' => "Minimal {$minimum} voucher per pesanan.",
            ]);
        }

        return DB::transaction(function () use ($name, $phone, $pin, $quantity): array {
            $user = User::query()->where('phone_number', $phone)->lockForUpdate()->first();
            $createdUser = false;

            if ($user === null) {
                $user = User::query()->create([
                    'name' => trim($name),
                    'email' => $phone.'@mitra.local',
                    'phone_number' => $phone,
                    'role' => 'mitra',
                    'password' => Str::random(40),
                    'pin_hash' => $pin,
                ]);
                $createdUser = true;
            } else {
                $user->verifyMitraPin($pin);
            }

            $unitPrice = VoucherOrder::UNIT_PRICE;
            $cashback = $quantity >= Setting::minCashbackQty()
                ? min(Setting::cashbackPerVoucher(), $unitPrice - 1)
                : 0;
            $total = $quantity * ($unitPrice - $cashback);

            $order = VoucherOrder::query()->create([
                'order_code' => $this->newOrderCode(),
                'user_id' => $user->id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'cashback_per_voucher' => $cashback,
                'total_amount' => $total,
                'status' => VoucherOrder::STATUS_MENUNGGU,
                'expires_at' => now()->addMinutes(max(5, (int) config('midtrans.snap_expiry_minutes', 60))),
            ]);

            return ['order' => $order, 'created_user' => $createdUser];
        });
    }

    public function issueSnapToken(VoucherOrder $order): VoucherOrder
    {
        if (! $order->isPayable()) {
            throw new VoucherException('ORDER_NOT_PAYABLE', 'Pesanan ini tidak bisa dibayar lagi.');
        }

        $token = $this->snapTokenService->createTokenForVoucherOrder($order);

        $order->update([
            'snap_token' => $token,
            'snap_token_expires_at' => $order->expires_at,
        ]);

        return $order->refresh();
    }

    /**
     * Terbitkan voucher tepat sebanyak quantity, sekali saja. Dipanggil dari
     * webhook maupun sinkronisasi status; aman untuk notifikasi ganda karena
     * baris pesanan dikunci dan jumlah voucher yang sudah ada dihitung ulang.
     */
    public function markPaid(VoucherOrder $order, ?string $transactionId = null): VoucherOrder
    {
        return DB::transaction(function () use ($order, $transactionId): VoucherOrder {
            $locked = VoucherOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === VoucherOrder::STATUS_LUNAS) {
                return $locked;
            }

            $issued = Voucher::query()->where('voucher_order_id', $locked->id)->count();

            for ($i = $issued; $i < $locked->quantity; $i++) {
                Voucher::query()->create([
                    'code' => Voucher::generateCode(),
                    'mitra_id' => $locked->user_id,
                    'voucher_order_id' => $locked->id,
                    'amount' => $locked->unit_price,
                    'status' => Voucher::STATUS_TERBIT,
                ]);
            }

            $locked->update([
                'status' => VoucherOrder::STATUS_LUNAS,
                'paid_at' => now(),
                'midtrans_transaction_id' => $transactionId,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Tandai pesanan menunggu bayar yang melewati batas bayar sebagai
     * kedaluwarsa. Dipanggil scheduler tiap menit dan saat pesanan dibuka.
     */
    public function expireOverdue(int $limit = 500): int
    {
        $count = 0;

        VoucherOrder::query()
            ->where('status', VoucherOrder::STATUS_MENUNGGU)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById($limit, function ($orders) use (&$count): void {
                foreach ($orders as $order) {
                    if ($this->expireIfOverdue($order)) {
                        $count++;
                    }
                }
            });

        return $count;
    }

    public function expireIfOverdue(VoucherOrder $order): bool
    {
        if (! $order->isOverdue()) {
            return false;
        }

        $expired = DB::transaction(function () use ($order): bool {
            $locked = VoucherOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if ($locked === null || ! $locked->isOverdue()) {
                return false;
            }

            $locked->update(['status' => VoucherOrder::STATUS_KEDALUWARSA]);

            return true;
        });

        if ($expired) {
            $order->refresh();
        }

        return $expired;
    }

    public function markFailed(VoucherOrder $order, string $status, ?string $note = null): VoucherOrder
    {
        if ($order->status === VoucherOrder::STATUS_LUNAS) {
            return $order;
        }

        $order->update([
            'status' => $status,
            'notes' => $note ?? $order->notes,
        ]);

        return $order->refresh();
    }

    /**
     * Terapkan status mentah Midtrans. Status yang tidak dikenal tidak
     * mengubah apa pun: jangan pernah menyimpulkan gagal dari ketiadaan kabar.
     */
    public function applyGatewayStatus(
        VoucherOrder $order,
        string $transactionStatus,
        ?string $fraudStatus = null,
        ?string $transactionId = null,
    ): VoucherOrder {
        return match (true) {
            $transactionStatus === 'settlement' => $this->markPaid($order, $transactionId),
            $transactionStatus === 'capture' && ! in_array($fraudStatus, ['challenge', 'deny'], true) => $this->markPaid($order, $transactionId),
            $transactionStatus === 'expire' => $this->markFailed($order, VoucherOrder::STATUS_KEDALUWARSA, 'Kedaluwarsa dari Midtrans'),
            in_array($transactionStatus, ['cancel', 'deny', 'failure'], true) => $this->markFailed($order, VoucherOrder::STATUS_GAGAL, 'Pembayaran '.$transactionStatus),
            default => $order->refresh(),
        };
    }

    public function syncFromGateway(VoucherOrder $order, MidtransReconciliationClient $client): VoucherOrder
    {
        $result = $client->checkStatus($order->midtransOrderId());

        if ($result->status === 'error') {
            throw new VoucherException('ORDER_SYNC_FAILED', 'Gagal memeriksa status pembayaran. Coba lagi.');
        }

        if ($result->status === 'not_found') {
            return $order->refresh();
        }

        if ($result->grossAmount !== null
            && (int) round($result->grossAmount) !== $order->total_amount
            && ! $order->isPaid()) {
            throw new VoucherException('ORDER_AMOUNT_MISMATCH', 'Jumlah pembayaran tidak cocok.');
        }

        return $this->applyGatewayStatus($order, $result->status, $result->fraudStatus);
    }

    private function newOrderCode(): string
    {
        $prefix = strtoupper((string) config('services.hub.program'));

        do {
            $code = $prefix.'-VCH-'.Str::upper(Str::random(8));
        } while (VoucherOrder::query()->where('order_code', $code)->exists());

        return $code;
    }
}
