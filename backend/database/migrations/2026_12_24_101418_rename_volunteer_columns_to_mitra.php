<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alur relawan diganti sepenuhnya oleh Mitra: pembeli voucher adalah
     * Mitra, dan akun Mitra dibuat saat checkout (tanpa persetujuan admin).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('volunteer_pin_hash', 'pin_hash');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('volunteer_approved_at');
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->renameColumn('volunteer_id', 'mitra_id');
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->foreignId('voucher_order_id')
                ->nullable()
                ->after('mitra_id')
                ->constrained('voucher_orders')
                ->nullOnDelete();
        });

        DB::table('users')->where('role', 'volunteer')->update(['role' => 'mitra']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'mitra')->update(['role' => 'volunteer']);

        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_order_id');
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->renameColumn('mitra_id', 'volunteer_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('volunteer_approved_at')->nullable()->after('pin_locked_until');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('pin_hash', 'volunteer_pin_hash');
        });
    }
};
