<?php

namespace App\Console\Commands;

use App\Models\WhatsAppOtpCode;
use Illuminate\Console\Command;

/**
 * Hapus kode OTP/reverse OTP yang sudah lama (kedaluwarsa atau terpakai lebih
 * dari 7 hari) agar tabel tidak tumbuh terus menerus.
 */
class PruneWhatsAppOtpCodes extends Command
{
    protected $signature = 'whatsapp:prune-otp-codes';

    protected $description = 'Hapus kode OTP WhatsApp yang kedaluwarsa/terpakai lebih dari 7 hari.';

    public function handle(): int
    {
        $threshold = now()->subDays(7);

        $deleted = WhatsAppOtpCode::query()
            ->where(function ($query) use ($threshold): void {
                $query->where('expires_at', '<', $threshold)
                    ->orWhere('consumed_at', '<', $threshold);
            })
            ->delete();

        $this->info("Kode OTP lama dihapus: {$deleted}");

        return self::SUCCESS;
    }
}
