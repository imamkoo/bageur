<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_otp_codes', function (Blueprint $table) {
            $table->string('channel', 16)->default('otp')->after('phone_number');
            $table->string('poll_token_hash', 64)->nullable()->after('code_hash');
            $table->timestamp('confirmed_at')->nullable()->after('consumed_at');

            $table->index(['channel', 'phone_number']);
            $table->index('poll_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_otp_codes', function (Blueprint $table) {
            $table->dropIndex(['channel', 'phone_number']);
            $table->dropIndex(['poll_token_hash']);
            $table->dropColumn(['channel', 'poll_token_hash', 'confirmed_at']);
        });
    }
};
