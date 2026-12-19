<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penyelaras skema campaign ke bentuk kanon — versi konservatif & fully idempotent.
 *
 * Hanya MENAMBAH kolom/index/unique yang dibutuhkan kode kanon bila belum ada
 * (guard hasColumn / hasIndex). Tidak menghapus index/unik yang sudah ada:
 * MySQL menolak drop index yang menjadi pendukung foreign key, dan kode tidak
 * bergantung pada penamaan index. Migrasi aman dijalankan ulang (no-op penuh
 * bila semua target sudah terpenuhi).
 */
return new class extends Migration
{
    public function up(): void
    {
        $closeOps = 'registration_campaign_close_operations';
        Schema::table($closeOps, function (Blueprint $table) use ($closeOps): void {
            if (! Schema::hasColumn($closeOps, 'triggered_by')) {
                $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasIndex($closeOps, 'reg_campaign_close_ops_status_idx')) {
                // Bila index nama lama masih ada, tidak di-drop (bisa dipakai FK);
                // hanya pastikan index kanon ada bila belum.
                $table->index('status', 'reg_campaign_close_ops_status_idx');
            }
        });

        $notifications = 'registration_campaign_notifications';
        Schema::table($notifications, function (Blueprint $table) use ($notifications): void {
            if (! Schema::hasColumn($notifications, 'operation_id')) {
                $table->foreignId('operation_id')->nullable()->constrained('registration_campaign_close_operations')->cascadeOnDelete();
            }
            if (! Schema::hasColumn($notifications, 'phone_number')) {
                $table->string('phone_number', 32)->nullable();
            }
            if (! Schema::hasColumn($notifications, 'message_payload')) {
                $table->json('message_payload')->nullable();
            }
            if (! Schema::hasColumn($notifications, 'recipient')) {
                $table->string('recipient', 32)->nullable();
            }
            if (! Schema::hasColumn($notifications, 'event_type')) {
                $table->string('event_type', 40);
            }
            // Selaraskan nullability/default bila kolom sudah ada (tidak menyentuh index/FK).
            $table->string('recipient')->nullable()->change();
            $table->string('event_type')->default('payment_canceled')->change();
            // Index/unik kanon yang dibutuhkan kode (idempotency, antrean) — dibuat bila belum ada.
            if (! Schema::hasIndex($notifications, 'reg_camp_notif_op_reg_uq')
                && Schema::hasColumn($notifications, 'operation_id')
                && Schema::hasColumn($notifications, 'registration_id')) {
                $table->unique(['operation_id', 'registration_id'], 'reg_camp_notif_op_reg_uq');
            }
            if (! Schema::hasIndex($notifications, 'reg_camp_notif_reg_event_uq')
                && Schema::hasColumn($notifications, 'registration_id')
                && Schema::hasColumn($notifications, 'event_type')) {
                $table->unique(['registration_id', 'event_type'], 'reg_camp_notif_reg_event_uq');
            }
            if (! Schema::hasIndex($notifications, 'reg_camp_notif_status_queued_idx')
                && Schema::hasColumn($notifications, 'status')
                && Schema::hasColumn($notifications, 'queued_at')) {
                $table->index(['status', 'queued_at'], 'reg_camp_notif_status_queued_idx');
            }
        });

        $states = 'registration_campaign_states';
        Schema::table($states, function (Blueprint $table) use ($states): void {
            if (! Schema::hasIndex($states, 'reg_campaign_states_key_uq') && Schema::hasColumn($states, 'key')) {
                $table->unique('key', 'reg_campaign_states_key_uq');
            }
        });
    }

    public function down(): void {}
};
