<?php

namespace App\Services\Communities;

use App\Models\CommunityAllocation;
use App\Models\CommunityAllocationSnapshot;
use App\Models\CommunityEnrollment;
use App\Models\CommunityPeriod;
use App\Models\Registration;
use App\Services\Allocation\AllocationGroupResolver;
use App\Services\Allocation\PageAllocationService;
use App\Services\Midtrans\MidtransPaymentStatusMapper;
use App\Services\Midtrans\MidtransReconciliationClient;
use App\Services\Payments\PaymentTransitionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

final class CommunityPeriodFinalizer
{
    public const COMMUNITY_GROUP_SIZE = 603;

    public function beginClose(CommunityPeriod $period, int $adminId): void
    {
        DB::transaction(function () use ($period, $adminId): void {
            $lockedPeriod = CommunityPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($lockedPeriod->status === 'closing') {
                return;
            }
            if ($lockedPeriod->status !== 'open') {
                throw new LogicException('Only an open community period can begin closing.');
            }

            $lockedPeriod->forceFill([
                'status' => 'closing',
                'closed_at' => now(),
                'closed_by' => $adminId,
            ])->save();
        });
    }

    public function reopen(CommunityPeriod $period): void
    {
        DB::transaction(function () use ($period): void {
            $lockedPeriod = CommunityPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($lockedPeriod->status === 'open') {
                return;
            }
            if (! in_array($lockedPeriod->status, ['closing', 'frozen', 'finalized'], true)) {
                throw new LogicException('Only a closed community period can be reopened.');
            }

            $lockedPeriod->reopenForRegistration();
            $period->setRawAttributes($lockedPeriod->getAttributes(), true);
        });
    }

    public function finalize(CommunityPeriod $period, int $adminId): void
    {
        $period = CommunityPeriod::query()->findOrFail($period->id);
        if ($period->status === 'open') {
            $this->beginClose($period, $adminId);
            $period->refresh();
        }

        if ($period->status !== 'finalized' && ! $this->reconcile($period)) {
            throw new LogicException('Community period has unresolved gateway payment statuses.');
        }

        DB::transaction(function () use ($period, $adminId): void {
            $lockedPeriod = CommunityPeriod::query()->lockForUpdate()->findOrFail($period->id);

            if ($lockedPeriod->status === 'finalized') {
                $this->allocate($lockedPeriod);
                app(CommunityResultPublisher::class)->enqueue($lockedPeriod);

                return;
            }
            if ($lockedPeriod->status === 'open') {
                $lockedPeriod->forceFill([
                    'status' => 'closing',
                    'closed_at' => now(),
                    'closed_by' => $adminId,
                ])->save();
            }
            if (! in_array($lockedPeriod->status, ['closing', 'frozen'], true)) {
                throw new LogicException('Only an open or closing community period can be finalized.');
            }

            if ($lockedPeriod->status === 'closing') {
                $this->freezeAndSnapshot($lockedPeriod, $adminId);
            }

            $this->allocate($lockedPeriod);

            $pendingCount = CommunityAllocation::query()
                ->where('period_id', $lockedPeriod->id)
                ->whereNull('allocated_at')
                ->count();
            if ($pendingCount > 0) {
                throw new LogicException('Not all community allocations have been assigned.');
            }

            $lockedPeriod->refresh();
            $lockedPeriod->forceFill(['status' => 'finalized', 'finalized_at' => now()])->save();
            CommunityAllocationSnapshot::query()
                ->where('period_id', $lockedPeriod->id)
                ->where('generation', $lockedPeriod->snapshots()->max('generation'))
                ->where('status', 'active')
                ->update(['finalized_at' => $lockedPeriod->finalized_at, 'finalized_by' => $adminId]);

            app(CommunityResultPublisher::class)->enqueue($lockedPeriod);
        });
    }

    private function reconcile(CommunityPeriod $period): bool
    {
        $period->loadMissing('enrollments.registration');
        $resolved = true;

        foreach ($period->enrollments as $enrollment) {
            $registration = $enrollment->registration;
            if ($registration === null || $registration->payment_status !== 'pending') {
                continue;
            }

            $orderId = $registration->midtransOrderId();
            $result = app(MidtransReconciliationClient::class)->checkStatus($orderId);

            if ($result->orderId !== $orderId
                || ($result->grossAmount !== null && (int) round($result->grossAmount) !== (int) $registration->total_payment)) {
                $enrollment->update(['reconciled_at' => now(), 'reconciliation_status' => 'uncertain']);
                $resolved = false;

                continue;
            }

            $mappedStatus = MidtransPaymentStatusMapper::toPaymentStatus($result->status, $result->fraudStatus);
            if ($mappedStatus !== null) {
                app(PaymentTransitionService::class)->apply(
                    $registration,
                    $mappedStatus,
                    $result->status,
                    $result->fraudStatus,
                    'community_period_close',
                    $orderId,
                );
            }

            $isTerminal = in_array($result->status, ['settlement', 'expire', 'cancel', 'deny', 'failure'], true);
            $enrollment->update([
                'reconciled_at' => now(),
                'reconciliation_status' => $isTerminal ? $result->status : 'uncertain',
            ]);
            $resolved = $resolved && $isTerminal;
        }

        return $resolved && ! $period->unresolvedEnrollments()->exists();
    }

