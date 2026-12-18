<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_complaints', function (Blueprint $table) {
            $table->id();

            // Identitas pelapor (form pengaduan publik)
            $table->string('name', 100);
            $table->string('email');
            $table->string('category', 20); // registration | payment | data | other
            $table->string('registration_code', 60)->nullable();
            $table->text('message'); // Deskripsi masalah

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_complaints');
    }
};
