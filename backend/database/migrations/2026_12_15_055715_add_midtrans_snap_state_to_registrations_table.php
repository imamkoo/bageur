<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->string('midtrans_order_id')->nullable()->unique('registrations_midtrans_order_id_unique')->after('payment_order_id');
            $table->string('snap_token')->nullable()->after('midtrans_order_id');
            $table->timestamp('snap_token_expires_at')->nullable()->after('snap_token');
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropUnique('registrations_midtrans_order_id_unique');
            $table->dropColumn(['midtrans_order_id', 'snap_token', 'snap_token_expires_at']);
        });
    }
};
