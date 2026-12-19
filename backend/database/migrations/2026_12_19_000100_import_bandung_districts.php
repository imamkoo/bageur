<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Import kecamatan Kota Bandung dari snapshot lokal saat deploy produksi.
     * Data tidak dimasukkan pada test/local agar suite tetap cepat dan bersih.
     * Idempoten: kunci unik adalah kode BPS (`districts.code`).
     */
    public function up(): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $path = database_path('data/bandung/districts.json');

        if (! is_file($path)) {
            throw new RuntimeException("Snapshot kecamatan Bandung tidak ditemukan: {$path}");
        }

        /** @var array<int, array{id?: string, name?: string}>|null $rows */
        $rows = json_decode((string) file_get_contents($path), true);

        if (! is_array($rows)) {
            throw new RuntimeException('Snapshot kecamatan Bandung tidak valid (bukan array JSON).');
        }

        $now = now();

        foreach ($rows as $row) {
            $code = trim((string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            if ($code === '' || $name === '') {
                continue;
            }

            $name = Str::title(Str::lower($name));

            DB::table('districts')->updateOrInsert(
                ['code' => $code],
                [
                    'name' => $name,
                    'slug' => Str::slug($name),
                    'photo' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        // Data referensi wilayah tidak dihapus saat rollback.
    }
};
