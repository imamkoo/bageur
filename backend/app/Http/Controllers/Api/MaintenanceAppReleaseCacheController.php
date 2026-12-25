<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AppReleaseResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Token-guarded endpoint to clear the cached app-release metadata.
 *
 * `/api/app-version` caches the GitHub release lookup for ANDROID_APP_CACHE_TTL
 * seconds (default 600). After the Android job uploads a new APK to the server
 * we want `/api/app-version` to serve the local URL immediately instead of
 * waiting for the TTL to expire, so the deploy pipeline calls this endpoint.
 *
 * Safety:
 * - 404 when DEPLOY_MAINTENANCE_TOKEN is empty (fail closed).
 * - Constant-time token compare; same token as the deploy migrate hook.
 * - Only forgets one cache key; no data is written or deleted.
 */
final class MaintenanceAppReleaseCacheController extends Controller
{
    public function clear(Request $request): JsonResponse
    {
        $expected = (string) config('services.hub.maintenance_token', '');

        if ($expected === '') {
            return new JsonResponse(['error' => 'maintenance_disabled'], 404);
        }

        $provided = (string) $request->header('X-Deploy-Maintenance-Token', '');

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return new JsonResponse(['error' => 'unauthorized'], 401);
        }

        Cache::forget(AppReleaseResolver::CACHE_KEY);

        return new JsonResponse([
            'status' => 'cleared',
            'cache_key' => AppReleaseResolver::CACHE_KEY,
        ]);
    }
}
