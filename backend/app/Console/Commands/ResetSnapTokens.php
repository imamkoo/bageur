<?php

namespace App\Console\Commands;

use App\Models\Registration;
use App\Support\OpsLog;
use Illuminate\Console\Command;

class ResetSnapTokens extends Command
{
    protected $signature = 'payments:reset-snap-tokens {--force : Benar-benar hapus token (tanpa ini hanya menghitung)}';

    protected $description = 'Hapus token Snap yang tersimpan agar dibuat ulang (dipakai saat ganti mode/kunci Midtrans).';

    public function handle(): int
    {
        $mode = config('midtrans.is_production') ? 'production' : 'sandbox';

        $query = Registration::query()
            ->where('payment_status', 'pending')
            ->whereNotNull('snap_token');

        $count = (clone $query)->count();

        $this->line('Mode Midtrans: '.$mode);
        $this->line('Pendaftaran pending dengan token Snap tersimpan: '.$count);

        if ($count > 0) {
            $samples = (clone $query)
                ->orderBy('id')
                ->limit(5)
                ->pluck('registration_code')
                ->all();

            $this->line('Contoh kode: '.implode(', ', $samples));
        }

        if (! $this->option('force')) {
            $this->comment('Mode uji (dry-run). Jalankan ulang dengan --force untuk menghapus token.');

            return self::SUCCESS;
        }

        if ($count === 0) {
            $this->info('Tidak ada token yang perlu dihapus.');

            return self::SUCCESS;
        }

        $affected = Registration::query()
            ->where('payment_status', 'pending')
            ->whereNotNull('snap_token')
            ->update([
                'snap_token' => null,
                'snap_token_expires_at' => null,
            ]);

        OpsLog::info('ops.snap_tokens_reset', [
            'mode' => $mode,
            'affected' => $affected,
        ]);

        $this->info('Token Snap dihapus untuk '.$affected.' pendaftaran. Token baru akan diterbitkan saat peserta menekan Bayar.');

        return self::SUCCESS;
    }
}
