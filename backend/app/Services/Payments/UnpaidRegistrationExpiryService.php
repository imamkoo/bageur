<?php

namespace App\Services\Payments;

use App\Models\PageReservation;
use App\Models\Registration;
use App\Services\Allocation\PageAllocationService;
use App\Services\Midtrans\MidtransReconciliationClient;
use App\Services\Midtrans\MidtransReconciliationResult;
use App\Services\Midtrans\MidtransRegistrationSyncService;
use App\Services\Midtrans\PaymentExpiryGateway;
use App\Support\OpsLog;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Melepas kursi pendaftaran yang tidak pernah dibayar.
 *
 * Urutannya sengaja konservatif: status order diperiksa ke Midtrans lebih dulu,
 * order yang masih `pending` di-expire, dan kursi baru dilepas setelah gateway
 * memastikan order tidak mungkin dibayar lagi (expire/cancel/tidak ditemukan).
 * Dengan begitu tidak ada kasus "kursi sudah diberikan ke orang lain, tetapi
 * order lama masih bisa dibayar".
 */
final class UnpaidRegistrationExpiryService
{
    public const RESULT_CANCELED = 'canceled';

    public const RESULT_PAID = 'paid';

    public const RESULT_SKIPPED = 'skipped';

    public const RESULT_UNCERTAIN = 'uncertain';

    public const RESULT_ERROR = 'error';

    private const GATEWAY_FINAL_STATUSES = ['expire', 'cancel', 'not_found'];

    public function __construct(
        private readonly MidtransReconciliationClient $statusClient,
        private readonly PaymentExpiryGateway $expiryGateway,
        private readonly PaymentTransitionService $transitions,
    ) {}

    public function windowMinutes(): int
    {
        return max(5, (int) config('registration.unpaid_expiry_minutes', 60));
    }

    public function expire(Registration $registration): string
    {
        $registration->refresh();

        if ($registration->payment_status !== 'pending') {
            return self::RESULT_SKIPPED;
        }

        $orderId = (string) $registration->midtrans_order_id;

        if ($orderId !== '') {
            $status = $this->statusClient->checkStatus($orderId);

            OpsLog::info('ops.unpaid_expiry.checked', [
                'registration_id' => $registration->id,
                'order_id' => $orderId,
                'gateway_status' => $status->status,
            ]);

            if ($status->status === 'error') {
                return self::RESULT_UNCERTAIN;
            }

            if ($this->isPaidStatus($status)) {
                return $this->syncPaid($registration);
            }

            if (in_array($status->status, ['pending', 'authorize'], true)) {
                $status = $this->expiryGateway->expire($orderId);

                if (! in_array($status->status, self::GATEWAY_FINAL_STATUSES, true)) {
                    OpsLog::info('ops.unpaid_expiry.expire_unconfirmed', [
                        'registration_id' => $registration->id,
                        'order_id' => $orderId,
                        'gateway_status' => $status->status,
                        'gateway_error' => $status->errorMessage,
                    ]);

                    return self::RESULT_UNCERTAIN;
                }
            }

            if (! in_array($status->status, self::GATEWAY_FINAL_STATUSES, true)) {
                return self::RESULT_UNCERTAIN;
            }

            $rawStatus = 'unpaid_'.$status->status;
        } else {
            // Belum pernah menerima sesi Snap: tidak ada order yang bisa dibayar.
            $rawStatus = 'unpaid_never_opened';
        }

        $result = $this->transitions->apply(
            registration: $registration,
            mappedStatus: 'canceled',
            raw: $rawStatus,
            fraud: null,
            source: 'unpaid_expiry',
            order: $orderId !== '' ? $orderId : $registration->paymentOrderId(),
        );

        if ($result->to !== 'canceled') {
            OpsLog::info('ops.unpaid_expiry.transition_rejected', [
                'registration_id' => $registration->id,
                'to_status' => $result->to,
                'reason' => $result->reason,
            ]);

            return self::RESULT_SKIPPED;
        }

        $this->releaseSeat($registration);

        OpsLog::info('ops.unpaid_expiry.canceled', [
            'registration_id' => $registration->id,
            'registration_code' => $registration->registration_code,
            'order_id' => $orderId,
            'page_number' => $registration->page_number,
            'batch_id' => $registration->batch_id,
        ]);

        return self::RESULT_CANCELED;
    }

    private function isPaidStatus(MidtransReconciliationResult $status): bool
    {
        return $status->status === 'settlement'
            || ($status->status === 'capture' && $status->fraudStatus !== 'deny');
    }

    private function syncPaid(Registration $registration): string
    {
        try {
            app(MidtransRegistrationSyncService::class)->syncPaymentStatus($registration);
        } catch (Throwable $exception) {
            report($exception);

            return self::RESULT_UNCERTAIN;
        }

        return $registration->fresh()->payment_status === 'success'
            ? self::RESULT_PAID
            : self::RESULT_UNCERTAIN;
    }

    private function releaseSeat(Registration $registration): void
    {
        DB::transaction(function () use ($registration): void {
            $locked = Registration::query()->whereKey($registration->id)->lockForUpdate()->firstOrFail();

            $reservations = PageReservation::query()
                ->where('registration_id', $locked->id)
                ->where('status', 'held')
                ->get();

            foreach ($reservations as $reservation) {
                app(PageAllocationService::class)->release($reservation, 'system', 'unpaid_expired');
            }

            if ($reservations->isNotEmpty()) {
                $locked->batch?->syncFullness();
            }
        });
    }
}
