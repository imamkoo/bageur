<?php

use App\Models\HubOutboxEvent;
use Illuminate\Support\Str;

const OUTBOX_STATUS_TOKEN = 'deploy_maintenance_token_for_tests_000000';

test('outbox status refuses to run when token is not configured', function () {
    config(['services.hub.maintenance_token' => '']);

    $this->getJson('/api/maintenance/outbox-status')
        ->assertStatus(404)
        ->assertJson(['error' => 'maintenance_disabled']);
});

test('outbox status rejects missing or wrong token', function () {
    config(['services.hub.maintenance_token' => OUTBOX_STATUS_TOKEN]);

    $this->getJson('/api/maintenance/outbox-status')
        ->assertStatus(401)
        ->assertJson(['error' => 'unauthorized']);

    $this->getJson('/api/maintenance/outbox-status', ['X-Deploy-Maintenance-Token' => 'wrong'])
        ->assertStatus(401);
});

test('outbox status reports counts by status and stuck retries', function () {
    config(['services.hub.maintenance_token' => OUTBOX_STATUS_TOKEN]);

    HubOutboxEvent::query()->create([
        'event_id' => (string) Str::uuid(),
        'event_type' => 'registration.synced.v1',
        'occurred_at' => now(),
        'payload' => ['program' => 'test', 'registration_code' => 'SHOULD-NOT-LEAK'],
        'status' => 'delivered',
        'attempts' => 1,
    ]);

    HubOutboxEvent::query()->create([
        'event_id' => (string) Str::uuid(),
        'event_type' => 'registration.synced.v1',
        'occurred_at' => now(),
        'payload' => ['program' => 'test', 'registration_code' => 'SHOULD-NOT-LEAK'],
        'status' => 'failed_permanent',
        'attempts' => 5,
        'last_error' => 'boom',
    ]);

    $response = $this->getJson('/api/maintenance/outbox-status', [
        'X-Deploy-Maintenance-Token' => OUTBOX_STATUS_TOKEN,
    ]);

    $response->assertOk()
        ->assertJson(['ok' => true, 'outbox_total' => 2, 'outbox_stuck' => 1])
        ->assertJsonPath('outbox_by_status.0.total', 1);

    // Never echo registration data.
    expect($response->getContent())->not->toContain('SHOULD-NOT-LEAK');
});
