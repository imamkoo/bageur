<?php

use App\Filament\Resources\Batches\Pages\ListBatches;
use App\Filament\Resources\Batches\Pages\ViewBatch;
use App\Filament\Resources\Registrations\Pages\ListRegistrations;
use App\Models\Batch;
use App\Models\District;
use App\Models\PageReservation;
use App\Models\Registration;
use App\Models\User;
use App\Services\Payments\PaymentTransitionService;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

function makeOccupancyBatch(int $capacity = 10): Batch
{
    $district = District::query()->create([
        'name' => 'Cicendo',
        'code' => '3273010',
    ]);

    return Batch::query()->create([
        'name' => 'Mushaf Reguler UMUM Cicendo I',
        'district_id' => $district->id,
        'batch_number' => '1',
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'max_capacity' => $capacity,
        'is_full' => false,
    ]);
}

function makeOccupancyRegistration(
    Batch $batch,
    string $status,
    string $paymentStatus,
    bool $withActiveReservation = true,
    ?int $page = null,
): Registration {
    $page ??= $batch->registrations()->count() + 1;

    $registration = Registration::query()->create([
        'batch_id' => $batch->id,
        'district_id' => $batch->district_id,
        'education_level' => 'UMUM',
        'institution_type' => 'UMUM',
        'edition' => 'reguler',
        'name' => 'Peserta '.$status.' '.$page,
        'phone_number' => '6281200000'.str_pad((string) $page, 3, '0', STR_PAD_LEFT),
        'school_name' => 'Instansi Tes',
        'registration_code' => 'OCC-'.strtoupper($status).'-'.$page,
        'page_number' => $page,
        'base_price' => 10000,
        'total_payment' => 10000,
        'payment_status' => $paymentStatus,
    ]);

    if ($withActiveReservation) {
        PageReservation::query()->create([
            'batch_id' => $batch->id,
            'registration_id' => $registration->id,
            'page_number' => $page,
            'status' => $status,
            'active_slot' => $batch->id.':'.$page,
            'held_at' => now(),
        ]);
    }

    return $registration;
}

test('batch occupancy counts only active seats and ignores canceled or failed registrations', function () {
    $batch = makeOccupancyBatch(10);

    makeOccupancyRegistration($batch, 'paid', 'success', page: 1);
    makeOccupancyRegistration($batch, 'paid', 'success', page: 2);
    makeOccupancyRegistration($batch, 'held', 'canceled', page: 3);
    makeOccupancyRegistration($batch, 'held', 'failed', page: 4);
    makeOccupancyRegistration($batch, 'released', 'canceled', withActiveReservation: true, page: 5);
    makeOccupancyRegistration($batch, 'held', 'canceled', withActiveReservation: false, page: 6);

    // Reservasi released tidak memiliki active_slot.
    PageReservation::query()
        ->where('batch_id', $batch->id)
        ->where('status', 'released')
        ->update(['active_slot' => null]);

    $loaded = Batch::query()->withActiveRegistrationsCount()->findOrFail($batch->id);

    expect($batch->fresh()->activeRegistrationsCount())->toBe(2)
        ->and((int) $loaded->registrations_count)->toBe(2)
        ->and($loaded->fillPercentage((int) $loaded->registrations_count))->toBe(20)
        ->and($loaded->isFullByOccupancy((int) $loaded->registrations_count))->toBeFalse();
});

test('batch table shows active occupancy instead of raw registration totals', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    $batch = makeOccupancyBatch(10);
    $paid = makeOccupancyRegistration($batch, 'paid', 'success', page: 1);
    makeOccupancyRegistration($batch, 'held', 'canceled', page: 2);
    makeOccupancyRegistration($batch, 'held', 'failed', page: 3);
    makeOccupancyRegistration($batch, 'held', 'canceled', page: 4);

    Livewire::test(ListBatches::class)
        ->assertTableColumnStateSet('registrations_count', '1 / 10', $batch);

    Livewire::test(ViewBatch::class, ['record' => $batch->id])
        ->assertSee('1 / 10')
        ->assertSee('9')
        ->assertDontSee('4 / 10');

    expect($paid->fresh()->pageReservation->status)->toBe('paid');
});

