<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BeritaAcara extends Model
{
    use HasFactory;
    protected $fillable = [
        'letter_number',
        'letter_date',
        'category',
        'title',
        'asset_id',
        'dispose_aset_id',
        'asset_tag',
        'asset_name',
        'quantity',
        'completeness',
        'assets_items',
        'party1_name',
        'party1_title',
        'party1_department',
        'party2_name',
        'party2_title',
        'party2_department',
        'approver_name',
        'approver_title',
        'description_points',
        'attachments',
        'created_by',
    ];

    protected $casts = [
        'letter_date' => 'date',
        'attachments' => 'array',
        'assets_items' => 'array',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function disposeAset(): BelongsTo
    {
        return $this->belongsTo(DisposeAset::class, 'dispose_aset_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Daftar unit aset yang tercatat di berita acara ini.
     *
     * Sumber utama: kolom JSON `assets_items`. Bila kosong (data lama sebelum
     * fitur multi-unit ada), pakai kolom tunggal asset_tag/asset_name/quantity/
     * completeness supaya dokumen lama tetap tampil benar.
     *
     * @return array<int, array{asset_tag:?string, asset_name:?string, quantity:?string, completeness:?string}>
     */
    public function assetItems(): array
    {
        $items = $this->assets_items ?? [];

        if (is_string($items)) {
            $items = json_decode($items, true) ?: [];
        }

        $clean = [];

        foreach ((array) $items as $row) {
            if (!is_array($row)) {
                continue;
            }

            $tag = trim((string) ($row['asset_tag'] ?? ''));
            $name = trim((string) ($row['asset_name'] ?? ''));

            if ($tag === '' && $name === '') {
                continue;
            }

            $clean[] = [
                'asset_tag' => $tag !== '' ? $tag : null,
                'asset_name' => $name !== '' ? $name : null,
                'quantity' => trim((string) ($row['quantity'] ?? '')) ?: '1 Unit',
                'completeness' => trim((string) ($row['completeness'] ?? '')) ?: null,
            ];
        }

        if ($clean !== []) {
            return $clean;
        }

        // Fallback data lama (satu unit).
        $tag = $this->asset_tag ?? $this->asset?->asset_tag;
        $name = $this->asset_name ?? $this->asset?->assetModel?->name;

        if (!$tag && !$name) {
            return [];
        }

        return [[
            'asset_tag' => $tag,
            'asset_name' => $name,
            'quantity' => $this->quantity ?: '1 Unit',
            'completeness' => $this->completeness,
        ]];
    }

    /** Total unit (untuk tabel & ringkasan). */
    public function totalUnits(): int
    {
        return count($this->assetItems());
    }

    public static function generateLetterNumber(): string
    {
        $year = date('Y');
        $month = date('m');
        $count = self::whereYear('created_at', $year)->whereMonth('created_at', $month)->count() + 1;
        $num = str_pad($count, 3, '0', STR_PAD_LEFT);

        return "BA/IT/{$year}/{$month}/{$num}";
    }
}
