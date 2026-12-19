<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * JEJAKA500 menaikkan tarif paket Reguler dari Rp30.000 menjadi Rp35.000.
 * Paket Kampung (Rp40.000) dan VIP (Rp50.000) tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('price_categories')->where('slug', 'reguler')->update([
            'amount' => 35_000,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('price_categories')->where('slug', 'reguler')->update([
            'amount' => 30_000,
            'updated_at' => now(),
        ]);
    }
};
