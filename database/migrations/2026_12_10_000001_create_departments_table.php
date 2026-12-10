<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master data DEPARTEMEN.
     *
     * Sebelumnya departemen hanya teks bebas di 6 kolom (assets.department,
     * tickets.reporter_department, pengajuan_asets.requester_department,
     * checkouts.department, berita_acaras.party1_department / party2_department).
     * Akibatnya data jadi tidak konsisten: "Marketing" vs "MARKETING", ada "-",
     * bahkan nama orang dan jabatan ikut masuk.
     *
     * Tabel ini menjadi daftar acuan resmi. Kolom lama SENGAJA tidak dijadikan
     * foreign key supaya data historis tidak rusak; nilai lama tetap tampil,
     * dan bisa dirapikan bertahap.
     */
    public function up(): void
    {
        if (!Schema::hasTable('departments')) {
            Schema::create('departments', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->string('code', 20)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        $this->seedFromExistingData();
    }

    /**
     * Ambil semua nilai departemen yang sudah ada di database, normalisasi,
     * lalu masukkan ke tabel master. Aman dijalankan di database kosong
     * (tidak menghasilkan apa pun).
     */
    private function seedFromExistingData(): void
    {
        $sources = [
            ['assets', 'department'],
            ['tickets', 'reporter_department'],
            ['pengajuan_asets', 'requester_department'],
            ['checkouts', 'department'],
            ['berita_acaras', 'party1_department'],
            ['berita_acaras', 'party2_department'],
        ];

        $names = [];

        foreach ($sources as [$table, $column]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }

            $values = DB::table($table)
                ->whereNotNull($column)
                ->where($column, '!=', '')
                ->distinct()
                ->pluck($column);

            foreach ($values as $raw) {
                $name = $this->normalize((string) $raw);

                if ($name === '') {
                    continue;
                }

                $names[$name] = true;
            }
        }

        // Urutkan agar tampilan awal rapi (alfabetis).
        $names = array_keys($names);
        sort($names);

        $order = 0;

        foreach ($names as $name) {
            DB::table('departments')->insertOrIgnore([
                'name' => $name,
                'is_active' => true,
                'sort_order' => $order++,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Rapikan nilai departemen:
     *  - buang spasi berlebih & tanda baca pengganggu
     *  - buang nilai yang jelas bukan departemen ("-", "N/A", angka saja)
     *  - samakan huruf besar supaya "Marketing" dan "MARKETING" jadi satu
     */
    private function normalize(string $raw): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $raw));

        if ($value === '' || $value === '-' || $value === '—') {
            return '';
        }

        // Bukan departemen: hanya angka / hanya tanda baca.
        if (preg_match('/^[0-9\W]+$/u', $value)) {
            return '';
        }

        if (in_array(strtoupper($value), ['N/A', 'NA', 'NONE', 'NULL'], true)) {
            return '';
        }

        return mb_strtoupper($value);
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
