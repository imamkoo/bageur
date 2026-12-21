<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kategori "Mushaf Uji Coba" adalah kategori terbatas: tampil di katalog
     * publik tetapi hanya bisa dipakai setelah memasukkan PIN. PIN disimpan
     * sebagai hash dan diatur dari dashboard admin.
     */
    public function up(): void
    {
        Schema::table('price_categories', function (Blueprint $table) {
            $table->boolean('requires_pin')->default(false)->after('is_active');
            $table->string('access_pin')->nullable()->after('requires_pin');
        });

        if (DB::table('price_categories')->where('slug', 'uji_coba')->exists()) {
            return;
        }

        $now = now();

        DB::table('price_categories')->insert([
            'slug' => 'uji_coba',
            'name' => 'Mushaf Uji Coba',
            'amount' => 35_000,
            'description' => 'Kategori khusus uji coba dengan batch tersendiri. Masukkan PIN dari panitia untuk memilih kategori ini.',
            'benefits' => json_encode([
                'Surat Yasin Follow the Line',
                'Satu lembar Al-Qur’an FTL (A4 hitam-putih) yang akan ditulis berjamaah, satu orang satu halaman berbeda',
                'Pensil, penghapus, dan rautan',
                'Piagam Penghargaan dari Pemerintah Daerah',
            ], JSON_UNESCAPED_UNICODE),
            'invitation' => null,
            'is_active' => true,
            'requires_pin' => true,
            'access_pin' => null,
            'sort_order' => 3,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('price_categories')->where('slug', 'uji_coba')->delete();

        Schema::table('price_categories', function (Blueprint $table) {
            $table->dropColumn(['requires_pin', 'access_pin']);
        });
    }
};
