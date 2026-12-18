<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_complaints', function (Blueprint $table) {
            $table->timestamp('handled_at')->nullable()->after('message')->index();
        });
    }

    public function down(): void
    {
        Schema::table('support_complaints', function (Blueprint $table) {
            $table->dropIndex(['handled_at']);
            $table->dropColumn('handled_at');
        });
    }
};
