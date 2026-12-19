<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nama batch tidak lagi memakai kata "Reguler" agar judul kartu ringkas:
 * "Mushaf Reguler SMA 1 G1" -> "Mushaf SMA 1 G1".
 * Batch VIP & Kampung tidak diubah, dan `slug` dipertahankan agar tautan lama
 * tetap berfungsi.
 */
return new class extends Migration
{
    private const OLD_PREFIX = 'Mushaf Reguler ';

    private const NEW_PREFIX = 'Mushaf ';

    public function up(): void
    {
        $rows = DB::table('batches')
            ->where('name', 'like', self::OLD_PREFIX.'%')
            ->get(['id', 'name']);

        foreach ($rows as $row) {
            DB::table('batches')->where('id', $row->id)->update([
                'name' => self::NEW_PREFIX.substr((string) $row->name, strlen(self::OLD_PREFIX)),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $rows = DB::table('batches')
            ->where('name', 'like', self::NEW_PREFIX.'%')
            ->where('name', 'not like', 'Mushaf Reguler%')
            ->where('name', 'not like', 'Mushaf VIP%')
            ->where('name', 'not like', 'Mushaf Kampung%')
            ->get(['id', 'name']);

        foreach ($rows as $row) {
            DB::table('batches')->where('id', $row->id)->update([
                'name' => self::OLD_PREFIX.substr((string) $row->name, strlen(self::NEW_PREFIX)),
                'updated_at' => now(),
            ]);
        }
    }
};
