<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Relawan yang mendaftar sendiri harus disetujui admin sebelum bisa masuk.
     * Relawan lama (sudah punya PIN) otomatis dianggap disetujui agar tidak
     * ada yang tiba-tiba terkunci setelah deploy.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('volunteer_approved_at')->nullable()->after('pin_locked_until');
        });

        DB::table('users')
            ->whereNotNull('volunteer_pin_hash')
            ->update(['volunteer_approved_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('volunteer_approved_at');
        });
    }
};
