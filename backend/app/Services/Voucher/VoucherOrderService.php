<?php

namespace App\Services\Voucher;

use App\Contracts\CreatesSnapPaymentToken;
use App\Exceptions\VoucherException;
use App\Models\PriceCategory;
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
     * @param  array<int, array{price_category_slug?: string, quantity?: int|string}>  $items
     * @return array{order: VoucherOrder, created_user: bool}
     */
    public function createOrder(string $name, string $phone, string $pin, array $items): array
    {
        $phone = IndonesianPhone::normalizeWhatsAppTarget($phone);

        if ($phone === '') {
            throw ValidationException::withMessages(['phone' => 'Nomor HP tidak valid.']);
        }

        $normalized = $this->normalizeItems($items);

        return DB::transaction(function () use ($name, $phone, $pin, $normalized): array {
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

            return ['order' => $this->persistOrder($user, $normalized), 'created_user' => $createdUser];
        });
    }

    /**
     * Buat pesanan untuk Mitra yang sudah terautentikasi. Identitas diambil
     * dari sesi server, bukan dari input klien, agar checkout tidak membuat
     * akun ganda atau meminta PIN ulang.
     *
     * @param  array<int, array{price_category_slug?: string, quantity?: int|string}>  $items
     */
    public function createOrderForMitra(User $mitra, array $items): VoucherOrder
    {
        $normalized = $this->normalizeItems($items);

        return DB::transaction(function () use ($mitra, $normalized): VoucherOrder {
            $user = User::query()->whereKey($mitra->id)->lockForUpdate()->firstOrFail();

            return $this->persistOrder($user, $normalized);
        });
    }

    /**
     * @param  array<int, array{price_category_slug: string, quantity: int, unit_price: int, cashback_per_voucher: int}>  $normalized
     */
    private function persistOrder(User $user, array $normalized): VoucherOrder
    {
        $quantity = array_sum(array_column($normalized, 'quantity'));
        $total = array_sum(array_map(
            fn (array $item): int => $item['quantity'] * ($item['unit_price'] - $item['cashback_per_voucher']),
            $normalized,
        ));

        $order = VoucherOrder::query()->create([
            'order_code' => $this->newOrderCode(),
            'user_id' => $user->id,
            'quantity' => $quantity,
            'total_amount' => $total,
            'status' => VoucherOrder::STATUS_MENUNGGU,
            'expires_at' => now()->addMinutes(max(5, (int) config('midtrans.snap_expiry_minutes', 60))),
        ]);

        $order->items()->createMany($normalized);

        return $order;
    }

    /**
     * Harga dan cashback dikunci per jenis saat pesanan dibuat, sehingga
     * perubahan pengaturan admin tidak mengubah pesanan yang menunggu bayar.
     *
     * @param  array<int, array{price_category_slug?: string, quantity?: int|string}>  $items
     * @return array<int, array{price_category_slug: string, quantity: int, unit_price: int, cashback_per_voucher: int}>
     */
    private function normalizeItems(array $items): array
    {
        $categories = PriceCategory::query()->voucherEligible()->get(['slug', 'name', 'amount'])->keyBy('slug');
        $minimum = Setting::minVoucherQty();
        $merged = [];

        foreach ($items as $item) {
            $slug = strtolower(trim((string) ($item['price_category_slug'] ?? '')));
            $quantity = (int) ($item['quantity'] ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            if (! $categories->has($slug)) {
                throw ValidationException::withMessages(['items' => ["Jenis voucher {$slug} tidak tersedia."]]);
            }

            $merged[$slug] = ($merged[$slug] ?? 0) + $quantity;
        }

        if ($merged === []) {
            throw ValidationException::withMessages(['items' => 'Pilih minimal satu jenis voucher.']);
        }

        foreach ($merged as $slug => $quantity) {
            if ($quantity < $minimum) {
                $name = $categories->get($slug)->name;

                throw ValidationException::withMessages([
                    'items' => ["Minimal {$minimum} voucher untuk jenis {$name}."],
                ]);
            }
        }

        if (array_sum($merged) > 10000) {
            throw ValidationException::withMessages(['items' => 'Maksimal 10.000 voucher per pesanan.']);
        }

        $cashbackPerVoucher = Setting::cashbackPerVoucher();
        $minCashback = Setting::minCashbackQty();
        $normalized = [];

        foreach ($merged as $slug => $quantity) {
            $price = (int) $categories->get($slug)->amount;

            $normalized[] = [
                'price_category_slug' => $slug,
                'quantity' => $quantity,
                'unit_price' => $price,
                // Cashback tidak boleh melebihi harga jenis.
                'cashback_per_voucher' => $quantity >= $minCashback
                    ? max(0, min($cashbackPerVoucher, $price - 1))
                    : 0,
            ];
        }

        return $normalized;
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
     * Terbitkan voucher tepat sebanyak quantity tiap jenis, sekali saja.
     * Dipanggil dari webhook maupun sinkronisasi status; aman untuk
     * notifikasi ganda karena baris pesanan dikunci dan jumlah voucher
     * yang sudah ada dihitung ulang per jenis.
     */
    public function markPaid(VoucherOrder $order, ?string $transactionId = null): VoucherOrder
    {
        return DB::transaction(function () use ($order, $transactionId): VoucherOrder {
            $locked = VoucherOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === VoucherOrder::STATUS_LUNAS) {
                return $locked;
            }

            $locked->load('items');

            // Voucher lama tanpa jenis dihitung sebagai Reguler agar pesanan
            // yang terbit sebelum fitur jenis tidak menerbitkan ganda.
            $issuedByType = Voucher::query()
                ->where('voucher_order_id', $locked->id)
                ->get(['price_category_slug'])
                ->groupBy(fn (Voucher $voucher): string => $voucher->price_category_slug ?? 'reguler')
                ->map(fn ($vouchers): int => $vouchers->count());

            foreach ($locked->items->sortBy('id') as $item) {
                $issued = $issuedByType[$item->price_category_slug] ?? 0;

                for ($i = $issued; $i < $item->quantity; $i++) {
                    Voucher::query()->create([
                        'code' => Voucher::generateCode(Voucher::codePrefixFor($item->price_category_slug)),
                        'mitra_id' => $locked->user_id,
                        'voucher_order_id' => $locked->id,
                        'price_category_slug' => $item->price_category_slug,
                        'amount' => $item->unit_price,
                        'status' => Voucher::STATUS_TERBIT,
                    ]);
                }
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
