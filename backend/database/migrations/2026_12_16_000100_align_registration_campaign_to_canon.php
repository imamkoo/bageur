<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registration_campaign_close_operations', function (Blueprint $table): void {
            if (! Schema::hasColumn('registration_campaign_close_operations', 'triggered_by')) {
                $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            }
            $table->dropIndex('registration_campaign_close_operations_status_index');
            $table->index('status', 'reg_campaign_close_ops_status_idx');
        });
        Schema::table('registration_campaign_notifications', function (Blueprint $table): void {
            if (! Schema::hasColumn('registration_campaign_notifications', 'operation_id')) {
                $table->foreignId('operation_id')->nullable()->constrained('registration_campaign_close_operations')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('registration_campaign_notifications', 'phone_number')) {
                $table->string('phone_number', 32)->nullable();
            }
            if (! Schema::hasColumn('registration_campaign_notifications', 'message_payload')) {
                $table->json('message_payload')->nullable();
            }
            $table->string('recipient')->nullable()->change();
            $table->string('event_type')->default('payment_canceled')->change();
            $table->dropUnique('campaign_notifications_registration_event_unique');
            $table->dropIndex('campaign_notifications_status_queued_idx');
            $table->unique(['operation_id', 'registration_id'], 'reg_camp_notif_op_reg_uq');
            $table->unique(['registration_id', 'event_type'], 'reg_camp_notif_reg_event_uq');
            $table->index(['status', 'queued_at'], 'reg_camp_notif_status_queued_idx');
        });
        Schema::table('registration_campaign_states', function (Blueprint $table): void {
            $table->dropUnique('registration_campaign_states_key_unique');
            $table->unique('key', 'reg_campaign_states_key_uq');
        });
    }

    public function down(): void {}
};
