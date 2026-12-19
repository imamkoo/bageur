<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_campaign_states', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 32)->default('global')->unique();
            $table->boolean('is_open')->default(true);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('registration_campaign_close_operations', function (Blueprint $table): void {
            $table->id();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('processed_count')->default(0);
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('canceled_count')->default(0);
            $table->unsignedInteger('late_settlement_count')->default(0);
            $table->unsignedBigInteger('cursor_registration_id')->nullable();
            $table->text('error_summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('registration_campaign_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 40);
            $table->string('recipient', 32);
            $table->string('status', 20)->default('queued');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason', 64)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique(['registration_id', 'event_type'], 'campaign_notifications_registration_event_unique');
            $table->index(['status', 'queued_at'], 'campaign_notifications_status_queued_idx');
        });

        Schema::create('community_allocation_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('period_id')->constrained('community_periods')->restrictOnDelete();
            $table->string('edition', 20)->default('reguler');
            $table->unsignedInteger('generation');
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('allocation_count')->default(0);
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['period_id', 'edition', 'generation'], 'community_snapshots_edition_generation_unique');
            $table->index(['period_id', 'edition', 'status'], 'community_snapshots_edition_status_idx');
        });

        Schema::table('registrations', function (Blueprint $table): void {
            $table->timestamp('kampung_eligibility_confirmed_at')->nullable();
            $table->string('kampung_declaration_version', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropColumn(['kampung_eligibility_confirmed_at', 'kampung_declaration_version']);
        });
        Schema::dropIfExists('community_allocation_snapshots');
        Schema::dropIfExists('registration_campaign_notifications');
        Schema::dropIfExists('registration_campaign_close_operations');
        Schema::dropIfExists('registration_campaign_states');
    }
};
