<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notifikasi Midtrans bisa datang untuk order yang sudah diganti (mis. user
     * membayar QRIS lama tepat saat order di-expire). Tanpa index ini, lookup
     * alias order di webhook menjadi full table scan dan rawan timeout.
     */
    public function up(): void
    {
        Schema::table('payment_transitions', function (Blueprint $table) {
            $table->index('gateway_order_id', 'payment_transitions_gateway_order_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('payment_transitions', function (Blueprint $table) {
            $table->dropIndex('payment_transitions_gateway_order_id_index');
        });
    }
};
