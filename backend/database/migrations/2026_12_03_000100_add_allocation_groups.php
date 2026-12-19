<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allocation_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20);
            $table->string('canonical_key', 255)->unique();
            $table->string('display_name', 255);
            $table->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $table->string('education_level', 10)->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('allocation_groups')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('batches', function (Blueprint $table): void {
            $table->foreignId('allocation_group_id')->nullable()->after('id')
                ->constrained('allocation_groups')->nullOnDelete();
        });

        Schema::table('registrations', function (Blueprint $table): void {
            $table->foreignId('allocation_group_id')->nullable()->after('batch_id')
                ->constrained('allocation_groups')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('allocation_group_id');
        });

        Schema::table('batches', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('allocation_group_id');
        });

        Schema::dropIfExists('allocation_groups');
    }
};
