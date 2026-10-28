<?php

use App\Models\Asset;
use App\Models\Location;
use App\Models\Ticket;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Normalisasi lokasi (15 Okt 2026, arahan user):
 * - Tambah `city`, `parent_id`, `type` pada locations.
 * - AREA = payung; 8 gudang kota menjadi lokasi sendiri (mengikuti data ruangan yang sudah ada).
 * - CREATIVE bukan lokasi (content creator = divisi Marketing, berada di BMS) -> asetnya pindah ke BMS.
 * - 2 aset AREA tanpa ruangan (dept DIGITAL MARKETING) juga di BMS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            if (!Schema::hasColumn('locations', 'city')) {
                $table->string('city')->nullable()->after('name');
            }
            if (!Schema::hasColumn('locations', 'type')) {
                $table->string('type')->nullable()->after('city');
            }
            if (!Schema::hasColumn('locations', 'parent_id')) {
                $table->foreignId('parent_id')->nullable()->after('type')
                    ->constrained('locations')->nullOnDelete();
            }
        });

        $area = Location::query()->where('name', 'AREA')->first();
        $bms = Location::query()->where('name', 'BMS')->first();
        $creative = Location::query()->where('name', 'CREATIVE')->first();

        // 1. Lengkapi kota & tipe lokasi induk
        Location::query()->where('name', 'HEAD OFFICE')->update(['city' => 'JAKARTA', 'type' => 'kantor']);
        Location::query()->where('name', 'FACTORY')->update(['city' => 'CIKARANG', 'type' => 'pabrik']);

        if ($bms) {
            $bms->update(['city' => 'JAKARTA', 'type' => 'gudang']);
        }

        if ($area) {
            $area->update(['type' => 'area']);
        }

        // 2. Buat lokasi gudang per kota di bawah AREA (nama mengikuti kolom `room` yang sudah ada)
        $cities = ['MEDAN', 'MAKASSAR', 'BANJARMASIN', 'PONTIANAK', 'PEKANBARU', 'PALEMBANG', 'DENPASAR', 'SURABAYA'];

        foreach ($cities as $city) {
            Location::query()->firstOrCreate(
                ['name' => 'GUDANG ' . $city],
                ['city' => $city, 'type' => 'gudang', 'parent_id' => $area?->id]
            );
        }

        // 3. Pindahkan 16 aset AREA ke gudang kotanya masing-masing (cocokkan lewat `room`)
        if ($area) {
            foreach ($cities as $city) {
                $target = Location::query()->where('name', 'GUDANG ' . $city)->first();

                if (!$target) {
                    continue;
                }

                Asset::query()
                    ->where('location_id', $area->id)
                    ->where('room', 'GUDANG ' . $city)
                    ->update(['location_id' => $target->id, 'updated_at' => now()]);
            }

            // 4. Sisa aset AREA (yang ruangannya bukan gudang, mis. DIGITAL MARKETING) ada di BMS
            if ($bms) {
                Asset::query()
                    ->where('location_id', $area->id)
                    ->update(['location_id' => $bms->id, 'updated_at' => now()]);
            }
        }

        // 5. CREATIVE = content creator (Marketing) yang berada di BMS -> asetnya pindah ke BMS
        if ($creative && $bms) {
            Asset::query()
                ->where('location_id', $creative->id)
                ->update(['location_id' => $bms->id, 'updated_at' => now()]);

            // Hapus lokasi CREATIVE hanya jika tidak ada tiket yang menunjuknya
            $masihDipakaiTiket = Ticket::query()->where('location_id', $creative->id)->exists();

            if (!$masihDipakaiTiket) {
                $creative->delete();
            }
        }
    }

    public function down(): void
    {
        // Kembalikan aset gudang & BMS ke AREA, dan BMS ke CREATIVE tidak bisa direkonstruksi
        // dengan pasti; down() hanya melepas kolomnya.
        Schema::table('locations', function (Blueprint $table) {
            foreach (['parent_id', 'type', 'city'] as $column) {
                if (Schema::hasColumn('locations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
