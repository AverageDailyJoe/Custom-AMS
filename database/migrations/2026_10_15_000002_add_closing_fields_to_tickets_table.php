<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('resolved_at');
            }
            if (!Schema::hasColumn('tickets', 'closing_note')) {
                $table->text('closing_note')->nullable()->after('resolution_notes');
            }
            if (!Schema::hasColumn('tickets', 'closing_attachments')) {
                $table->json('closing_attachments')->nullable()->after('closing_note');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            foreach (['closed_at', 'closing_note', 'closing_attachments'] as $column) {
                if (Schema::hasColumn('tickets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
