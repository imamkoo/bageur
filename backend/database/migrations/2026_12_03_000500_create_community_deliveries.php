<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hub_outbox_events', function (Blueprint $table): void {
            $table->string('dedupe_key')->nullable()->unique();
        });

        Schema::create('community_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('allocation_id')->constrained('community_allocations')->restrictOnDelete();
            $table->string('channel', 20);
            $table->string('kind', 40);
            $table->string('dedupe_key')->unique();
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['allocation_id', 'channel', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_deliveries');

        Schema::table('hub_outbox_events', function (Blueprint $table): void {
            $table->dropUnique(['dedupe_key']);
            $table->dropColumn('dedupe_key');
        });
    }
};
