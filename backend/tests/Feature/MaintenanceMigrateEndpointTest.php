<?php

use Illuminate\Support\Facades\Artisan;

const MAINTENANCE_TOKEN = 'deploy_maintenance_token_for_tests_000000';

test('migrate endpoint refuses to run when token is not configured', function () {
    config(['services.hub.maintenance_token' => '']);

    $this->postJson('/api/maintenance/migrate')
        ->assertStatus(404)
        ->assertJson(['error' => 'maintenance_disabled']);
});

test('migrate endpoint rejects missing or wrong token', function () {
    config(['services.hub.maintenance_token' => MAINTENANCE_TOKEN]);

    $this->postJson('/api/maintenance/migrate')
        ->assertStatus(401)
        ->assertJson(['error' => 'unauthorized']);

    $this->postJson('/api/maintenance/migrate', [], ['X-Deploy-Maintenance-Token' => 'wrong-token'])
        ->assertStatus(401);
});

test('migrate endpoint runs migrate --force and reports what it ran', function () {
    config(['services.hub.maintenance_token' => MAINTENANCE_TOKEN]);

    Artisan::shouldReceive('call')
        ->once()
        ->with('migrate', ['--force' => true, '--no-interaction' => true])
        ->andReturn(0);
    Artisan::shouldReceive('call')->once()->with('filament:clear-cached-components')->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('');

    $this->postJson('/api/maintenance/migrate', [], ['X-Deploy-Maintenance-Token' => MAINTENANCE_TOKEN])
        ->assertOk()
        ->assertJson(['status' => 'migrated']);
});

test('migrate endpoint rebuilds the route cache when one exists', function () {
    config(['services.hub.maintenance_token' => MAINTENANCE_TOKEN]);

    $cachePath = app()->getCachedRoutesPath();
    file_put_contents($cachePath, '<?php return [];');
    // Jangan sampai file cache palsu tertinggal dan merusak test berikutnya.
    register_shutdown_function(static function () use ($cachePath): void {
        @unlink($cachePath);
    });

    try {
        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true, '--no-interaction' => true])
            ->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('filament:clear-cached-components')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('route:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('route:cache')->andReturn(0);
        Artisan::shouldReceive('output')->andReturn('');

        $this->postJson('/api/maintenance/migrate', [], ['X-Deploy-Maintenance-Token' => MAINTENANCE_TOKEN])
            ->assertOk()
            ->assertJson(['status' => 'migrated', 'route_cache_refreshed' => true]);
    } finally {
        @unlink($cachePath);
    }
});

test('migrate endpoint leaves the route cache alone when none exists', function () {
    config(['services.hub.maintenance_token' => MAINTENANCE_TOKEN]);

    @unlink(app()->getCachedRoutesPath());

    Artisan::shouldReceive('call')
        ->once()
        ->with('migrate', ['--force' => true, '--no-interaction' => true])
        ->andReturn(0);
    Artisan::shouldReceive('call')->once()->with('filament:clear-cached-components')->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('');

    $this->postJson('/api/maintenance/migrate', [], ['X-Deploy-Maintenance-Token' => MAINTENANCE_TOKEN])
        ->assertOk()
        ->assertJson(['status' => 'migrated', 'route_cache_refreshed' => false]);
});

test('migrate endpoint fails loudly when the migration command fails', function () {
    config(['services.hub.maintenance_token' => MAINTENANCE_TOKEN]);

    Artisan::shouldReceive('call')
        ->once()
        ->with('migrate', ['--force' => true, '--no-interaction' => true])
        ->andReturn(1);
    Artisan::shouldReceive('output')->andReturn('SQLSTATE[HY000]: boom');

    $this->postJson('/api/maintenance/migrate', [], ['X-Deploy-Maintenance-Token' => MAINTENANCE_TOKEN])
        ->assertStatus(500)
        ->assertJson(['status' => 'failed', 'exit_code' => 1]);
});
