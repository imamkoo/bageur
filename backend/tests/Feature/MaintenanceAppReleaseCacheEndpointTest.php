<?php

use App\Services\AppReleaseResolver;
use Illuminate\Support\Facades\Cache;

const APP_RELEASE_MAINTENANCE_TOKEN = 'deploy_maintenance_token_for_tests_000000';

test('clear-cache endpoint refuses to run when token is not configured', function () {
    config(['services.hub.maintenance_token' => '']);

    $this->postJson('/api/maintenance/app-release/clear-cache')
        ->assertStatus(404)
        ->assertJson(['error' => 'maintenance_disabled']);
});

test('clear-cache endpoint rejects missing or wrong token', function () {
    config(['services.hub.maintenance_token' => APP_RELEASE_MAINTENANCE_TOKEN]);

    $this->postJson('/api/maintenance/app-release/clear-cache')
        ->assertStatus(401)
        ->assertJson(['error' => 'unauthorized']);

    $this->postJson('/api/maintenance/app-release/clear-cache', [], ['X-Deploy-Maintenance-Token' => 'wrong-token'])
        ->assertStatus(401);
});

test('clear-cache endpoint removes the cached app release and reports it', function () {
    config(['services.hub.maintenance_token' => APP_RELEASE_MAINTENANCE_TOKEN]);

    Cache::put(AppReleaseResolver::CACHE_KEY, ['latest_version' => '1.0.1'], 600);
    expect(Cache::has(AppReleaseResolver::CACHE_KEY))->toBeTrue();

    $this->postJson('/api/maintenance/app-release/clear-cache', [], ['X-Deploy-Maintenance-Token' => APP_RELEASE_MAINTENANCE_TOKEN])
        ->assertOk()
        ->assertJson(['status' => 'cleared', 'cache_key' => AppReleaseResolver::CACHE_KEY]);

    expect(Cache::has(AppReleaseResolver::CACHE_KEY))->toBeFalse();
});
