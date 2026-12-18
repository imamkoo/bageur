<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Token-guarded, read-only outbox status for operators.
 *
 * After cutover there is no dashboard to answer "is anything stuck?" and the
 * server has no shell, so monitoring used throwaway shims each time. This
 * endpoint makes it a stable, auditable read:
 *
 * Safety:
 * - 404 when DEPLOY_MAINTENANCE_TOKEN is empty (fail closed).
 * - Constant-time token compare; same token as the deploy migrate hook.
 * - GET only. Nothing is written, deleted, or sent.
 * - Returns counts and timestamps only: no registration codes, names, phone
 *   numbers, or payloads. Recent rows are summarised, never echoed.
 */
final class MaintenanceOutboxStatusController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        $expected = (string) config('services.hub.maintenance_token', '');

        if ($expected === '') {
            return new JsonResponse(['error' => 'maintenance_disabled'], 404);
        }

        $provided = (string) $request->header('X-Deploy-Maintenance-Token', '');

        if ($provided === '' || ! hash_equals($expected, $provided)) {
            return new JsonResponse(['error' => 'unauthorized'], 401);
        }

        $result = [
            'ok' => true,
            'now' => now()->toIso8601String(),
            'queue_connection' => (string) config('queue.default'),
            'hub_configured' => (string) config('services.hub.url') !== ''
                && (string) config('services.hub.secret') !== '',
            'hub_program' => (string) config('services.hub.program'),
        ];

        if (Schema::hasTable('hub_outbox_events')) {
            $result['outbox_total'] = (int) DB::table('hub_outbox_events')->count();
            $result['outbox_by_status'] = DB::table('hub_outbox_events')
                ->selectRaw('status, COUNT(*) as total, MAX(attempts) as max_attempts, MAX(created_at) as latest')
                ->groupBy('status')
                ->orderBy('status')
                ->get();
            $result['outbox_pending_retries'] = (int) DB::table('hub_outbox_events')
                ->whereIn('status', ['pending', 'retryable'])
                ->count();
            $result['outbox_stuck'] = (int) DB::table('hub_outbox_events')
                ->where('status', 'failed_permanent')
                ->count();
        } else {
            $result['outbox_by_status'] = 'table missing';
        }

        $result['jobs_pending'] = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : null;
        $result['failed_jobs'] = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : null;

        return new JsonResponse($result);
    }
}
