<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $table): void {
            $table->string('payment_order_id')->nullable()->unique();
            $table->timestamp('payment_expires_at')->nullable();
            $table->timestamp('first_payment_success_at')->nullable();
            $table->foreignId('batch_id')->nullable()->change();
            $table->string('registration_code')->nullable()->change();
            $table->integer('page_number')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropUnique(['payment_order_id']);
            $table->dropColumn(['payment_order_id', 'payment_expires_at', 'first_payment_success_at']);
            $table->foreignId('batch_id')->nullable(false)->change();
            $table->string('registration_code')->nullable(false)->change();
            $table->integer('page_number')->nullable(false)->change();
        });
    }
};
