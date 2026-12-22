<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Token-guarded migration endpoint for the cPanel deploy pipeline.
 *
 * The archive upload writes code but cannot run artisan on the server, so a
 * deploy that adds a migration would ship a schema the code already needs.
 * This endpoint runs `migrate --force` over HTTPS after the upload.
 *
 * Safety:
 * - Refuses to run when DEPLOY_MAINTENANCE_TOKEN is empty (fail closed, 404).
 * - Constant-time token comparison.
 * - Only `migrate --force`: a no-op when nothing is pending, idempotent
 *   across retries thanks to Laravel's own migrations table.
 * - Returns migration names and counts only, never configuration or secrets.
 */
final class MaintenanceMigrateController extends Controller
{
    public function migrate(Request $request): JsonResponse
    {
        $expected = (string) config('services.hub.maintenance_token', '');

        if ($expected === '') {
            return new JsonResponse(['error' => 'maintenance_disabled'], 404);
        }

        $provided = (string) $request->header('X-Deploy-Maintenance-Token', '');

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return new JsonResponse(['error' => 'unauthorized'], 401);
        }

        $before = $this->pending();

        try {
            $exitCode = Artisan::call('migrate', [
                '--force' => true,
                '--no-interaction' => true,
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse([
                'status' => 'failed',
                'error' => $e->getMessage(),
                'pending_before' => $before,
            ], 500);
        }

        $after = $this->pending();

        if ($exitCode !== 0) {
            return new JsonResponse([
                'status' => 'failed',
                'exit_code' => $exitCode,
                'output' => Artisan::output(),
                'pending_before' => $before,
                'pending_after' => $after,
            ], 500);
        }

        return new JsonResponse([
            'status' => 'migrated',
            'pending_before' => $before,
            'pending_after' => $after,
            'ran' => array_values(array_diff($before, $after)),
            'route_cache_refreshed' => $this->refreshRouteCache(),
        ]);
    }

    /**
     * Route cache hasil `artisan optimize` tidak ikut diperbarui oleh deploy
     * arsip, sehingga route baru (mis. endpoint voucher) tetap 404 sampai
     * cache dibangun ulang. Pipeline selalu memanggil endpoint ini setelah
     * upload, jadi bangun ulang di sini.
     */
    private function refreshRouteCache(): bool
    {
        // Filament menyimpan daftar komponen panel di cache; resource baru
        // tidak terdaftar sampai cache itu dibersihkan. Harus sebelum
        // route:cache agar route resource ikut terbangun.
        Artisan::call('filament:clear-cached-components');

        if (! is_file(app()->getCachedRoutesPath())) {
            return false;
        }

        Artisan::call('route:clear');
        Artisan::call('route:cache');

        return true;
    }

    /**
     * Names of migration files that Laravel has not recorded yet.
     *
     * @return list<string>
     */
    private function pending(): array
    {
        if (! Schema::hasTable('migrations')) {
            return [];
        }

        $files = array_map(
            static fn (string $path): string => basename($path, '.php'),
            glob(database_path('migrations/*.php')) ?: []
        );

        $recorded = DB::table('migrations')->pluck('migration')->all();

        return array_values(array_diff($files, $recorded));
    }
}
