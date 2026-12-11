<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Berita Acara sebelumnya hanya bisa mencatat SATU unit aset (kolom
     * asset_id/asset_tag/asset_name/quantity/completeness).
     *
     * Untuk mutasi beberapa unit sekaligus (mis. 2 unit laptop), ditambahkan
     * kolom JSON `assets_items` berisi daftar unit:
     *   [{asset_id, asset_tag, asset_name, quantity, completeness}, ...]
     *
     * Kolom lama TIDAK dihapus supaya data historis tetap utuh; PDF memakai
     * assets_items bila ada, dan jatuh ke kolom lama bila kosong.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('berita_acaras', 'assets_items')) {
            Schema::table('berita_acaras', function (Blueprint $table) {
                $table->json('assets_items')->nullable()->after('completeness');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('berita_acaras', 'assets_items')) {
            Schema::table('berita_acaras', function (Blueprint $table) {
                $table->dropColumn('assets_items');
            });
        }
    }
};
