<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PERBAIKAN PENTING (PostgreSQL):
 * Skema bawaan Laravel membuat kolom `notifications.data` bertipe TEXT.
 * Filament (DatabaseNotifications) memfilter dengan operator JSON `data->>'format'`,
 * dan di PostgreSQL operator `->>` hanya berlaku untuk kolom JSON/JSONB —
 * akibatnya setiap Livewire request yang membaca notifikasi gagal dengan
 * "operator does not exist: text ->> unknown" (HTTP 500).
 *
 * Solusi: ubah kolom menjadi JSONB.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql' && Schema::hasTable('notifications')) {
            DB::statement('ALTER TABLE notifications ALTER COLUMN data TYPE jsonb USING data::jsonb');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql' && Schema::hasTable('notifications')) {
            DB::statement('ALTER TABLE notifications ALTER COLUMN data TYPE text USING data::text');
        }
    }
};
