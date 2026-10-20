<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Default kolom users.role sebelumnya 'admin'. Itu berbahaya: setiap pembuatan
 * user yang tidak mengisi role secara eksplisit (registrasi Filament, OTP,
 * seeder, dsb) langsung menjadi admin. Default diganti 'user'; role admin harus
 * diberikan secara sengaja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('user')->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('admin')->change();
        });
    }
};
