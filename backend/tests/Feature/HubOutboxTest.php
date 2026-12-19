<?php

use App\Jobs\DeliverHubOutboxEvent;
use App\Models\Batch;
use App\Models\District;
use App\Models\HubOutboxEvent;
use App\Models\Registration;
use App\Services\Hub\HubOutboxService;
use App\Services\Hub\HubSignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('records an outbox event with minimal payload', function () {
    Queue::fake();

    $event = app(HubOutboxService::class)->recordRegistrationSynced('REG-1', 'pending', null, null);

    expect($event)->toBeInstanceOf(HubOutboxEvent::class)
        ->and($event->payload)->toBe(['program' => config('services.hub.program'), 'registration_code' => 'REG-1', 'payment_status' => 'pending', 'page_number' => null, 'batch_code' => null]);
});

it('enriches the payload with registrant identity when a registration is given', function () {
    Queue::fake();

    $district = District::create(['name' => 'Kecamatan Cinere', 'code' => '3171010']);
    $batch = Batch::create([
        'district_id' => $district->id,
        'name' => 'Reguler Cinere 01',
        'batch_number' => 3,
    ]);
    $registration = Registration::create([
        'batch_id' => $batch->id,
        'district_id' => $district->id,
        'education_level' => 'SMA',
        'institution_type' => 'UMUM',
        'edition' => '2026',
        'name' => 'Pendaftar Contoh',
        'phone_number' => '6281234567890',
        'email' => 'Pendaftar@Example.test',
        'registration_code' => 'REG-V2',
        'page_number' => 17,
        'base_price' => 50000,
        'total_payment' => 50000,
        'payment_status' => 'pending',
    ]);

    $event = app(HubOutboxService::class)->recordRegistrationSynced('REG-V2', 'pending', 17, '3', $registration);

    expect($event->payload)->toMatchArray([
        'program' => config('services.hub.program'),
        'registration_code' => 'REG-V2',
        'payment_status' => 'pending',
        'page_number' => 17,
        'batch_code' => '3',
        'contact_phone' => '6281234567890',
        'contact_email' => 'Pendaftar@Example.test',
        'city_bps_code' => '3171',
        'city_name' => 'Kecamatan Cinere',
        'batch_number_label' => '3',
    ]);
});

it('omits identity keys the registration does not have instead of sending nulls', function () {
    Queue::fake();

    // batch_id and phone_number are both NOT NULL in the program schema, so a
    // row always has a batch and a (normalised) phone. What can genuinely be
    // absent is the email and the district: those keys must be omitted rather
    // than sent as null/empty.
    $batch = Batch::create([
        'name' => 'Reguler Tanpa Kecamatan',
        'batch_number' => 7,
    ]);

    $registration = Registration::create([
        'batch_id' => $batch->id,
        'education_level' => 'SMA',
        'institution_type' => 'UMUM',
        'edition' => '2026',
        'name' => 'Tanpa Kanal Tambahan',
        'phone_number' => '6281234567890',
        'email' => null,
        'registration_code' => 'REG-BARE',
        'page_number' => 2,
        'base_price' => 50000,
        'total_payment' => 50000,
        'payment_status' => 'pending',
    ]);

    $event = app(HubOutboxService::class)->recordRegistrationSynced('REG-BARE', 'pending', 2, null, $registration);

    // Phone and batch survive; email/city keys are omitted entirely so the Hub
    // never receives a meaningless null identity.
    expect($event->payload)->toBe([
        'program' => config('services.hub.program'),
        'registration_code' => 'REG-BARE',
        'payment_status' => 'pending',
        'page_number' => 2,
        'batch_code' => null,
        'contact_phone' => '6281234567890',
        'batch_number_label' => '7',
    ]);
});

it('keeps registration writes successful when synchronous Hub delivery fails', function () {
    config(['services.hub.url' => 'http://hub.test']);
    Http::fake(['*' => Http::response('unavailable', 503)]);

    $event = app(HubOutboxService::class)->recordRegistrationSynced('REG-SYNC-FAIL', 'pending', null, null);

    expect($event->fresh()->status)->toBe('retryable')
        ->and($event->fresh()->attempts)->toBe(1);
});

it('rejects payment statuses outside the hub contract', function () {
    app(HubOutboxService::class)->recordRegistrationSynced('REG-1', 'unknown', null, null);
})->throws(InvalidArgumentException::class);

it('rolls back outbox event with transaction', function () {
    Queue::fake();

    try {
        DB::transaction(function () {
            app(HubOutboxService::class)->recordRegistrationSynced('REG-2', 'success', 2, 'B');
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(HubOutboxEvent::whereJsonContains('payload->registration_code', 'REG-2')->count())->toBe(0);
});

it('keeps a failed delivery retryable after a service failure', function () {
    Queue::fake();
    Http::fake(['*' => Http::response('unavailable', 503)]);
    $event = app(HubOutboxService::class)->recordRegistrationSynced('REG-3', 'pending', 3, 'B-3');

    expect(fn () => app(DeliverHubOutboxEvent::class, ['eventId' => $event->event_id])->handle(app(HubSignatureService::class)))->toThrow(RuntimeException::class);

    $event->refresh();
    expect($event->status)->toBe('retryable')->and($event->attempts)->toBe(1)->and($event->last_error)->not->toBeEmpty();
});

it('sends the signed raw outbox JSON and marks applied events delivered', function () {
    Queue::fake();
    Http::fake(['*' => Http::response(['status' => 'applied'], 200)]);
    $event = app(HubOutboxService::class)->recordRegistrationSynced('REG-4', 'success', 4, 'B-4');

    $event->refresh();
    app(DeliverHubOutboxEvent::class, ['eventId' => $event->event_id])->handle(app(HubSignatureService::class));

    Http::assertSent(function (Request $request) use ($event): bool {
        $body = json_encode(['event_id' => $event->event_id, 'event_type' => $event->event_type, 'occurred_at' => $event->occurred_at->toISOString(), 'payload' => $event->payload], JSON_UNESCAPED_SLASHES);

        return $request->body() === $body
            && $request->hasHeader('X-FTL-Key-ID')
            && $request->hasHeader('X-FTL-Timestamp')
            && $request->hasHeader('X-FTL-Nonce')
            && $request->hasHeader('X-FTL-Signature');
    });

    expect($event->fresh()->status)->toBe('delivered');
});

it('records the Hub program as the lowercase contract slug', function () {
    Queue::fake();
    $event = app(HubOutboxService::class)->recordRegistrationSynced('REG-PROGRAM', 'pending', null, null);

    expect($event->payload['program'])->toBe(config('services.hub.program'))
        ->toBeIn(['jejaka500', 'gemma449', 'bageur']);
});
