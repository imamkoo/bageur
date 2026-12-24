<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\PaymentAttemptBlockedException;
use App\Exceptions\RegistrationCampaignClosedException;
use App\Http\Controllers\Controller;
use App\Models\Registration;
use App\Models\VoucherOrder;
use App\Services\Campaign\RegistrationCampaignService;
use App\Services\Midtrans\MidtransPaymentStatusMapper;
use App\Services\Midtrans\MidtransRegistrationSyncService;
use App\Services\Midtrans\NotificationSignatureVerifier;
use App\Services\Midtrans\PaymentAttemptService;
use App\Services\Midtrans\PaymentExpiryGateway;
use App\Services\Payments\PaymentTransitionService;
use App\Services\Voucher\VoucherOrderService;
use App\Services\WhatsApp\PaymentSuccessWhatsAppNotifier;
use App\Support\OpsLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class MidtransController extends Controller
{
    public function createSnapToken(
        Request $request,
        PaymentAttemptService $paymentAttemptService,
        RegistrationCampaignService $campaignService,
    ): JsonResponse {
        try {
            $campaignService->assertOpen();
        } catch (RegistrationCampaignClosedException) {
            return response()->json([
                'success' => false,
                'message' => 'Pendaftaran telah ditutup. Pembayaran tidak dapat diproses.',
            ], 422);
        }

        $registration = $this->findPaymentRegistration($request);
        if ($registration instanceof JsonResponse) {
            return $registration;
        }

        if ($registration->communityEnrollment()->exists()
            && $registration->communityEnrollment()
                ->whereHas('period', fn ($query) => $query->where('status', '!=', 'open'))
                ->exists()) {
            return response()->json(['success' => false, 'message' => 'Periode pendaftaran sedang ditutup.'], 422);
        }

        try {
            $registration = $paymentAttemptService->issueSnapToken($registration);
        } catch (PaymentAttemptBlockedException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->httpStatus());
        }

        return $this->snapTokenResponse($registration, (string) $registration->snap_token);
    }

    private function snapTokenResponse(Registration $registration, string $token): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Token Snap siap digunakan.',
            'data' => [
                'snap_token' => $token,
                'client_key' => config('midtrans.client_key'),
                'order_id' => $registration->midtransOrderId(),
                'is_production' => (bool) config('midtrans.is_production'),
            ],
        ]);
    }

    /**
     * Sinkronkan payment_status dari Midtrans Status API (setelah Snap sukses / bila webhook tertunda).
     */
    public function syncStatus(Request $request, MidtransRegistrationSyncService $syncService): JsonResponse
    {
        // Rekonsiliasi tetap boleh jalan setelah tenggat: pembayaran yang telat
        // masuk harus bisa disinkronkan, bukan ditolak sebagai kedaluwarsa.
        $registration = $this->findPaymentRegistration($request, rejectExpired: false);
        if ($registration instanceof JsonResponse) {
            return $registration;
        }

        try {
            $syncService->syncPaymentStatus($registration);
        } catch (Throwable $e) {
            report($e);

            $body = [
                'success' => false,
                'message' => 'Gagal menyinkronkan status pembayaran.',
            ];

            if (config('app.debug')) {
                $body['error'] = $e->getMessage();
            }

            return response()->json($body, 502);
        }

        $registration->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Status pembayaran diperbarui.',
            'data' => [
                'payment_status' => $registration->payment_status,
            ],
        ]);
    }

    private function findPaymentRegistration(Request $request, bool $rejectExpired = true): Registration|JsonResponse
    {
        $validated = $request->validate([
            'registration_code' => ['required_without:payment_reference', 'string', 'max:255'],
            'payment_reference' => ['required_without:registration_code', 'string', 'max:255'],
        ]);
        if (isset($validated['registration_code'], $validated['payment_reference'])
            && $validated['registration_code'] !== $validated['payment_reference']) {
            return response()->json(['message' => 'Gunakan registration_code atau payment_reference, bukan keduanya.'], 422);
        }
        $code = mb_strtoupper((string) preg_replace('/\s+/', '', $validated['payment_reference'] ?? $validated['registration_code']));

        $registration = Registration::query()->where(function ($query) use ($code): void {
            $query->where('registration_code', $code)->orWhere('payment_order_id', $code)->orWhere('midtrans_order_id', $code);
        })->first();
        if ($rejectExpired && $registration !== null
            && $registration->payment_status === 'pending'
            && ($registration->paymentDeadline()?->isPast() ?? false)) {
            return response()->json(['success' => false, 'message' => 'Pesanan pembayaran sudah kedaluwarsa.'], 422);
        }

        return $registration ?? response()->json(['success' => false, 'message' => 'Kode pendaftaran tidak ditemukan.'], 404);
    }

    public function notification(
        Request $request,
        NotificationSignatureVerifier $signatureVerifier,
        PaymentExpiryGateway $expiryGateway,
        VoucherOrderService $voucherOrderService,
    ): JsonResponse {
        /** @var array<string, mixed> $payload */
        $payload = $request->all();

        if (! $signatureVerifier->isAuthentic($payload)) {
            return response()->json([
                'success' => false,
                'message' => 'Notifikasi tidak valid.',
            ], 400);
        }

        $orderId = isset($payload['order_id']) ? (string) $payload['order_id'] : '';
        $orderIdNormalized = mb_strtoupper((string) preg_replace('/\s+/', '', $orderId));

        [$registration, $resolvedFromAlias] = $this->findRegistrationForNotification($orderIdNormalized);

        if ($registration === null) {
            $voucherOrder = VoucherOrder::query()->where('order_code', $orderIdNormalized)->first();

            if ($voucherOrder !== null) {
                return $this->handleVoucherOrderNotification($voucherOrder, $payload, $voucherOrderService);
            }

            // Order ini bukan milik program ini (mis. akun Midtrans dipakai bersama
            // beberapa program). Balas 200 agar Midtrans tidak mengulang notifikasi
            // dan tidak menandai pengiriman sebagai gagal.
            $this->logForeignOrder($orderIdNormalized);

            return response()->json([
                'success' => true,
                'status' => 'ignored',
            ]);
        }

        $grossAmount = $payload['gross_amount'] ?? null;
        if ($grossAmount !== null && (int) round((float) $grossAmount) !== (int) $registration->total_payment) {
            OpsLog::warning('midtrans.notification.amount_mismatch', [
                'registration_id' => $registration->id,
                'order_id' => $orderIdNormalized,
                'expected' => (int) $registration->total_payment,
                'received' => $grossAmount,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Jumlah pembayaran tidak cocok.',
            ], 400);
        }

        $transactionStatus = isset($payload['transaction_status']) ? (string) $payload['transaction_status'] : '';
        $fraudStatus = isset($payload['fraud_status']) ? (string) $payload['fraud_status'] : null;

        $newStatus = MidtransPaymentStatusMapper::toPaymentStatus($transactionStatus, $fraudStatus);

        /*
         * Tenggat komunitas hanya menutup transisi yang BUKAN uang masuk. Settlement
         * yang datang terlambat tetap harus dicatat (PaymentTransitionService akan
         * menandainya needs_review untuk periode yang sudah ditutup).
         */
        if ($newStatus !== 'success'
            && $registration->payment_status === 'pending'
            && ($registration->paymentDeadline()?->isPast() ?? false)) {
            return response()->json(['success' => false, 'message' => 'Pesanan pembayaran sudah kedaluwarsa.'], 422);
        }

        $isStaleOrder = $resolvedFromAlias
            || mb_strtoupper($registration->midtransOrderId()) !== $orderIdNormalized;

        // Notifikasi order lama hanya boleh menambah status sukses. Expire/cancel
        // dari order yang sudah diganti tidak boleh membatalkan order yang baru.
        if ($isStaleOrder && $newStatus !== 'success') {
            OpsLog::info('midtrans.notification.stale_order_ignored', [
                'registration_id' => $registration->id,
                'order_id' => $orderIdNormalized,
                'current_order_id' => $registration->midtransOrderId(),
                'transaction_status' => $transactionStatus,
            ]);

            return response()->json([
                'success' => true,
                'status' => 'ignored',
            ]);
        }

        $eventKey = hash('sha256', json_encode([
            $payload['transaction_id'] ?? null,
            $orderIdNormalized,
            $transactionStatus,
            $fraudStatus,
            $payload['status_code'] ?? null,
            $payload['gross_amount'] ?? null,
        ], JSON_UNESCAPED_SLASHES));

        $result = app(PaymentTransitionService::class)->apply(
            $registration,
            $newStatus,
            $transactionStatus,
            $fraudStatus,
            'midtrans_notification',
            $orderIdNormalized,
            $eventKey,
        );

        if ($isStaleOrder && $result->to === 'success') {
            $this->retireActiveOrder($registration, $orderIdNormalized, $expiryGateway);
        }

        return response()->json(['success' => true, 'message' => 'OK']);
    }

    /**
     * Notifikasi untuk pesanan voucher Mitra. Voucher hanya terbit setelah
     * settlement/capture yang sah dan nominalnya cocok; notifikasi ganda aman
     * karena penerbitan bersifat idempoten.
     *
     * @param  array<string, mixed>  $payload
     */
    private function handleVoucherOrderNotification(
        VoucherOrder $order,
        array $payload,
        VoucherOrderService $voucherOrderService,
    ): JsonResponse {
        $grossAmount = $payload['gross_amount'] ?? null;

        if ($grossAmount !== null && (int) round((float) $grossAmount) !== $order->total_amount) {
            OpsLog::warning('midtrans.voucher_order.amount_mismatch', [
                'voucher_order_id' => $order->id,
                'order_id' => $order->order_code,
                'expected' => $order->total_amount,
                'received' => $grossAmount,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Jumlah pembayaran tidak cocok.',
            ], 400);
        }

        $voucherOrderService->applyGatewayStatus(
            $order,
            isset($payload['transaction_status']) ? (string) $payload['transaction_status'] : '',
            isset($payload['fraud_status']) ? (string) $payload['fraud_status'] : null,
            isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null,
        );

        return response()->json(['success' => true, 'message' => 'OK']);
    }

    /**
     * Cari registrasi dari order_id notifikasi. Order yang sudah diganti tetap
     * bisa ditemukan lewat catatan alias `order_rotated`.
     *
     * @return array{0: ?Registration, 1: bool}
     */
    private function findRegistrationForNotification(string $orderId): array
    {
        $registration = Registration::query()
            ->where(function ($query) use ($orderId): void {
                $query->where('payment_order_id', $orderId)
                    ->orWhere('registration_code', $orderId)
                    ->orWhere('midtrans_order_id', $orderId);
            })
            ->first();

        if ($registration !== null) {
            return [$registration, false];
        }

        $registrationId = DB::table('payment_transitions')
            ->where('gateway_order_id', $orderId)
            ->latest('id')
            ->value('registration_id');

        if ($registrationId === null) {
            return [null, false];
        }

        $registration = Registration::query()->find($registrationId);

        return [$registration, $registration !== null];
    }

    /**
     * Settlement yang datang untuk order lama tetap dihitung sebagai uang masuk,
     * lalu order yang masih aktif dihentikan supaya tidak dibayar dua kali.
     */
    private function retireActiveOrder(
        Registration $registration,
        string $settledOrderId,
        PaymentExpiryGateway $expiryGateway,
    ): void {
        $currentOrderId = $registration->midtransOrderId();

        Registration::query()->whereKey($registration->id)->update([
            'snap_token' => null,
            'snap_token_expires_at' => null,
        ]);

        if ($currentOrderId === '' || mb_strtoupper($currentOrderId) === $settledOrderId) {
            return;
        }

        $expiry = $expiryGateway->expire($currentOrderId);

        OpsLog::warning('midtrans.notification.late_settlement_on_stale_order', [
            'registration_id' => $registration->id,
            'settled_order_id' => $settledOrderId,
            'current_order_id' => $currentOrderId,
            'current_order_expiry_status' => $expiry->status,
            'current_order_expiry_error' => $expiry->errorMessage,
        ]);
    }

    private function logForeignOrder(string $orderId): void
    {
        $prefix = explode('-', $orderId)[0] ?? '';

        if ($prefix === strtoupper((string) config('services.hub.program'))) {
            OpsLog::warning('midtrans.notification.unknown_order', ['order_id' => $orderId]);

            return;
        }

        OpsLog::info('midtrans.notification.ignored', ['order_id' => $orderId]);
    }

    private function notifyPaymentSuccess(Registration $registration): void
    {
        try {
            app(PaymentSuccessWhatsAppNotifier::class)->send($registration);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
