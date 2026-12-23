<?php

use App\Exceptions\BatchCapacityExceededException;
use App\Models\Batch;
use App\Models\District;
use App\Models\PageReservation;
use App\Models\Registration;
use App\Services\Allocation\PageAllocationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function makeAllocationBatch(int $capacity = 5): Batch
{
    $district = District::create([
        'code' => '3171010',
        'name' => 'Tebet',
    ]);

    return Batch::create([
        'district_id' => $district->id,
        'name' => 'Batch Test Tebet',
        'slug' => 'batch-test-tebet-'.uniqid(),
        'batch_number' => '1',
        'edition' => 'reguler',
        'institution_type' => 'SEKOLAH',
        'education_level' => 'SMP',
        'school_name_normalized' => 'SMPN 1 TEBET',
        'max_capacity' => $capacity,
        'is_full' => false,
    ]);
}

it('allocates the lowest available page number', function () {
    $batch = makeAllocationBatch();
    $allocator = app(PageAllocationService::class);

    $reservation = DB::transaction(fn () => $allocator->claim($batch));

    expect($reservation->page_number)->toBe(1)
        ->and($reservation->status)->toBe('held')
        ->and($reservation->active_slot)->toBe("{$batch->id}:1");
});

it('reuses a released gap page before allocating higher pages', function () {
    $batch = makeAllocationBatch();
    $allocator = app(PageAllocationService::class);

    $first = DB::transaction(fn () => $allocator->claim($batch));
    $second = DB::transaction(fn () => $allocator->claim($batch));
    $third = DB::transaction(fn () => $allocator->claim($batch));

    expect($first->page_number)->toBe(1)
        ->and($second->page_number)->toBe(2)
        ->and($third->page_number)->toBe(3);

    // Release the middle page
    $second->update([
        'status' => 'released',
        'active_slot' => null,
        'released_at' => now(),
        'release_reason' => 'test_release',
    ]);

    $reclaimed = DB::transaction(fn () => $allocator->claim($batch));

    expect($reclaimed->page_number)->toBe(2)
        ->and($reclaimed->active_slot)->toBe("{$batch->id}:2");
});

it('skips held and paid reservations when choosing the next page', function () {
    $batch = makeAllocationBatch();

    PageReservation::create([
        'batch_id' => $batch->id,
        'page_number' => 1,
        'status' => 'held',
        'active_slot' => "{$batch->id}:1",
        'held_at' => now(),
    ]);
    PageReservation::create([
        'batch_id' => $batch->id,
        'page_number' => 2,
        'status' => 'paid',
        'active_slot' => "{$batch->id}:2",
        'held_at' => now(),
    ]);

    $reservation = DB::transaction(fn () => app(PageAllocationService::class)->claim($batch));

    expect($reservation->page_number)->toBe(3);
});

it('treats legacy registrations without reservations as occupied pages', function () {
    $batch = makeAllocationBatch();
    $allocator = app(PageAllocationService::class);

    Registration::create([
        'batch_id' => $batch->id,
        'district_id' => $batch->district_id,
        'name' => 'Legacy Participant',
        'phone_number' => '628111111111',
        'school_name' => 'SMPN 1 Tebet',
        'registration_code' => 'J500-LEGACY-001',
        'page_number' => 1,
        'edition' => 'reguler',
        'base_price' => 10000,
        'total_payment' => 10000,
        'payment_status' => 'pending',
    ]);

    $reservation = DB::transaction(fn () => $allocator->claim($batch));

    expect($reservation->page_number)->toBe(2);
});

it('does not let a canceled or failed registration hold a page slot', function () {
    $batch = makeAllocationBatch(2);
    $allocator = app(PageAllocationService::class);
    $district = District::findOrFail($batch->district_id);

    $held = [];
    foreach (['canceled', 'failed'] as $index => $paymentStatus) {
        $reservation = DB::transaction(fn () => $allocator->claim($batch));
        $registration = Registration::create([
            'batch_id' => $batch->id,
            'district_id' => $district->id,
            'name' => 'Non Aktif '.$paymentStatus,
            'phone_number' => '62811111111'.$index,
            'school_name' => 'SMPN 1 Tebet',
            'registration_code' => 'J500-NONAKTIF-'.$index,
            'page_number' => $reservation->page_number,
            'edition' => 'reguler',
            'base_price' => 10000,
            'total_payment' => 10000,
            'payment_status' => $paymentStatus,
        ]);
        $reservation->update(['registration_id' => $registration->id]);
        $held[] = $reservation;
    }

    // Kedua halaman non aktif: reservasi masih 'held' tetapi pendaftarannya
    // canceled/failed, jadi halaman pertama harus bisa diklaim ulang.
    $reclaimed = DB::transaction(fn () => $allocator->claim($batch));

    expect($reclaimed->page_number)->toBe(1)
        ->and($batch->fresh()->activeRegistrationsCount())->toBe(1);
});

