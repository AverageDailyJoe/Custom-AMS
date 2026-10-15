<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'reschedule_count')) {
                $table->unsignedInteger('reschedule_count')->default(0)->after('reschedule_reason');
            }
            if (!Schema::hasColumn('tickets', 'sla_notified_at')) {
                $table->timestamp('sla_notified_at')->nullable()->after('response_due_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            foreach (['reschedule_count', 'sla_notified_at'] as $column) {
                if (Schema::hasColumn('tickets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
