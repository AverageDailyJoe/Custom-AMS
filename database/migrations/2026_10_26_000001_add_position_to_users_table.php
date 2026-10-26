<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jabatan staf IT (pemberi/penerima pada form serah terima & pengembalian).
 * Sebelumnya jabatan hanya di-hardcode "STAFF IT" di area tanda tangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'position')) {
                $table->string('position')->nullable()->after('role');
            }
        });

        // Isi awal untuk akun admin/staf IT yang sudah ada.
        DB::table('users')
            ->whereIn('role', ['admin', 'it_staff'])
            ->whereNull('position')
            ->update(['position' => 'Staff IT']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'position')) {
                $table->dropColumn('position');
            }
        });
    }
};