    private function freezeAndSnapshot(CommunityPeriod $period, int $adminId): void
    {
        $successful = CommunityEnrollment::query()
            ->where('period_id', $period->id)
            ->whereHas('registration', fn ($query) => $query->where('payment_status', 'success'))
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('community_allocations')
                    ->whereColumn('community_allocations.registration_id', 'community_enrollments.registration_id')
                    ->whereColumn('community_allocations.period_id', 'community_enrollments.period_id');
            })
            ->with(['registration', 'community'])
            ->get()
            ->sortBy(fn (CommunityEnrollment $enrollment): string => $this->sortKey($enrollment))
            ->values();

        $generation = ((int) CommunityAllocationSnapshot::query()
            ->where('period_id', $period->id)
            ->max('generation')) + 1;

        $nextRankByEdition = [];
        $groupSize = max(1, (int) config('communities.allocation_group_size', self::COMMUNITY_GROUP_SIZE));

        foreach ($successful->groupBy(fn (CommunityEnrollment $enrollment): string => (string) $enrollment->registration->edition) as $edition => $editionEnrollments) {
            if (! in_array($edition, ['reguler', 'vip'], true)) {
                throw new LogicException("Unsupported community edition {$edition}.");
            }

            $snapshot = CommunityAllocationSnapshot::query()->create([
                'period_id' => $period->id,
                'edition' => $edition,
                'generation' => $generation,
                'status' => 'active',
                'allocation_count' => $editionEnrollments->count(),
                'finalized_by' => $adminId,
            ]);

            CommunityAllocationSnapshot::query()
                ->where('period_id', $period->id)
                ->where('edition', $edition)
                ->where('status', 'active')
                ->whereKeyNot($snapshot->id)
                ->update(['status' => 'superseded', 'superseded_at' => now()]);

            foreach ($editionEnrollments->groupBy('community_id') as $communityEnrollments) {
                $communityId = $communityEnrollments->first()->community_id;
                $alreadyAllocated = CommunityAllocation::query()
                    ->where('period_id', $period->id)
                    ->where('community_id', $communityId)
                    ->where('edition', $edition)
                    ->count();
                $communityQuota = intdiv($alreadyAllocated + $communityEnrollments->count(), $groupSize) * $groupSize - $alreadyAllocated;

                foreach ($communityEnrollments->values() as $index => $enrollment) {
                    $rank = ($nextRankByEdition[$edition] ?? 0) + 1;
                    $nextRankByEdition[$edition] = $rank;

                    CommunityAllocation::query()->create([
                        'period_id' => $period->id,
                        'enrollment_id' => $enrollment->id,
                        'registration_id' => $enrollment->registration_id,
                        'edition' => $edition,
                        'generation' => $generation,
                        'snapshot_id' => $snapshot->id,
                        'rank' => $rank,
                        'destination_type' => $index < $communityQuota ? 'COMMUNITY' : 'GENERAL',
                        'community_id' => $communityId,
                        'district_id' => $enrollment->registration->district_id,
                    ]);
                }
            }
        }

        $period->forceFill(['status' => 'frozen', 'frozen_at' => now()])->save();
    }

    private function allocate(CommunityPeriod $period): void
    {
        $allocations = CommunityAllocation::query()
            ->where('period_id', $period->id)
            ->whereNull('allocated_at')
            ->orderBy('edition')
            ->orderBy('rank')
            ->get();

        foreach ($allocations as $allocation) {
            DB::transaction(function () use ($allocation): void {
                $lockedAllocation = CommunityAllocation::query()->lockForUpdate()->findOrFail($allocation->id);
                if ($lockedAllocation->allocated_at !== null) {
                    return;
                }

                $registration = Registration::query()->lockForUpdate()->findOrFail($lockedAllocation->registration_id);
                $group = app(AllocationGroupResolver::class)->resolve([
                    'edition' => $lockedAllocation->edition,
                    'education_level' => 'UMUM',
                    'institution_type' => $lockedAllocation->destination_type === 'COMMUNITY' ? 'KOMUNITAS' : 'UMUM',
                    'district_id' => $lockedAllocation->district_id,
                    'community_id' => $lockedAllocation->destination_type === 'COMMUNITY' ? $lockedAllocation->community_id : null,
                ]);
                $batch = app(AllocationGroupResolver::class)->resolveBatch(
                    $group,
                    $lockedAllocation->destination_type === 'COMMUNITY' ? $lockedAllocation->period_id : null,
                );

                $reservation = app(PageAllocationService::class)->claim($batch);
                app(PageAllocationService::class)->assignTo($reservation, $registration);

                $code = strtoupper((string) config('services.hub.program')).'-COM-FINAL-'.$lockedAllocation->period_id.'-'.$lockedAllocation->generation.'-'.$registration->id;
                $registration->forceFill([
                    'batch_id' => $batch->id,
                    'allocation_group_id' => $group->id,
                    'registration_code' => $code,
                    'page_number' => $reservation->page_number,
                ])->save();
                $lockedAllocation->forceFill([
                    'allocation_group_id' => $group->id,
                    'batch_id' => $batch->id,
                    'page_number' => $reservation->page_number,
                    'registration_code' => $code,
                    'allocated_at' => now(),
                ])->save();
            });
        }
    }

    private function sortKey(CommunityEnrollment $enrollment): string
    {
        $paidAt = $enrollment->registration->first_payment_success_at;

        return sprintf(
            '%s:%020d',
            $paidAt instanceof Carbon ? $paidAt->format('YmdHis.u') : '99999999999999999999999999',
            $enrollment->registration_id,
        );
    }
}
