<?php

namespace App\Services\Midtrans;

use App\Contracts\CreatesSnapPaymentToken;
use App\Exceptions\SnapOrderAlreadyTakenException;
use App\Models\Registration;
use App\Models\VoucherOrder;
use App\Models\VoucherOrderItem;
use Illuminate\Support\Facades\Http;
use Midtrans\Config;
use Midtrans\Sanitizer;
use RuntimeException;
use Throwable;

final class SnapTokenService implements CreatesSnapPaymentToken
{
    public function createTokenForRegistration(Registration $registration): string
    {
        MidtransConfigurator::apply();
        MidtransConfigurator::assertConfigured();

        return $this->requestToken($this->buildSnapPayload($registration));
    }

    public function createTokenForVoucherOrder(VoucherOrder $order): string
    {
        MidtransConfigurator::apply();
        MidtransConfigurator::assertConfigured();

        return $this->requestToken($this->buildVoucherOrderPayload($order));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function requestToken(array $payload): string
    {
        $url = Config::getSnapBaseUrl().'/transactions';
        $serverKey = (string) config('midtrans.server_key');

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->asJson()
                ->timeout(45)
                ->withOptions(['verify' => MidtransConfigurator::guzzleVerify()])
                ->post($url, $payload);
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Tidak bisa menghubungi Midtrans Snap: '.$e->getMessage(),
                0,
                $e
            );
        }

        if (! $response->successful()) {
            $message = 'Midtrans Snap HTTP '.$response->status().': '.$response->body();

            if ($this->isOrderIdAlreadyTaken($response->status(), $response->body())) {
                throw new SnapOrderAlreadyTakenException($message);
            }

            throw new RuntimeException($message);
        }

