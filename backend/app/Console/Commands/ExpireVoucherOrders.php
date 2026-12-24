<?php

namespace App\Console\Commands;

use App\Models\VoucherOrder;
use App\Services\Voucher\VoucherOrderService;
use Illuminate\Console\Command;

class ExpireVoucherOrders extends Command
{
    protected $signature = 'voucher-orders:expire
        {--limit=500 : Jumlah pesanan per putaran}
        {--dry-run : Hitung saja tanpa mengubah data}';

    protected $description = 'Tandai pesanan voucher Mitra yang melewati batas bayar sebagai kedaluwarsa.';

    public function handle(VoucherOrderService $service): int
    {
        if ($this->option('dry-run')) {
            $candidates = VoucherOrder::query()
                ->where('status', VoucherOrder::STATUS_MENUNGGU)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now())
                ->count();

            $this->info('Kandidat kedaluwarsa: '.$candidates);

            return self::SUCCESS;
        }

        $count = $service->expireOverdue(max(1, (int) $this->option('limit')));
        $this->info("Pesanan voucher kedaluwarsa: {$count}");

        return self::SUCCESS;
    }
}
