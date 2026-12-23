<?php

namespace App\Services\Payments;

use App\Models\PageReservation;
use App\Models\Registration;
use App\Services\Allocation\PageAllocationService;
use App\Services\Hub\HubOutboxService;
use App\Services\Midtrans\MidtransPaymentStatusMapper;
use App\Services\WhatsApp\PaymentSuccessWhatsAppNotifier;
use App\Support\AfterResponse;
use App\Support\OpsLog;
use Illuminate\Support\Facades\DB;

final class PaymentTransitionResult
{
    public function __construct(public bool $changed, public string $from, public string $to, public ?string $reason = null) {}
}
final class PaymentTransitionService
{
    public function apply(Registration $registration, ?string $mappedStatus, string $raw, ?string $fraud, string $source, ?string $order = null, ?string $key = null): PaymentTransitionResult
    {
        return DB::transaction(function () use ($registration, $mappedStatus, $raw, $fraud, $source, $order, $key) {
            $r = Registration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
            $from = $r->payment_status;
            if ($key && DB::table('payment_transitions')->where('gateway_event_key', $key)->exists()) {
                OpsLog::info('payment.transition_duplicate', [
                    'registration_id' => $r->id,
                    'order_id' => $order,
                    'source' => $source,
                ]);

                return new PaymentTransitionResult(false, $from, $from, 'duplicate');
            }
            $active = PageReservation::where('registration_id', $r->id)->whereIn('status', ['held', 'paid'])->first();
            $communityPeriodStatus = $r->communityEnrollment()->with('period')->first()?->period?->status;
            $to = $from;
            $reason = $r->payment_exception_reason;
            if ($mappedStatus !== null) {
                if ($from === 'canceled' && $mappedStatus === 'success') {
                    $to = 'payment_exception_needs_review';
                    $reason = 'campaign_close_late_settlement_needs_review';
                } elseif ($r->communityEnrollment()->exists() && in_array($communityPeriodStatus, ['closing', 'frozen', 'finalized'], true)
                    && $mappedStatus !== 'pending') {
                    $to = 'payment_exception_needs_review';
                    $reason = $mappedStatus === 'success' ? 'late_settlement_needs_period_review' : 'post_close_payment_change_needs_review';
                } elseif ($from === 'pending') {
                    $to = $mappedStatus;
                } elseif ($from === 'success') {
                    if (MidtransPaymentStatusMapper::isReversal($raw)) {
                        $to = 'payment_exception_needs_review';
                        $reason = 'gateway_reversal_needs_review';
                    }
                } elseif ($from === 'failed' && $mappedStatus === 'success') {
                    if ($r->communityEnrollment()->exists()) {
                        $to = 'payment_exception_needs_review';
                        $reason = 'late_settlement_needs_period_review';
                    } elseif ($active) {
                        $to = 'success';
                    } else {
                        $to = 'payment_exception_needs_review';
                        $reason = 'late_settlement_needs_allocation';
                    }
                } elseif ($from === 'payment_exception_needs_review' && $mappedStatus === 'success') {
                    if ($active) {
                        $to = 'success';
                    } else {
                        $reason = 'late_settlement_needs_allocation';
                    }
                }
            }$changed = $to !== $from;
            DB::table('payment_transitions')->insert(['registration_id' => $r->id, 'from_status' => $from, 'to_status' => $to, 'source' => $source, 'gateway_order_id' => $order, 'gateway_transaction_status' => $raw, 'fraud_status' => $fraud, 'gateway_event_key' => $key, 'applied' => $changed, 'reason' => $reason, 'created_at' => now()]);
            if (! $changed) {
                return new PaymentTransitionResult(false, $from, $to, $reason);
            }
            $updates = [
                'payment_status' => $to,
                'payment_exception_reason' => $to === 'payment_exception_needs_review' ? ($reason ?: 'gateway_reversal_needs_review') : null,
                'payment_status_updated_at' => now(),
            ];
            if ($to === 'success' && $r->communityEnrollment()->exists() && $r->first_payment_success_at === null) {
                $updates['first_payment_success_at'] = now();
            }
            $r->update($updates);
            if ($to === 'success' && $active && $active->status === 'held') {
                $active->update(['status' => 'paid']);
            }
            if ($to !== $from && $to === 'canceled') {
                $this->releaseSeats($r, $source);
            }
            if ($r->batch_id !== null && $r->registration_code !== null) {
                // Hub hanya mengenal pending/success/failed/needs_review; status
                // lokal `canceled` dikirim sebagai `failed` (sama seperti GEMMA).
                app(HubOutboxService::class)->recordRegistrationSynced(
                    $r->registration_code,
                    $to === 'canceled' ? 'failed' : $to,
                    $r->page_number,
                    (string) $r->batch?->batch_number,
                    $r,
                );
            }
            if ($to === 'success' && $r->whatsapp_payment_notified_at === null) {
                DB::afterCommit(fn () => AfterResponse::run(
                    fn () => app(PaymentSuccessWhatsAppNotifier::class)->send($r->fresh()),
                ));
            }

            return new PaymentTransitionResult(true, $from, $to, $reason);
        });
    }

    /**
     * Lepas kursi halaman saat pendaftaran dibatalkan permanen.
     *
     * Status `failed` sengaja tidak melepas kursi karena masih bisa dibayar
     * ulang atau menerima settlement terlambat.
     */
    private function releaseSeats(Registration $registration, string $source): void
    {
        $reservations = PageReservation::query()
            ->where('registration_id', $registration->id)
            ->whereIn('status', ['held', 'paid'])
            ->get();

        foreach ($reservations as $reservation) {
            app(PageAllocationService::class)->release($reservation, 'system', $source);
        }

        if ($reservations->isNotEmpty()) {
            $registration->batch?->syncFullness();
        }
    }
}
