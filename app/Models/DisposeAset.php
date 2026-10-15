<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisposeAset extends Model
{
    use HasFactory;
    protected $fillable = [
        'disposal_number',
        'disposal_date',
        'asset_id',
        'asset_tag',
        'asset_name',
        'disposal_reason',
        'disposal_type',
        'status',
        'estimated_salvage_value',
        'buyer_name',
        'buyer_contact',
        'buyer_address',
        'selling_price',
        'berita_acara_id',
        'created_by_name',
        'spv_name',
        'manager_name',
        'ga_recipient_name',
        'attachments',
        'created_by',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::saved(function (DisposeAset $disposeAset) {
            if (!$disposeAset->asset_id) return;

            $asset = Asset::find($disposeAset->asset_id);
            if (!$asset) return;

            $disposedStatuses = ['approved', 'transferred_to_ga', 'completed'];

            if (in_array($disposeAset->status, $disposedStatuses)) {
                $asset->status = 'disposed';
                $asset->primary_user = null;
                $asset->secondary_user = null;
                $asset->save();

                // Close any active checkouts
                $asset->checkouts()->whereNull('checked_in_at')->update([
                    'checked_in_at' => now(),
                    'checkin_notes' => "Automatic checkin due to IT Asset Disposal ({$disposeAset->disposal_number})",
                ]);
            } elseif ($disposeAset->status === 'pending' && $asset->status === 'disposed') {
                // JANGAN kembalikan ke 'in_stock' ("Tersedia") secara otomatis.
                // Unit yang sudah diajukan disposal hampir pasti tidak ada / tidak layak pakai,
                // dan 'in_stock' akan membuatnya muncul lagi sebagai aset siap checkout.
                // 'in_repair' dipakai sebagai status netral yang tidak dihitung sebagai Tersedia.
                $asset->status = 'in_repair';
                $asset->save();
            }
        });
    }

    protected $casts = [
        'disposal_date' => 'date',
        'estimated_salvage_value' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'attachments' => 'array',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function beritaAcara(): BelongsTo
    {
        return $this->belongsTo(BeritaAcara::class, 'berita_acara_id');
    }

    public function beritaAcaras(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BeritaAcara::class, 'dispose_aset_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateDisposalNumber(): string
    {
        $prefix = 'DISP/IT/' . date('Y') . '/' . date('m') . '/';

        // Dulu memakai COUNT(*) â€” nomor bisa duplikat setelah ada record dihapus
        // (disposal_number UNIQUE). Sekarang ambil nomor terbesar + cari yang kosong.
        $used = self::query()
            ->where('disposal_number', 'like', $prefix . '%')
            ->pluck('disposal_number')
            ->filter()
            ->map(fn ($number) => (int) preg_replace('/\D/', '', substr((string) $number, strlen($prefix))))
            ->all();

        $next = $used === [] ? 1 : (max($used) + 1);

        do {
            $candidate = $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (in_array((int) substr($candidate, strlen($prefix)), $used, true));

        return $candidate;
    }
}
