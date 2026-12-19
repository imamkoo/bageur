<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communities', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('normalized_name');
            $table->foreignId('base_district_id')->constrained('districts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['normalized_name', 'base_district_id']);
        });
        Schema::create('community_periods', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('status', 20)->default('open');
            $table->unsignedTinyInteger('open_slot')->nullable()->unique();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('frozen_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('community_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('registration_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('community_id')->constrained()->restrictOnDelete();
            $table->foreignId('period_id')->constrained('community_periods')->restrictOnDelete();
            $table->timestamp('reconciled_at')->nullable();
            $table->string('reconciliation_status', 30)->nullable();
            $table->timestamps();
            $table->index(['period_id', 'community_id']);
        });
        Schema::table('batches', function (Blueprint $table): void {
            $table->foreignId('community_period_id')->nullable()->constrained('community_periods')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('batches', fn (Blueprint $table) => $table->dropConstrainedForeignId('community_period_id'));
        Schema::dropIfExists('community_enrollments');
        Schema::dropIfExists('community_periods');
        Schema::dropIfExists('communities');
    }
};
