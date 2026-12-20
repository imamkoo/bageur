<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan lokasi (NPSN, alamat, koordinat) pada katalog saran sekolah.
     * Data sumber Open Data Kota Bandung menyertakan NPSN, alamat, serta
     * lintang/bujur sehingga autocomplete dapat menampilkan/verifikasi sekolah
     * berdasarkan lokasi tiap kecamatan.
     */
    public function up(): void
    {
        Schema::table('school_suggestions', function (Blueprint $table) {
            $table->string('npsn', 20)->nullable()->after('name');
            $table->string('address', 255)->nullable()->after('npsn');
            $table->decimal('latitude', 10, 7)->nullable()->after('address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
        });
    }

    public function down(): void
    {
        Schema::table('school_suggestions', function (Blueprint $table) {
            $table->dropColumn(['npsn', 'address', 'latitude', 'longitude']);
        });
    }
};
