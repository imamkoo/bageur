<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('period_id')->constrained('community_periods')->restrictOnDelete();
            $table->foreignId('enrollment_id')->unique()->constrained('community_enrollments')->restrictOnDelete();
            $table->foreignId('registration_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('rank');
            $table->string('destination_type', 20);
            $table->foreignId('community_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('district_id')->constrained()->restrictOnDelete();
            $table->foreignId('allocation_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('page_number')->nullable();
            $table->string('registration_code')->nullable()->unique();
            $table->timestamp('allocated_at')->nullable();
            $table->timestamps();
            $table->unique(['period_id', 'rank']);
            $table->index(['period_id', 'destination_type', 'rank']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_allocations');
    }
};
