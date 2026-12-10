<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Master data departemen.
 *
 * Dipakai sebagai daftar acuan untuk dropdown di form aset, tiket, pengajuan,
 * checkout, dan berita acara. Kolom departemen di tabel lain tetap berupa teks
 * (bukan foreign key) agar data historis tidak rusak.
 */
class Department extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'code', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** Hanya departemen yang aktif (untuk dropdown pilihan). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Opsi dropdown: [nama => nama].
     *
     * Menggabungkan departemen aktif dari master dengan nilai yang sudah
     * terlanjur ada di tabel lain, supaya data lama tetap bisa dipilih walau
     * belum masuk master.
     */
    public static function options(bool $includeExisting = true): array
    {
        $fromMaster = static::query()
            ->active()
            ->ordered()
            ->pluck('name')
            ->all();

        if (!$includeExisting) {
            return array_combine($fromMaster, $fromMaster) ?: [];
        }

        $existing = [];

        // Nama yang sudah ada di master (aktif maupun nonaktif), dibandingkan
        // tanpa peduli huruf besar/kecil. Dipakai supaya nilai lama seperti
        // "Marketing" tidak muncul dua kali bersama "MARKETING".
        $knownUpper = static::query()
            ->pluck('name')
            ->mapWithKeys(fn (string $n) => [mb_strtoupper($n) => true])
            ->all();

        foreach ([
            ['assets', 'department'],
            ['tickets', 'reporter_department'],
            ['pengajuan_asets', 'requester_department'],
            ['checkouts', 'department'],
        ] as [$table, $column]) {
            if (!\Schema::hasTable($table) || !\Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach (\DB::table($table)->whereNotNull($column)->where($column, '!=', '')->distinct()->pluck($column) as $value) {
                $value = trim((string) $value);

                if ($value === '' || $value === '-' || preg_match('/^[0-9\W]+$/u', $value)) {
                    continue;
                }

                // Sudah terwakili di master -> lewati (hindari duplikat).
                if (isset($knownUpper[mb_strtoupper($value)])) {
                    continue;
                }

                $existing[$value] = true;
            }
        }

        $merged = array_unique(array_merge($fromMaster, array_keys($existing)));
        sort($merged);

        return array_combine($merged, $merged) ?: [];
    }

    /**
     * Berapa banyak data yang masih memakai nama departemen ini.
     * Dipakai untuk mencegah penghapusan departemen yang sedang dipakai.
     */
    public function isUsed(): int
    {
        $total = 0;

        foreach ([
            ['assets', 'department'],
            ['tickets', 'reporter_department'],
            ['pengajuan_asets', 'requester_department'],
            ['checkouts', 'department'],
            ['berita_acaras', 'party1_department'],
            ['berita_acaras', 'party2_department'],
        ] as [$table, $column]) {
            if (!\Schema::hasTable($table) || !\Schema::hasColumn($table, $column)) {
                continue;
            }

            $total += \DB::table($table)->where($column, $this->name)->count();
        }

        return $total;
    }

    /** Nama departemen yang dipakai sebagai nilai default. */
    public const DEFAULT_IT = 'INFORMATION & TECHNOLOGY';
}
