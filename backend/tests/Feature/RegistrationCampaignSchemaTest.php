<?php

use App\Models\AllocationGroup;
use App\Models\Batch;
use App\Models\Community;
use App\Models\CommunityAllocation;
use App\Models\CommunityAllocationSnapshot;
use App\Models\CommunityDelivery;
use App\Models\CommunityEnrollment;
use App\Models\CommunityPeriod;
use App\Models\District;
use App\Models\Registration;
use App\Models\RegistrationCampaignCloseOperation;
use App\Models\RegistrationCampaignNotification;
use App\Models\RegistrationCampaignState;
use App\Models\User;
use Illuminate\Database\QueryException;

it('initializes and manages the singleton global registration campaign state', function () {
    $state = RegistrationCampaignState::current();

    expect($state)->toBeInstanceOf(RegistrationCampaignState::class)
        ->and($state->key)->toBe(RegistrationCampaignState::GLOBAL_KEY)
        ->and($state->isOpen())->toBeTrue();

    $sameState = RegistrationCampaignState::current();
    expect($sameState->id)->toBe($state->id);
});

it('persists and deduplicates registration campaign notifications', function () {
    $actor = User::factory()->create();
    $operation = RegistrationCampaignCloseOperation::query()->create([
        'status' => 'completed',
        'triggered_by' => $actor->id,
        'started_at' => now(),
        'finished_at' => now(),
        'canceled_count' => 1,
    ]);

    $district = District::query()->create([
        'name' => 'Jatinangor',
        'code' => '3211010',
    ]);
    $batch = Batch::query()->create([
        'district_id' => $district->id,
        'name' => 'Gelombang Uji',
        'slug' => 'gelombang-uji',
        'batch_number' => 'GEL-01',
        'education_level' => 'SMP',
        'max_capacity' => 603,
    ]);
    $registration = Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => 'SMP',
        'institution_type' => 'UMUM',
        'edition' => 'reguler',
        'name' => 'Peserta Notifikasi',
        'phone_number' => '628123456789',
        'school_name' => 'SMPN 1 Jatinangor',
        'registration_code' => 'G449-TEST-001',
        'page_number' => 1,
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);

    $notification = RegistrationCampaignNotification::query()->create([
        'operation_id' => $operation->id,
        'registration_id' => $registration->id,
        'phone_number' => '628123456789',
        'message_payload' => ['text' => 'Pendaftaran ditutup'],
        'status' => 'queued',
    ]);

    expect($notification->operation->id)->toBe($operation->id)
        ->and($notification->registration->id)->toBe($registration->id)
        ->and($registration->paymentOrderId())->toBe('G449-TEST-001');

    expect(fn () => RegistrationCampaignNotification::query()->create([
        'operation_id' => $operation->id,
        'registration_id' => $registration->id,
        'phone_number' => '628123456789',
        'message_payload' => ['text' => 'Duplikat'],
        'status' => 'queued',
    ]))->toThrow(QueryException::class);
});

it('supports community allocation generations and registration relationships', function () {
    $district = District::query()->create([
        'name' => 'Cimanggung',
        'code' => '3211020',
    ]);
    $community = Community::query()->create([
        'name' => 'Komunitas Literasi Pemuda',
        'base_district_id' => $district->id,
        'is_active' => true,
    ]);
    $period = CommunityPeriod::query()->create([
        'name' => 'Periode Uji 1',
        'status' => 'open',
    ]);
    $group = AllocationGroup::query()->create([
        'type' => 'district',
        'canonical_key' => 'district:3211020',
        'display_name' => 'Grup Alokasi Cimanggung',
        'district_id' => $district->id,
    ]);
    $batch = Batch::query()->create([
        'district_id' => $district->id,
        'name' => 'Gelombang Komunitas',
        'slug' => 'gelombang-komunitas',
        'batch_number' => 'GEL-02',
        'education_level' => 'UMUM',
        'max_capacity' => 603,
        'allocation_group_id' => $group->id,
        'community_period_id' => $period->id,
    ]);
    $registration = Registration::query()->create([
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'institution_type' => 'KOMUNITAS',
        'edition' => 'reguler',
        'name' => 'Peserta Komunitas',
        'phone_number' => '628198765432',
        'school_name' => 'SMAN 1 Cimanggung',
        'payment_order_id' => 'G449-COM-TEST001',
        'payment_expires_at' => now()->addHours(24),
        'base_price' => 30000,
        'total_payment' => 30000,
        'payment_status' => 'pending',
    ]);
    $enrollment = CommunityEnrollment::query()->create([
        'registration_id' => $registration->id,
        'community_id' => $community->id,
        'period_id' => $period->id,
    ]);
    $snapshot = CommunityAllocationSnapshot::query()->create([
        'period_id' => $period->id,
        'edition' => 'reguler',
        'generation' => 1,
        'status' => 'active',
        'allocation_count' => 1,
    ]);
    $allocation = CommunityAllocation::query()->create([
        'period_id' => $period->id,
        'enrollment_id' => $enrollment->id,
        'registration_id' => $registration->id,
        'edition' => 'reguler',
        'generation' => 1,
        'snapshot_id' => $snapshot->id,
        'rank' => 1,
        'destination_type' => 'community',
        'community_id' => $community->id,
        'district_id' => $district->id,
        'allocation_group_id' => $group->id,
        'batch_id' => $batch->id,
        'page_number' => 1,
    ]);
    $delivery = CommunityDelivery::query()->create([
        'allocation_id' => $allocation->id,
        'channel' => 'whatsapp',
        'kind' => 'allocation_result',
        'dedupe_key' => 'community-result:'.$allocation->id,
        'status' => 'pending',
        'payload' => ['target' => 'admin'],
    ]);

    if (in_array(config('services.hub.program'), ['jejaka500', 'bageur'], true)) {
        expect($registration->paymentOrderId())->toBe('G449-COM-TEST001')
            ->and($registration->communityEnrollment->id)->toBe($enrollment->id)
            ->and($enrollment->community->normalized_name)->toBe('komunitas literasi pemuda')
            ->and($period->allocations->count())->toBe(1)
            ->and($delivery->channel)->toBe('whatsapp');

        return;
    }

    $snapshotGen2 = CommunityAllocationSnapshot::query()->create([
        'period_id' => $period->id,
        'edition' => 'reguler',
        'generation' => 2,
        'status' => 'active',
        'allocation_count' => 1,
    ]);
    $allocationGen2 = CommunityAllocation::query()->create([
        'period_id' => $period->id,
        'enrollment_id' => $enrollment->id,
        'registration_id' => $registration->id,
        'edition' => 'reguler',
        'generation' => 2,
        'snapshot_id' => $snapshotGen2->id,
        'rank' => 1,
        'destination_type' => 'community',
        'community_id' => $community->id,
        'district_id' => $district->id,
        'allocation_group_id' => $group->id,
        'batch_id' => $batch->id,
        'page_number' => 1,
    ]);

    expect($registration->paymentOrderId())->toBe('G449-COM-TEST001')
        ->and($registration->communityEnrollment->id)->toBe($enrollment->id)
        ->and($enrollment->community->normalized_name)->toBe('komunitas literasi pemuda')
        ->and($period->allocations->count())->toBe(2)
        ->and($period->batches->first()->id)->toBe($batch->id)
        ->and($snapshot->allocations->first()->id)->toBe($allocation->id)
        ->and($allocation->allocationGroup->id)->toBe($group->id)
        ->and($snapshot->generation)->toBe(1)
        ->and($allocationGen2->generation)->toBe(2)
        ->and($delivery->channel)->toBe('whatsapp');
});
