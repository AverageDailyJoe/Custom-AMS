<?php

namespace App\Models;

use App\Support\WorkingHours;
use Carbon\Carbon;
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
        'response_due_at',
        'started_at',
        'resolved_at',
        'closed_at',
        'closing_note',
        'closing_attachments',
        'cancelled_at',
        'cancel_reason',
        'reschedule_reason',
        'reschedule_count',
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
        'response_due_at' => 'datetime',
        'sla_notified_at' => 'datetime',
        'reschedule_count' => 'integer',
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
        // Batas respons (SLA resmi: konfirmasi < 30 menit JAM KERJA) dihitung otomatis
        // dari waktu laporan. Laporan di luar jam kerja mulai dihitung pada jam kerja berikutnya.
        static::creating(function (Ticket $ticket) {
            if (!$ticket->response_due_at) {
                $ticket->response_due_at = WorkingHours::addMinutes(
                    $ticket->created_at ?? now(),
                    (int) config('ams.response_sla_minutes', 30)
                );
            }
        });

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

    /** Batas respons tiket (fallback hitung sendiri kalau kolomnya kosong). */
    public function getResponseDeadlineAttribute(): ?Carbon
    {
        if ($this->response_due_at) {
            return $this->response_due_at;
        }

        if (!$this->created_at) {
            return null;
        }

        return WorkingHours::addMinutes($this->created_at, (int) config('ams.response_sla_minutes', 30));
    }

    /** SLA RESMI: menit JAM KERJA dari laporan sampai dikonfirmasi IT (target <= 30). */
    public function getResponseMinutesAttribute(): ?int
    {
        if (!$this->acknowledged_at || !$this->created_at) {
            return null;
        }

        return WorkingHours::minutesBetween($this->created_at, $this->acknowledged_at);
    }

    /** SLA respons terpenuhi? null = belum dikonfirmasi. */
    public function getResponseSlaMetAttribute(): ?bool
    {
        if (!$this->acknowledged_at) {
            return null;
        }

        $deadline = $this->response_deadline;

        return $deadline ? $this->acknowledged_at->lessThanOrEqualTo($deadline) : null;
    }

    /** Belum dikonfirmasi dan sudah lewat batas respons (pelanggaran SLA). */
    public function getResponseOverdueAttribute(): bool
    {
        if ($this->acknowledged_at || in_array($this->status, self::FINISHED_STATUSES, true)) {
            return false;
        }

        $deadline = $this->response_deadline;

        return $deadline ? now()->greaterThan($deadline) : false;
    }

    /** Umur tiket dalam menit JAM KERJA (sampai selesai, atau sampai sekarang). */
    public function getAgeWorkingMinutesAttribute(): ?int
    {
        if (!$this->created_at) {
            return null;
        }

        return WorkingHours::minutesBetween($this->created_at, $this->resolved_at ?? now());
    }

    /** Umur tiket dalam jam kerja (dibulatkan 1 desimal). */
    public function getAgeWorkingHoursAttribute(): float
    {
        return round(($this->age_working_minutes ?? 0) / 60, 1);
    }

    /** Tingkat "menggantung": ok / warning / danger (alarm internal, bukan SLA). */
    public function getStaleLevelAttribute(): string
    {
        if (in_array($this->status, self::FINISHED_STATUSES, true)) {
            return 'ok';
        }

        $minutes = $this->age_working_minutes ?? 0;
        $danger = ((int) config('ams.stale_danger_hours', 24)) * 60;
        $warning = ((int) config('ams.stale_warning_hours', 8)) * 60;

        if ($minutes >= $danger) {
            return 'danger';
        }

        if ($minutes >= $warning) {
            return 'warning';
        }

        return 'ok';
    }

    /** Durasi pengerjaan (menit JAM KERJA) dari mulai dikerjakan sampai selesai. */
    public function getWorkMinutesAttribute(): ?int
    {
        if (!$this->started_at || !$this->resolved_at) {
            return null;
        }

        return WorkingHours::minutesBetween($this->started_at, $this->resolved_at);
    }

    /** Total durasi layanan (menit JAM KERJA) dari dilaporkan sampai selesai. */
    public function getTotalMinutesAttribute(): ?int
    {
        if (!$this->resolved_at || !$this->created_at) {
            return null;
        }

        return WorkingHours::minutesBetween($this->created_at, $this->resolved_at);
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
