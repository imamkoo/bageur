<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_allocations', function (Blueprint $table): void {
            $table->string('edition', 20)->default('reguler')->after('period_id')->index();
            $table->unsignedInteger('generation')->default(1)->after('edition')->index();
            $table->unsignedBigInteger('snapshot_id')->nullable()->after('generation')->index();
        });
    }

    public function down(): void
    {
        Schema::table('community_allocations', function (Blueprint $table): void {
            $table->dropColumn(['snapshot_id', 'edition', 'generation']);
        });
    }
};
