<?php

namespace App\Services\Midtrans;

use App\Contracts\CreatesSnapPaymentToken;
use App\Exceptions\MidtransConfigurationException;
use App\Exceptions\PaymentAttemptBlockedException;
use App\Exceptions\SnapOrderAlreadyTakenException;
use App\Models\Registration;
use App\Support\CriticalSection;
use App\Support\OpsLog;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Satu pintu penerbitan sesi pembayaran Midtrans Snap.
 *
 * Aturan penting:
 * - Satu registrasi hanya boleh punya satu order yang bisa dibayar. Semua
 *   penerbitan token diserialkan lewat lock per registrasi, sehingga klik
 *   ganda / dua tab memakai token yang sama.
 * - Order hanya diganti setelah gateway memastikan order lama sudah tidak
 *   bisa dibayar (expire/cancel/tidak ada). Status yang tidak pasti tidak
 *   pernah memicu order baru.
 * - Order lama dicatat sebagai alias di `payment_transitions` supaya
 *   notifikasi yang datang terlambat tetap bisa diatribusikan.
 */
final class PaymentAttemptService
{
    private const LOCK_TTL_SECONDS = 180;

    public function __construct(
        private readonly CreatesSnapPaymentToken $snapTokenService,
        private readonly MidtransReconciliationClient $statusClient,
        private readonly PaymentExpiryGateway $expiryGateway,
        private readonly MidtransRegistrationSyncService $syncService,
    ) {}

    /**
     * @throws PaymentAttemptBlockedException
     */
    public function issueSnapToken(Registration $registration): Registration
    {
        try {
            return CriticalSection::run(
                'midtrans-snap:'.$registration->id,
                self::LOCK_TTL_SECONDS,
                max(1, (int) config('midtrans.snap_lock_wait_seconds', 20)),
                fn (): Registration => $this->issueLocked($registration),
            );
        } catch (LockTimeoutException $exception) {
            throw new PaymentAttemptBlockedException(
                'Pembayaran sedang disiapkan. Tunggu beberapa detik lalu coba lagi.',
                409,
                $exception,
            );
        }
    }

    private function issueLocked(Registration $registration): Registration
    {
        $registration->refresh();
        $this->assertPayable($registration);

        $deadline = $registration->paymentDeadline();
        if ($deadline !== null && $deadline->isPast()) {
            throw new PaymentAttemptBlockedException(
                'Batas waktu pembayaran sudah lewat. Silakan daftar ulang.',
                422,
            );
        }

        if ($registration->payment_status === 'pending' && $registration->hasReusableSnapToken()) {
            $this->rememberOrderPointer($registration);

            return $registration->refresh();
        }

        if ($registration->midtrans_order_id === null) {
            // Order pertama memakai payment_order_id/registration_code jika sudah
            // muat dalam batas 50 karakter Midtrans; bila terlalu panjang (mis.
            // registration_code BAGEUR yang rumit), ganti dengan format ringkas
            // (BAGEUR-R<id>-XXXXXXXX) agar tidak memicu HTTP 400
            // "transaction_details.order_id is too long".
            $orderId = $registration->paymentOrderId();
            if (mb_strlen($orderId) > 50) {
                $orderId = $this->newOrderId($registration);
            }

            return $this->createToken($registration, $orderId);
        }

        return $this->replaceOrder($registration, (string) $registration->midtrans_order_id);
    }

    private function assertPayable(Registration $registration): void
    {
        $status = (string) $registration->payment_status;

        if ($status === 'success') {
            throw new PaymentAttemptBlockedException('Pembayaran untuk pendaftaran ini sudah berhasil.');
        }

        if (in_array($status, ['pending', 'failed'], true)) {
            return;
        }

        $message = match ($status) {
            'canceled' => 'Pesanan pembayaran ini sudah dibatalkan sehingga tidak dapat dilanjutkan.',
            'payment_exception_needs_review' => 'Pembayaran pendaftaran ini sedang ditinjau panitia. Hubungi panitia bila perlu.',
            default => 'Pembayaran untuk pendaftaran ini tidak dapat diproses.',
        };

        throw new PaymentAttemptBlockedException($message);
    }

