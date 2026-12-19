<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (['reguler' => 30_000, 'kampung' => 40_000, 'vip' => 50_000] as $slug => $amount) {
            DB::table('price_categories')
                ->where('slug', $slug)
                ->update(['amount' => $amount, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        $now = now();

        DB::table('price_categories')
            ->where('slug', 'kampung')
            ->update(['amount' => 20_000, 'updated_at' => $now]);
    }
};
