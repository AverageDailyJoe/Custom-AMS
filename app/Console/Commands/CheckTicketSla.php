<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Models\User;
use App\Support\WorkingHours;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;

/**
 * Pengingat SLA: memberi tahu staf IT saat tiket belum dikonfirmasi
 * mendekati / melewati batas respons (SLA resmi = 30 menit JAM KERJA).
 *
 * Dijadwalkan di routes/console.php (setiap 5 menit) dan dijalankan cron.
 */
class CheckTicketSla extends Command
{
    protected $signature = 'ams:check-ticket-sla
                            {--warn-before=10 : Menit sebelum batas respons untuk mulai memberi peringatan}
                            {--repeat-after=120 : Kirim ulang peringatan untuk tiket yang sama setelah N menit}';

    protected $description = 'Kirim notifikasi ke staf IT untuk tiket yang hampir/melewati batas respons SLA (30 menit jam kerja)';

    public function handle(): int
    {
        $warnBefore = (int) $this->option('warn-before');
        $repeatAfter = (int) $this->option('repeat-after');

        $tickets = Ticket::query()
            ->whereNull('acknowledged_at')
            ->whereNotIn('status', ['resolved', 'closed', 'cancelled'])
            ->whereNotNull('response_due_at')
            ->get()
            ->filter(function (Ticket $ticket) use ($warnBefore, $repeatAfter) {
                $due = $ticket->response_due_at;

                if (!$due) {
                    return false;
                }

                // Belum mendekati batas -> belum perlu diberi tahu.
                if ($due->greaterThan(now()->addMinutes($warnBefore))) {
                    return false;
                }

                // Baru saja diberi tahu -> jangan spam.
                if ($ticket->sla_notified_at && $ticket->sla_notified_at->greaterThan(now()->subMinutes($repeatAfter))) {
                    return false;
                }

                return true;
            });

        if ($tickets->isEmpty()) {
            $this->info('Tidak ada tiket yang mendekati / melewati batas respons.');

            return self::SUCCESS;
        }

        $recipients = User::query()->where('role', 'admin')->get();

        if ($recipients->isEmpty()) {
            $recipients = User::query()->get();
        }

        if ($recipients->isEmpty()) {
            $this->error('Tidak ada user penerima notifikasi.');

            return self::FAILURE;
        }

        foreach ($tickets as $ticket) {
            $late = now()->greaterThan($ticket->response_due_at);
            $lateMinutes = $late
                ? WorkingHours::minutesBetween($ticket->response_due_at, now())
                : 0;

            $body = sprintf(
                '%s | Lapor %s | Batas respons %s | Pelapor: %s | %s',
                $late ? "LEWAT {$lateMinutes} menit kerja" : 'Batas respons tinggal sedikit lagi',
                $ticket->created_at?->format('d M H:i') ?? '-',
                $ticket->response_due_at?->format('d M H:i') ?? '-',
                $ticket->reporter_name,
                $ticket->subject
            );

            $notification = Notification::make()
                ->title(($late ? 'SLA TERLAMBAT: ' : 'SLA hampir lewat: ') . $ticket->ticket_number)
                ->body($body)
                ->icon($late ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-clock')
                ->iconColor($late ? 'danger' : 'warning');

            // PENTING: Filament\Notifications\DatabaseNotification implements ShouldQueue,
            // sehingga sendToDatabase() hanya MENARUH di antrean (tabel jobs) dan tidak akan
            // pernah terkirim selama tidak ada queue worker di server.
            // notifyNow() mengirim langsung ke tabel notifications.
            $databaseNotification = $notification->toDatabase();

            foreach ($recipients as $recipient) {
                $recipient->notifyNow($databaseNotification);
            }

            $ticket->forceFill(['sla_notified_at' => now()])->saveQuietly();

            $this->warn(($late ? 'TERLAMBAT: ' : 'PERINGATAN: ') . $ticket->ticket_number . ' (' . $body . ')');
        }

        $this->info("Notifikasi dikirim untuk {$tickets->count()} tiket ke {$recipients->count()} staf IT.");

        return self::SUCCESS;
    }
}