it('does not count a released reservation as active batch occupancy', function () {
    $batch = makeAllocationBatch(1);
    $reservation = PageReservation::create([
        'batch_id' => $batch->id,
        'page_number' => 1,
        'status' => 'held',
        'active_slot' => "{$batch->id}:1",
        'held_at' => now(),
    ]);
    $district = District::findOrFail($batch->district_id);
    $registration = Registration::create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'name' => 'Released Participant',
        'phone_number' => '628111111111',
        'school_name' => 'SMPN 1 Tebet',
        'registration_code' => 'J500-RELEASED-001',
        'page_number' => 1,
        'edition' => 'reguler',
        'base_price' => 10000,
        'total_payment' => 10000,
        'payment_status' => 'failed',
    ]);
    $reservation->update([
        'registration_id' => $registration->id,
        'status' => 'released',
        'active_slot' => null,
        'released_at' => now(),
        'release_reason' => 'test_release',
    ]);

    expect($batch->fresh()->activeRegistrationsCount())->toBe(0)
        ->and($batch->fresh()->isFullByOccupancy())->toBeFalse();
});

it('throws BatchCapacityExceededException and creates no reservation when batch is full', function () {
    $batch = makeAllocationBatch(2);
    $allocator = app(PageAllocationService::class);

    DB::transaction(fn () => $allocator->claim($batch));
    DB::transaction(fn () => $allocator->claim($batch));

    expect(fn () => DB::transaction(fn () => $allocator->claim($batch)))
        ->toThrow(BatchCapacityExceededException::class);

    expect(PageReservation::where('batch_id', $batch->id)->count())->toBe(2);
});

it('rejects duplicate active_slot at database constraint level', function () {
    $batch = makeAllocationBatch();

    PageReservation::create([
        'batch_id' => $batch->id,
        'page_number' => 1,
        'status' => 'held',
        'active_slot' => "{$batch->id}:1",
        'held_at' => now(),
    ]);

    expect(fn () => PageReservation::create([
        'batch_id' => $batch->id,
        'page_number' => 1,
        'status' => 'held',
        'active_slot' => "{$batch->id}:1",
        'held_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('rolls back reservation when outer transaction fails', function () {
    $batch = makeAllocationBatch();
    $allocator = app(PageAllocationService::class);

    try {
        DB::transaction(function () use ($allocator, $batch) {
            $allocator->claim($batch);
            throw new RuntimeException('forced_rollback');
        });
    } catch (RuntimeException) {
    }

    expect(PageReservation::where('batch_id', $batch->id)->count())->toBe(0);
});

it('writes allocation audit events for claims and releases', function () {
    $batch = makeAllocationBatch();
    $allocator = app(PageAllocationService::class);

    $reservation = DB::transaction(fn () => $allocator->claim($batch));
    $allocator->release($reservation, 'system', 'test_release');

    $events = DB::table('page_allocation_events')->orderBy('id')->get();

    expect($events)->toHaveCount(2)
        ->and($events[0]->action)->toBe('allocated')
        ->and($events[0]->to_page)->toBe(1)
        ->and($events[1]->action)->toBe('released')
        ->and($events[1]->reason)->toBe('test_release');
});

it('allocates strictly unique pages across sequential claims', function () {
    $batch = makeAllocationBatch(10);
    $allocator = app(PageAllocationService::class);

    $pages = [];
    for ($i = 0; $i < 5; $i++) {
        $r = DB::transaction(fn () => $allocator->claim($batch));
        $pages[] = $r->page_number;
    }

    expect($pages)->toBe([1, 2, 3, 4, 5]);
});