    /**
     * Terbitkan token untuk order yang sudah dipilih. Bila Midtrans menolak
     * karena order_id sudah dipakai (mis. penulisan token sebelumnya gagal),
     * status order diperiksa dulu sebelum order diganti.
     */
    private function createToken(Registration $registration, string $orderId): Registration
    {
        $registration->setAttribute('midtrans_order_id', $orderId);

        try {
            $token = $this->snapTokenService->createTokenForRegistration($registration);
        } catch (SnapOrderAlreadyTakenException $exception) {
            return $this->replaceOrder($registration, $orderId, $exception);
        } catch (MidtransConfigurationException $exception) {
            report($exception);

            throw new PaymentAttemptBlockedException($exception->getMessage(), 503, $exception);
        } catch (Throwable $exception) {
            report($exception);

            throw new PaymentAttemptBlockedException(
                'Gagal menghubungi penyedia pembayaran. Silakan coba lagi.',
                502,
                $exception,
            );
        }

        $this->storeToken($registration, $orderId, $token);

        return $registration->refresh();
    }

    /**
     * Periksa order yang sekarang, lalu ganti hanya bila sudah tidak mungkin
     * dibayar. Status yang tidak pasti selalu berhenti tanpa order baru.
     */
    private function replaceOrder(
        Registration $registration,
        string $currentOrderId,
        ?Throwable $cause = null,
    ): Registration {
        $status = $this->statusClient->checkStatus($currentOrderId);

        OpsLog::warning('midtrans.snap.order_replacement_checked', [
            'registration_id' => $registration->id,
            'order_id' => $currentOrderId,
            'status' => $status->status,
            'error' => $status->errorMessage,
            'cause' => $cause?->getMessage(),
        ]);

        if ($status->status === 'error') {
            throw new PaymentAttemptBlockedException(
                'Gagal memeriksa status pembayaran sebelumnya. Silakan coba lagi.',
                502,
                $cause,
            );
        }

        if ($status->fraudStatus === 'challenge' || $status->status === 'authorize') {
            throw new PaymentAttemptBlockedException(
                'Pembayaran sebelumnya sedang diproses. Tunggu beberapa saat lalu cek status pendaftaran.',
            );
        }

        if ($status->status === 'settlement'
            || ($status->status === 'capture' && $status->fraudStatus !== 'deny')) {
            $this->finalizePaid($registration);
        }

        if (in_array($status->status, ['refund', 'partial_refund'], true)) {
            throw new PaymentAttemptBlockedException(
                'Pembayaran sebelumnya telah di-refund. Hubungi admin untuk bantuan.',
            );
        }

        if ($status->status === 'pending') {
            $expiry = $this->expiryGateway->expire($currentOrderId);

            if (! in_array($expiry->status, ['expire', 'cancel'], true)) {
                OpsLog::warning('midtrans.snap.order_expire_failed', [
                    'registration_id' => $registration->id,
                    'order_id' => $currentOrderId,
                    'status' => $expiry->status,
                    'error' => $expiry->errorMessage,
                ]);

                throw new PaymentAttemptBlockedException(
                    'Pembayaran sebelumnya masih aktif. Tunggu hingga kedaluwarsa lalu coba lagi.',
                    409,
                );
            }
        }

        $newOrderId = $this->newOrderId($registration);
        $this->rotateOrder($registration, $currentOrderId, $newOrderId);

        return $this->createToken($registration->refresh(), $newOrderId);
    }

