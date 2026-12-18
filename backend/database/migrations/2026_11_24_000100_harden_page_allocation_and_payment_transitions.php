<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registrations', function (Blueprint $t) {
            $t->string('payment_status', 32)->default('pending')->change();
            $t->string('payment_exception_reason', 64)->nullable();
            $t->timestamp('payment_status_updated_at')->nullable();
        });
        Schema::create('page_reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('registration_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->unsignedInteger('page_number');
            $t->string('status', 16);
            $t->string('active_slot', 64)->nullable()->unique();
            $t->timestamp('held_at');
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->string('release_reason', 64)->nullable();
            $t->string('released_by', 64)->nullable();
            $t->timestamps();
            $t->index(['batch_id', 'status']);
            $t->index(['batch_id', 'page_number']);
        });
        Schema::create('page_allocation_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('page_reservation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('registration_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('from_page')->nullable();
            $t->unsignedInteger('to_page')->nullable();
            $t->string('action', 24);
            $t->string('actor', 64)->nullable();
            $t->string('reason', 64)->nullable();
            $t->string('payment_exception_reason', 64)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('payment_transitions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 32)->nullable();
            $t->string('to_status', 32);
            $t->string('source', 32);
            $t->string('gateway_order_id')->nullable();
            $t->string('gateway_transaction_status')->nullable();
            $t->string('fraud_status', 32)->nullable();
            $t->string('gateway_event_key', 64)->nullable()->unique();
            $t->boolean('applied')->default(false);
            $t->string('reason', 64)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transitions');
        Schema::dropIfExists('page_allocation_events');
        Schema::dropIfExists('page_reservations');
        Schema::table('registrations', function (Blueprint $t) {
            $t->dropColumn(['payment_exception_reason', 'payment_status_updated_at']);
        });
    }
};