        $token = $response->json('token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Midtrans Snap tidak mengembalikan token.');
        }

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapPayload(Registration $registration): array
    {
        $grossAmount = (int) $registration->total_payment;

        $params = [
            'transaction_details' => [
                'order_id' => $registration->midtransOrderId(),
                'gross_amount' => $grossAmount,
            ],
            'customer_details' => [
                'first_name' => $this->firstName($registration->name),
                'last_name' => $this->lastName($registration->name),
                'email' => $registration->email ?: 'guest-'.$registration->id.'@pending.'.strtolower(self::programName()).'.invalid',
                'phone' => $registration->phone_number,
            ],
            'item_details' => [
                [
                    'id' => 'registration-'.$registration->id,
                    'price' => $grossAmount,
                    'quantity' => 1,
                    'name' => self::programName(),
                ],
            ],
        ];

        $creditCardDefaults = [
            'credit_card' => [
                'secure' => Config::$is3ds,
            ],
        ];

        if (isset($params['item_details'])) {
            $sum = 0;
            foreach ($params['item_details'] as $item) {
                $sum += $item['quantity'] * $item['price'];
            }
            $params['transaction_details']['gross_amount'] = $sum;
        }

        if ($registration->payment_expires_at !== null && $registration->payment_order_id !== null) {
            /*
             * Pembayaran komunitas punya tenggat sendiri (24 jam dari pembuatan
             * order). Batas ini yang dipakai, bukan umur sesi umum.
             */
            $params['expiry'] = [
                'start_time' => $registration->created_at->format('Y-m-d H:i:s O'),
                'unit' => 'hours',
                'duration' => 24,
            ];
        } else {
            /*
             * Batas waktu bayar eksplisit dan tidak pernah lebih panjang dari
             * masa tahan kursi (`registration.unpaid_expiry_minutes`), sehingga
             * tidak ada order yang masih bisa dibayar setelah kursinya dilepas
             * job kedaluwarsa.
             *
             * Durasi dihitung dari sisa waktu ke tenggat pendaftaran: membuka
             * ulang popup setelah cancel tidak memulai 60 menit dari awal.
             */
            $windowMinutes = max(5, min(
                (int) config('midtrans.snap_expiry_minutes', 60),
                (int) config('registration.unpaid_expiry_minutes', 60),
            ));

            $deadline = $registration->paymentDeadline();
            $remainingMinutes = $deadline !== null
                ? max(1, (int) ceil(now()->diffInSeconds($deadline, false) / 60))
                : $windowMinutes;

            $params['expiry'] = [
                'unit' => 'minutes',
                'duration' => min($windowMinutes, $remainingMinutes),
            ];
        }

        if (Config::$isSanitized) {
            Sanitizer::jsonRequest($params);
        }

        $callbacks = $this->buildCallbacks();
        if ($callbacks !== []) {
            $params['callbacks'] = $callbacks;
        }

        /** @var array<string, mixed> */
        return array_replace_recursive($creditCardDefaults, $params);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildVoucherOrderPayload(VoucherOrder $order): array
    {
        $order->loadMissing(['user', 'items.priceCategory']);
        $customerName = $order->user?->name ?? 'Mitra';

        $items = $order->items->sortBy('id')->values();

        $itemDetails = $items->isEmpty()
            ? [[
                'id' => 'voucher-order-'.$order->id,
                'price' => $order->total_amount,
                'quantity' => 1,
                'name' => mb_substr(self::programName().' - '.$order->quantity.' voucher', 0, 50),
            ]]
            : $items->map(fn (VoucherOrderItem $item): array => [
                'id' => 'voucher-'.$item->id,
                'price' => $item->unit_price - $item->cashback_per_voucher,
                'quantity' => $item->quantity,
                'name' => mb_substr('Voucher '.($item->priceCategory?->name ?? ucfirst($item->price_category_slug)), 0, 50),
            ])->all();

        $params = [
            'transaction_details' => [
                'order_id' => $order->midtransOrderId(),
                'gross_amount' => $order->total_amount,
            ],
            'customer_details' => [
                'first_name' => $this->firstName($customerName),
                'last_name' => $this->lastName($customerName),
                'phone' => $order->user?->phone_number ?? '',
            ],
            'item_details' => $itemDetails,
        ];

        $expiryMinutes = $this->voucherOrderExpiryMinutes($order);
        if ($expiryMinutes > 0) {
            $params['expiry'] = [
                'unit' => 'minutes',
                'duration' => $expiryMinutes,
            ];
        }

        if (Config::$isSanitized) {
            Sanitizer::jsonRequest($params);
        }

        $callbacks = $this->buildCallbacks();
        $finish = $this->voucherFinishUrl($order);
        if ($finish !== null) {
            $callbacks['finish'] = $finish;
        }
        if ($callbacks !== []) {
            $params['callbacks'] = $callbacks;
        }

        return $params;
    }

    /**
     * Sisa waktu pesanan dihitung dari tenggatnya, bukan dari saat popup
     * dibuka ulang, supaya membuka Snap lagi tidak memperpanjang waktu bayar.
     */
    private function voucherOrderExpiryMinutes(VoucherOrder $order): int
    {
        $window = max(5, (int) config('midtrans.snap_expiry_minutes', 60));

        if ($order->expires_at === null) {
            return $window;
        }

        $remaining = (int) ceil(now()->diffInSeconds($order->expires_at, false) / 60);

        return max(1, min($window, $remaining));
    }

    /**
     * Halaman hasil pesanan Mitra memakai origin yang sama dengan halaman
     * pendaftaran, hanya path-nya yang berbeda.
     */
    private function voucherFinishUrl(VoucherOrder $order): ?string
    {
        $base = trim((string) config('midtrans.finish_redirect_url'));
        if ($base === '') {
            return null;
        }

        $parts = parse_url($base);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');

        if (isset($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return rtrim($origin, '/').'/mitra/pesanan/'.rawurlencode($order->order_code);
    }

    /**
     * `callbacks` menentukan ke mana Midtrans mengirim notifikasi untuk transaksi
     * Snap yang dibuat lewat API. Tanpa `callbacks.notification_url`, Midtrans
     * memakai endpoint default miliknya sehingga backend tidak pernah menerima
     * webhook (terukur 2026-11-21: notifikasi dikirim ke
     * `app.sandbox.midtrans.com/snap/v1/notification`).
     *
     * @return array<string, string>
     */
    private function buildCallbacks(): array
    {
        $callbacks = [];

        $finish = trim((string) config('midtrans.finish_redirect_url'));
        if ($finish !== '') {
            $callbacks['finish'] = $finish;
        }

        $notification = trim((string) config('midtrans.notification_url'));
        if ($notification !== '') {
            $callbacks['notification'] = $notification;
        }

        return $callbacks;
    }

    private function isOrderIdAlreadyTaken(int $status, string $body): bool
    {
        if (! in_array($status, [400, 406], true)) {
            return false;
        }

        $normalized = strtolower($body);

        if ($status === 406 && str_contains($normalized, 'transaction has been processed')) {
            return true;
        }

        return str_contains($normalized, 'order_id')
            && (str_contains($normalized, 'already been') || str_contains($normalized, 'utilized'));
    }

    private static function programName(): string
    {
        return strtoupper((string) config('services.hub.program'));
    }

    private function firstName(string $fullName): string
    {
        $fullName = trim($fullName);
        if ($fullName === '') {
            return 'Pendaftar';
        }

        $parts = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY);

        return $parts[0] ?? 'Pendaftar';
    }

    private function lastName(string $fullName): string
    {
        $fullName = trim($fullName);
        $parts = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || count($parts) < 2) {
            return $parts[0] ?? self::programName();
        }

        return implode(' ', array_slice($parts, 1));
    }
}