test('marking a registration as failed frees occupancy but keeps its seat for retry', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    $batch = makeOccupancyBatch(10);
    $paid = makeOccupancyRegistration($batch, 'paid', 'success', page: 1);
    $pending = makeOccupancyRegistration($batch, 'held', 'pending', page: 2);

    expect($batch->fresh()->activeRegistrationsCount())->toBe(2);

    Livewire::test(ListRegistrations::class)
        ->selectTableRecords([$pending->id])
        ->callAction(TestAction::make('mark_payment_failed')->table()->bulk());

    $reservation = PageReservation::query()->where('registration_id', $pending->id)->firstOrFail();

    expect($pending->fresh()->payment_status)->toBe('failed')
        ->and($reservation->status)->toBe('held')
        ->and($reservation->active_slot)->toBe($batch->id.':2')
        ->and($batch->fresh()->activeRegistrationsCount())->toBe(1)
        ->and($paid->fresh()->pageReservation->status)->toBe('paid');
});

test('a failed payment transition frees occupancy without releasing the seat', function () {
    $batch = makeOccupancyBatch(10);
    $pending = makeOccupancyRegistration($batch, 'held', 'pending', page: 1);

    $result = app(PaymentTransitionService::class)->apply(
        $pending,
        'failed',
        'expire',
        null,
        'midtrans_notification',
        $pending->registration_code,
    );

    $reservation = PageReservation::query()->where('registration_id', $pending->id)->firstOrFail();

    expect($result->to)->toBe('failed')
        ->and($reservation->status)->toBe('held')
        ->and($reservation->active_slot)->toBe($batch->id.':1')
        ->and($batch->fresh()->activeRegistrationsCount())->toBe(0);
});

test('a canceled payment transition releases the held seat and frees batch occupancy', function () {
    $batch = makeOccupancyBatch(10);
    $pending = makeOccupancyRegistration($batch, 'held', 'pending', page: 1);

    $result = app(PaymentTransitionService::class)->apply(
        $pending,
        'canceled',
        'campaign_closed',
        null,
        'campaign_close',
        $pending->registration_code,
    );

    $reservation = PageReservation::query()->where('registration_id', $pending->id)->firstOrFail();

    expect($result->to)->toBe('canceled')
        ->and($reservation->status)->toBe('released')
        ->and($reservation->active_slot)->toBeNull()
        ->and($batch->fresh()->activeRegistrationsCount())->toBe(0);
});

test('batch api reports active occupancy and full status ignoring canceled registrations', function () {
    $batch = makeOccupancyBatch(2);

    makeOccupancyRegistration($batch, 'paid', 'success', page: 1);
    makeOccupancyRegistration($batch, 'held', 'canceled', page: 2);
    makeOccupancyRegistration($batch, 'held', 'canceled', page: 3);

    $this->getJson('/api/batches/'.$batch->id)
        ->assertSuccessful()
        ->assertJsonPath('data.registrations_count', 1)
        ->assertJsonPath('data.is_full', false);

    $this->getJson('/api/batches')
        ->assertSuccessful()
        ->assertJsonPath('data.0.registrations_count', 1)
        ->assertJsonPath('data.0.is_full', false);

    $this->getJson('/api/batches?only_available=1')
        ->assertSuccessful()
        ->assertJsonPath('data.0.registrations_count', 1);
});

test('a midtrans expire notification frees occupancy while keeping the seat for late settlement', function () {
    $serverKey = (string) config('midtrans.server_key');
    $batch = makeOccupancyBatch(10);
    $pending = makeOccupancyRegistration($batch, 'held', 'pending', page: 1);
    $orderId = $pending->midtransOrderId();
    $total = (string) $pending->total_payment;
    $signature = hash('sha512', $orderId.'200'.$total.$serverKey);

    $this->postJson('/api/midtrans/notification', [
        'order_id' => $orderId,
        'status_code' => '200',
        'gross_amount' => $total,
        'transaction_status' => 'expire',
        'signature_key' => $signature,
    ])->assertSuccessful()->assertJsonPath('success', true);

    $reservation = PageReservation::query()->where('registration_id', $pending->id)->firstOrFail();

    expect($pending->fresh()->payment_status)->toBe('failed')
        ->and($reservation->status)->toBe('held')
        ->and($reservation->active_slot)->toBe($batch->id.':1')
        ->and($batch->fresh()->activeRegistrationsCount())->toBe(0);
});

test('the unpaid expiry job cancels and releases the seat after the window', function () {
    $batch = makeOccupancyBatch(10);
    $pending = makeOccupancyRegistration($batch, 'held', 'pending', page: 1);
    $pending->forceFill(['created_at' => now()->subMinutes(61)])->saveQuietly();

    $this->artisan('registrations:expire-unpaid')->assertSuccessful();

    $reservation = PageReservation::query()->where('registration_id', $pending->id)->firstOrFail();

    expect($pending->fresh()->payment_status)->toBe('canceled')
        ->and($reservation->status)->toBe('released')
        ->and($reservation->active_slot)->toBeNull()
        ->and($batch->fresh()->activeRegistrationsCount())->toBe(0);
});
