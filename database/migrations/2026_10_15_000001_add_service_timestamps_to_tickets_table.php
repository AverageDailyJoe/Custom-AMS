<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'acknowledged_at')) {
                $table->timestamp('acknowledged_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('tickets', 'started_at')) {
                $table->timestamp('started_at')->nullable()->after('acknowledged_at');
            }
            if (!Schema::hasColumn('tickets', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('resolved_at');
            }
            if (!Schema::hasColumn('tickets', 'cancel_reason')) {
                $table->text('cancel_reason')->nullable()->after('cancelled_at');
            }
        });

        // Tambahkan status 'cancelled' ke check constraint (PostgreSQL).
        // Tanpa ini, tiket tidak bisa "dibatalkan" — hanya bisa dihapus (jejak audit hilang).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_status_check;');
            DB::statement(
                "ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status::text IN "
                . "('open','scheduled','in_progress','pending_sparepart','rescheduled','resolved','closed','cancelled'));"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_status_check;');
            DB::statement(
                "ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status::text IN "
                . "('open','scheduled','in_progress','pending_sparepart','rescheduled','resolved','closed'));"
            );
        }

        Schema::table('tickets', function (Blueprint $table) {
            foreach (['acknowledged_at', 'started_at', 'cancelled_at', 'cancel_reason'] as $column) {
                if (Schema::hasColumn('tickets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
