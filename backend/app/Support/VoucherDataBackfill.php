<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Backfill data voucher lama ke bentuk berjenis. Dipakai migrasi
 * voucher_order_items dan bisa dijalankan ulang dengan aman (idempoten).
 */
final class VoucherDataBackfill
{
    public function handle(): void
    {
        DB::table('voucher_orders')
            ->orderBy('id')
            ->chunkById(500, function ($orders): void {
                foreach ($orders as $order) {
                    $hasItems = DB::table('voucher_order_items')
                        ->where('voucher_order_id', $order->id)
                        ->exists();

                    if ($hasItems) {
                        continue;
                    }

                    DB::table('voucher_order_items')->insert([
                        'voucher_order_id' => $order->id,
                        'price_category_slug' => 'reguler',
                        'quantity' => $order->quantity,
                        'unit_price' => $order->unit_price,
                        'cashback_per_voucher' => $order->cashback_per_voucher ?? 0,
                        'created_at' => $order->created_at,
                        'updated_at' => $order->updated_at,
                    ]);
                }
            });

        // Voucher lama tanpa jenis diperlakukan sebagai Reguler; voucher yang
        // sudah punya edisi tidak diubah.
        DB::table('vouchers')
            ->whereNull('price_category_slug')
            ->update(['price_category_slug' => 'reguler']);
    }
}
