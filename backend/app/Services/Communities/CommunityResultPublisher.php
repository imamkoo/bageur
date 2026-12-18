<?php

namespace App\Services\Communities;

use App\Jobs\DeliverCommunityResult;
use App\Models\CommunityAllocation;
use App\Models\CommunityDelivery;
use App\Models\CommunityPeriod;
use App\Services\Hub\HubOutboxService;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

final class CommunityResultPublisher
{
    public function __construct(
        private readonly HubOutboxService $hubOutbox,
    ) {}

    public function enqueue(CommunityPeriod $period): void
    {
        $freshPeriod = CommunityPeriod::query()->findOrFail($period->id);

        if ($freshPeriod->status !== 'finalized') {
            throw new LogicException('Publication is only allowed for finalized periods.');
        }

        if ($freshPeriod->finalized_at === null) {
            throw new LogicException('A finalized period must have a finalized_at timestamp.');
        }

        $allocations = CommunityAllocation::query()
            ->where('period_id', $freshPeriod->id)
            ->with(['registration.district', 'batch', 'community'])
            ->get();

        foreach ($allocations as $allocation) {
            if ($allocation->allocated_at === null
                || $allocation->batch === null
                || $allocation->registration?->payment_status !== 'success') {
                continue;
            }

            DB::transaction(function () use ($allocation): void {
                $hubDedupeKey = 'hub:period:'.$allocation->period_id.':allocation:'.$allocation->id;

                $hubDelivery = CommunityDelivery::query()->firstOrCreate(
                    [
                        'allocation_id' => $allocation->id,
                        'channel' => 'hub',
                        'kind' => 'result',
                    ],
                    [
                        'dedupe_key' => $hubDedupeKey,
                        'payload' => [
                            'registration_code' => $allocation->registration_code,
                            'page_number' => $allocation->page_number,
                            'batch_code' => (string) $allocation->batch->batch_number,
                        ],
                        'status' => 'pending',
                        'attempts' => 0,
                    ],
                );

                $event = $this->hubOutbox->recordRegistrationSynced(
                    registrationCode: (string) $allocation->registration_code,
                    paymentStatus: 'success',
                    pageNumber: $allocation->page_number,
                    batchCode: (string) $allocation->batch->batch_number,
                    registration: $allocation->registration,
                    dedupeKey: $hubDedupeKey,
                );

                if ($hubDelivery->status === 'pending' && $event->status !== 'pending') {
                    $hubDelivery->update([
                        'status' => $event->status,
                        'attempts' => $event->attempts,
                        'last_error' => $event->last_error,
                    ]);
                }

                $waDedupeKey = 'wa:period:'.$allocation->period_id.':allocation:'.$allocation->id;
                $districtName = $allocation->registration?->district?->name ?? '-';
                $waDelivery = CommunityDelivery::query()->firstOrCreate(
                    [
                        'allocation_id' => $allocation->id,
                        'channel' => 'whatsapp',
                        'kind' => 'result',
                    ],
                    [
                        'dedupe_key' => $waDedupeKey,
                        'payload' => [
                            'destination_type' => $allocation->destination_type,
                            'reason' => $allocation->destination_type === 'COMMUNITY' ? 'community_full_quota' : 'community_remainder',
                            'mushaf_name' => $allocation->batch->name,
                            'district_name' => $districtName,
                            'registration_code' => $allocation->registration_code,
                            'page_number' => $allocation->page_number,
                            'community_name' => $allocation->community?->name,
                        ],
                        'status' => 'pending',
                        'attempts' => 0,
                    ],
                );

                DB::afterCommit(function () use ($waDelivery): void {
                    if ($waDelivery->status !== 'pending') {
                        return;
                    }

                    try {
                        DeliverCommunityResult::dispatch($waDelivery->id);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });
            });
        }
    }
}
