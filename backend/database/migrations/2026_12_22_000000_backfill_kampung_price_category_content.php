<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('price_categories')->where('slug', 'kampung')->first();

        if ($row === null) {
            return;
        }

        $updates = [];

        if ($row->description === null) {
            $updates['description'] = 'Untuk warga kampung, dihimpun per kecamatan dalam satu mushaf bersama.';
        }

        if ($row->benefits === null) {
            $updates['benefits'] = json_encode([
                'Satu halaman Al-Qur’an yang akan ditulis (A3 berwarna)',
                'Pensil, penghapus, dan rautan',
                'Cover Al-Qur’an + finishing',
            ], JSON_UNESCAPED_UNICODE);
        }

        if ($updates !== []) {
            DB::table('price_categories')->where('id', $row->id)->update($updates);
        }
    }

    public function down(): void
    {
        // Tidak perlu rollback: kolom sudah ada dari migration sebelumnya.
    }
};
