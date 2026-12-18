<?php

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\PageReservation;
use App\Models\Registration;
use App\Services\Payments\UnpaidRegistrationExpiryService;
use App\Support\OpsLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReportPaymentHealth extends Command
{
    protected $signature = 'ops:payment-health {--json : Cetak sebagai JSON}';

    protected $description = 'Ringkas kesehatan funnel pendaftaran/pembayaran sebelum hari-H.';

    public function handle(UnpaidRegistrationExpiryService $expiryService): int
    {
        $windowMinutes = $expiryService->windowMinutes();
        $staleCutoff = now()->subMinutes($windowMinutes);
        $dayAgo = now()->subDay();

        $snapshot = [
            'midtrans_mode' => config('midtrans.is_production') ? 'production' : 'sandbox',
            'window_minutes' => $windowMinutes,
            'pending_stale' => Registration::query()
                ->where('payment_status', 'pending')
                ->where('created_at', '<=', $staleCutoff)
                ->whereDoesntHave('communityEnrollment')
                ->count(),
            'pending_stale_community' => Registration::query()
                ->where('payment_status', 'pending')
                ->whereHas('communityEnrollment')
                ->whereNotNull('payment_expires_at')
                ->where('payment_expires_at', '<=', now())
                ->count(),
            'needs_review' => Registration::query()
                ->where('payment_status', 'payment_exception_needs_review')
                ->count(),
            'snap_tokens_cached' => Registration::query()
                ->where('payment_status', 'pending')
                ->whereNotNull('snap_token')
                ->count(),
            'held_seats' => PageReservation::query()->where('status', 'held')->count(),
            'paid_seats' => PageReservation::query()->where('status', 'paid')->count(),
            'capacity_total' => (int) Batch::query()->sum('max_capacity'),
            'full_batches' => Batch::query()->where('is_full', true)->count(),
            'rotations_24h' => DB::table('payment_transitions')
                ->where('source', 'order_rotated')
                ->where('created_at', '>=', $dayAgo)
                ->count(),
            'unpaid_expired_24h' => DB::table('payment_transitions')
                ->where('source', 'unpaid_expiry')
                ->where('to_status', 'canceled')
                ->where('applied', true)
                ->where('created_at', '>=', $dayAgo)
                ->count(),
            'paid_24h' => DB::table('payment_transitions')
                ->where('to_status', 'success')
                ->where('applied', true)
                ->where('created_at', '>=', $dayAgo)
                ->count(),
            'failed_24h' => DB::table('payment_transitions')
                ->where('to_status', 'failed')
                ->where('applied', true)
                ->where('created_at', '>=', $dayAgo)
                ->count(),
        ];

        if ($this->option('json')) {
            $json = (string) json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            foreach (explode("\n", $json) as $line) {
                $this->line($line);
            }
        } else {
            $this->table(
                ['Metrik', 'Nilai'],
                collect($snapshot)->map(fn ($value, string $key): array => [$key, (string) $value])->values()->all(),
            );
        }

        if ($snapshot['snap_tokens_cached'] > 0) {
            $this->warn('Ada token Snap lama yang masih tersimpan. Setelah ganti mode/kunci Midtrans, jalankan payments:reset-snap-tokens --force.');
        }

        if ($snapshot['pending_stale'] > 0) {
            $this->warn('Ada pendaftaran pending melewati jendela bayar. Jalankan registrations:expire-unpaid (cek apakah scheduler aktif).');
        }

        if ($snapshot['pending_stale_community'] > 0) {
            $this->warn('Ada pembayaran komunitas lewat tenggat yang belum direkonsiliasi. Cek communities:expire-payments.');
        }

        if ($snapshot['needs_review'] > 0) {
            $this->warn('Ada pembayaran yang perlu ditinjau panitia (payment_exception_needs_review).');
        }

        OpsLog::info('ops.payment_health', $snapshot);

        return self::SUCCESS;
    }
}
