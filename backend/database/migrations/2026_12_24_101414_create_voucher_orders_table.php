<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_orders', function (Blueprint $table) {
            $table->id();
            // order_code juga dipakai sebagai order_id Midtrans.
            $table->string('order_code', 50)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('quantity');
            // Snapshot harga saat pesanan dibuat: perubahan pengaturan admin
            // tidak boleh mengubah nominal pesanan yang sudah menunggu bayar.
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('cashback_per_voucher')->default(0);
            $table->unsignedInteger('total_amount');
            $table->string('status', 20)->default('menunggu')->index();
            $table->string('snap_token')->nullable();
            $table->timestamp('snap_token_expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('midtrans_transaction_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_orders');
    }
};