    private function finalizePaid(Registration $registration): never
    {
        try {
            $this->syncService->syncPaymentStatus($registration);
        } catch (Throwable $exception) {
            report($exception);
        }

        $registration->refresh();

        $message = $registration->payment_status === 'success'
            ? 'Pembayaran untuk pendaftaran ini sudah berhasil.'
            : 'Pembayaran sudah diterima. Status pendaftaran sedang diperbarui.';

        throw new PaymentAttemptBlockedException($message);
    }

    private function rotateOrder(Registration $registration, string $oldOrderId, string $newOrderId): void
    {
        DB::transaction(function () use ($registration, $oldOrderId, $newOrderId): void {
            $locked = Registration::query()->whereKey($registration->id)->lockForUpdate()->firstOrFail();

            DB::table('payment_transitions')->insertOrIgnore([
                'registration_id' => $locked->id,
                'from_status' => $locked->payment_status,
                'to_status' => $locked->payment_status,
                'source' => 'order_rotated',
                'gateway_order_id' => $oldOrderId,
                'gateway_transaction_status' => 'rotated',
                'fraud_status' => null,
                'gateway_event_key' => 'rotation:'.$oldOrderId,
                'applied' => false,
                'reason' => 'order_rotated',
                'created_at' => now(),
            ]);

            $locked->forceFill([
                'midtrans_order_id' => $newOrderId,
                'snap_token' => null,
                'snap_token_expires_at' => null,
            ])->save();
        });
    }

    private function storeToken(Registration $registration, string $orderId, string $token): void
    {
        $updated = Registration::query()
            ->whereKey($registration->id)
            ->where(function ($query) use ($orderId): void {
                $query->whereNull('midtrans_order_id')->orWhere('midtrans_order_id', $orderId);
            })
            ->update([
                'midtrans_order_id' => $orderId,
                'snap_token' => $token,
                'snap_token_expires_at' => $this->tokenExpiresAt($registration),
            ]);

        if ($updated === 0) {
            throw new PaymentAttemptBlockedException(
                'Pembayaran sedang diperbarui. Silakan coba lagi.',
                409,
            );
        }
    }

    private function rememberOrderPointer(Registration $registration): void
    {
        if ($registration->midtrans_order_id !== null) {
            return;
        }

        Registration::query()
            ->whereKey($registration->id)
            ->whereNull('midtrans_order_id')
            ->update(['midtrans_order_id' => $registration->paymentOrderId()]);
    }

    private function newOrderId(Registration $registration): string
    {
        $publicOrderId = $registration->paymentOrderId();
        $prefix = $publicOrderId !== '' ? (string) strtok($publicOrderId, '-') : self::programPrefix();

        if ($prefix === '') {
            $prefix = self::programPrefix();
        }

        do {
            $candidate = $prefix.'-R'.$registration->id.'-'.Str::upper(Str::random(8));
        } while (Registration::query()->where('midtrans_order_id', $candidate)->exists());

        return $candidate;
    }

    private static function programPrefix(): string
    {
        return strtoupper((string) config('services.hub.program'));
    }

    /**
     * Token boleh dipakai selama order masih bisa dibayar. Untuk pembayaran
     * komunitas yang punya tenggat sendiri, tenggat itu yang menang.
     */
    private function tokenExpiresAt(Registration $registration): CarbonInterface
    {
        // Tidak pernah lebih panjang dari masa tahan kursi unpaid, supaya order
        // tidak bisa dibayar setelah kursinya dilepas job kedaluwarsa.
        $configured = now()->addMinutes(max(5, min(
            (int) config('midtrans.snap_expiry_minutes', 60),
            (int) config('registration.unpaid_expiry_minutes', 60),
        )));

        // Tenggat tetap pendaftaran selalu menang, termasuk saat sudah lewat:
        // membuka ulang popup tidak boleh memperpanjang waktu bayar.
        $deadline = $registration->paymentDeadline();
        if ($deadline !== null && $deadline->lessThan($configured)) {
            return $deadline;
        }

        return $configured;
    }
}
