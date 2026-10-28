<?php

use App\Models\Location;
use Illuminate\Database\Migrations\Migration;

/**
 * Koreksi metadata lokasi: migrasi 000007 gagal mengisi city/type/parent_id karena
 * Location::$fillable belum memuat kolom tersebut (mass assignment dibuang diam-diam).
 * Migrasi ini memakai query builder (tidak terpengaruh $fillable).
 */
return new class extends Migration
{
    private const CITIES = ['MEDAN', 'MAKASSAR', 'BANJARMASIN', 'PONTIANAK', 'PEKANBARU', 'PALEMBANG', 'DENPASAR', 'SURABAYA'];

    public function up(): void
    {
        Location::query()->where('name', 'HEAD OFFICE')->update(['city' => 'JAKARTA', 'type' => 'kantor']);
        Location::query()->where('name', 'FACTORY')->update(['city' => 'CIKARANG', 'type' => 'pabrik']);
        Location::query()->where('name', 'BMS')->update(['city' => 'JAKARTA', 'type' => 'gudang']);
        Location::query()->where('name', 'AREA')->update(['type' => 'area']);

        $areaId = Location::query()->where('name', 'AREA')->value('id');

        foreach (self::CITIES as $city) {
            Location::query()
                ->where('name', 'GUDANG ' . $city)
                ->update(['city' => $city, 'type' => 'gudang', 'parent_id' => $areaId]);
        }
    }

    public function down(): void
    {
        // Tidak ada perubahan struktur; tidak perlu rollback data.
    }
};
