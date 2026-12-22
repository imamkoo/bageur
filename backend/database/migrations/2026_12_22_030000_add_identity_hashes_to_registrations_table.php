<?php

use App\Support\RegistrationIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hash identitas peserta untuk aturan satu identitas satu pendaftaran.
     *
     * Backfill berjalan sebelum unique index dipasang: hanya pendaftaran
     * blocking yang mendapat hash, dan duplikat lama dibiarkan NULL sehingga
     * index pasti bisa dibuat tanpa menghapus data.
     */
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->string('nik_hash', 64)->nullable()->after('nik');
            $table->string('phone_name_hash', 64)->nullable()->after('nik_hash');
        });

        RegistrationIdentity::backfill();

        Schema::table('registrations', function (Blueprint $table) {
            $table->unique('nik_hash');
            $table->unique('phone_name_hash');
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropUnique(['nik_hash']);
            $table->dropUnique(['phone_name_hash']);
            $table->dropColumn(['nik_hash', 'phone_name_hash']);
        });
    }
};
