<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    use HasFactory;

    /** Status yang dianggap sudah selesai (tidak dihitung overdue). */
    public const FINISHED_STATUSES = ['resolved', 'closed', 'cancelled'];

    protected $fillable = [
        'ticket_number',
        'reporter_name',
        'reporter_department',
        'contact_number',
        'location_id',
        'room',
        'room_notes',
        'asset_id',
        'asset_tag',
        'asset_name',
        'category',
        'subject',
        'description',
        'scheduled_date',
        'scheduled_time_slot',
        'due_date',
        'priority',
        'assigned_to',
        'assigned_to_name',
        'status',
        'acknowledged_at',
        'started_at',
        'resolved_at',
        'closed_at',
        'closing_note',
        'closing_attachments',
        'cancelled_at',
        'cancel_reason',
        'reschedule_reason',
        'resolution_notes',
        'pengajuan_aset_id',
        'dispose_aset_id',
        'berita_acara_id',
        'attachments',
        'it_attachments',
        'created_by',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'due_date' => 'date',
        'acknowledged_at' => 'datetime',
        'started_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
        'closing_attachments' => 'array',
        'cancelled_at' => 'datetime',
        'attachments' => 'array',
        'it_attachments' => 'array',
    ];

    /**
     * Jejak waktu direkam OTOMATIS dari perpindahan status, supaya tidak bisa
     * diketik/dikosongkan manual — inilah yang membuat data tiket layak diaudit.
     */
    protected static function booted(): void
    {
        static::saving(function (Ticket $ticket) {
            $status = $ticket->status;

            // Dikonfirmasi diterima IT (kalau belum pernah; aksi "Konfirmasi Terima" mengisi lebih awal)
            if (in_array($status, ['scheduled', 'in_progress', 'pending_sparepart', 'resolved', 'closed'], true)
                && !$ticket->acknowledged_at) {
                $ticket->acknowledged_at = now();
            }

            // Mulai dikerjakan
            if (in_array($status, ['in_progress', 'pending_sparepart'], true) && !$ticket->started_at) {
                $ticket->started_at = now();
            }

            // Selesai dikerjakan
            if (in_array($status, ['resolved', 'closed'], true) && !$ticket->resolved_at) {
                $ticket->resolved_at = now();
            }

            // Ditutup (closing) - waktu penutupan direkam otomatis
            if ($status === 'closed' && !$ticket->closed_at) {
                $ticket->closed_at = now();
            }

            // Dibatalkan (bukan dihapus)
            if ($status === 'cancelled' && !$ticket->cancelled_at) {
                $ticket->cancelled_at = now();
            }
        });
    }

    /** Selisih menit antara tiket dilaporkan dan dikonfirmasi IT (bukti PROTAP < 30 menit). */
    public function getResponseMinutesAttribute(): ?int
    {
        if (!$this->acknowledged_at) {
            return null;
        }

        $reported = $this->created_at ?? $this->acknowledged_at;

        return (int) $reported->diffInMinutes($this->acknowledged_at);
    }

    /** Durasi pengerjaan (menit) dari mulai dikerjakan sampai selesai. */
    public function getWorkMinutesAttribute(): ?int
    {
        if (!$this->started_at || !$this->resolved_at) {
            return null;
        }

        return (int) $this->started_at->diffInMinutes($this->resolved_at);
    }

    /** Total durasi layanan (menit) dari dilaporkan sampai selesai. */
    public function getTotalMinutesAttribute(): ?int
    {
        if (!$this->resolved_at || !$this->created_at) {
            return null;
        }

        return (int) $this->created_at->diffInMinutes($this->resolved_at);
    }

    /** Tepat waktu atau tidak (dibandingkan tanggal target SLA). */
    public function getSlaMetAttribute(): ?bool
    {
        if (!$this->resolved_at || !$this->due_date) {
            return null;
        }

        return $this->resolved_at->toDateString() <= $this->due_date->toDateString();
    }

    /**
     * Nomor tiket berikutnya.
     *
     * PENTING: dulu memakai COUNT(*) bulan berjalan — begitu ada tiket dihapus,
     * nomor berikutnya jadi duplikat dan melanggar UNIQUE(ticket_number).
     * Sekarang: ambil nomor TERBESAR bulan ini, lalu cari yang belum terpakai.
     */
    public static function generateTicketNumber(): string
    {
        $prefix = 'TCK/IT/' . date('Y') . '/' . date('m') . '/';

        $used = self::query()
            ->where('ticket_number', 'like', $prefix . '%')
            ->pluck('ticket_number')
            ->map(fn ($number) => (int) substr((string) $number, strlen($prefix)))
            ->all();

        $next = $used === [] ? 1 : (max($used) + 1);

        do {
            $candidate = $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (in_array((int) substr($candidate, strlen($prefix)), $used, true));

        return $candidate;
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function assignedToUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function pengajuanAset(): BelongsTo
    {
        return $this->belongsTo(PengajuanAset::class);
    }

    public function disposeAset(): BelongsTo
    {
        return $this->belongsTo(DisposeAset::class);
    }

    public function beritaAcara(): BelongsTo
    {
        return $this->belongsTo(BeritaAcara::class);
    }

    public function maintenanceLogs(): HasMany
    {
        return $this->hasMany(AssetMaintenanceLog::class);
    }
}
