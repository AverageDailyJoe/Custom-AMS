<?php

use App\Models\Ticket;
use App\Support\WorkingHours;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'response_due_at')) {
                $table->timestamp('response_due_at')->nullable()->after('acknowledged_at');
            }
        });

        // Backfill batas respons untuk tiket yang sudah ada:
        // = waktu laporan + 30 menit JAM KERJA (Senin-Jumat 09:00-17:00).
        $sla = (int) config('ams.response_sla_minutes', 30);

        Ticket::query()->whereNull('response_due_at')->get()->each(function (Ticket $ticket) use ($sla) {
            $ticket->response_due_at = WorkingHours::addMinutes($ticket->created_at ?? now(), $sla);
            $ticket->saveQuietly();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (Schema::hasColumn('tickets', 'response_due_at')) {
                $table->dropColumn('response_due_at');
            }
        });
    }
};
