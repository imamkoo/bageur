<?php

use App\Support\VoucherDataBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_order_id')->constrained()->cascadeOnDelete();
            $table->string('price_category_slug', 50)->index();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('cashback_per_voucher')->default(0);
            $table->timestamps();

            $table->unique(['voucher_order_id', 'price_category_slug']);
        });

        app(VoucherDataBackfill::class)->handle();

        // Kolom lama berhenti dipakai; dibuat nullable dulu agar kode baru
        // tidak perlu mengisinya. Penghapusan dilakukan pada rilis berikutnya.
        Schema::table('voucher_orders', function (Blueprint $table) {
            $table->unsignedInteger('unit_price')->nullable()->change();
            $table->unsignedInteger('cashback_per_voucher')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_order_items');
    }
};
