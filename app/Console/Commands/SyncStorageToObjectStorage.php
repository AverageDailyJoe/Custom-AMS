<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Menyalin lampiran dari disk lokal ke object storage (S3 / Cloudflare R2).
 *
 * Dipakai saat migrasi ke serverless: file di storage/app/public harus ikut
 * pindah ke bucket karena disk container bersifat ephemeral.
 *
 *   php artisan ams:storage-sync --dry-run     # lihat rencana (default)
 *   php artisan ams:storage-sync               # benar-benar menyalin
 *   php artisan ams:storage-sync --force       # timpa file yang sudah ada
 *
 * Aman diulang: file yang sudah ada di tujuan dilewati kecuali --force.
 */
class SyncStorageToObjectStorage extends Command
{
    protected $signature = 'ams:storage-sync
                            {--from=public : Disk sumber (lokal)}
                            {--to=s3 : Disk tujuan (object storage)}
                            {--prefix= : Hanya file dengan awalan ini, mis. "asset-documents/"}
                            {--force : Timpa file yang sudah ada di tujuan}
                            {--dry-run : Hanya tampilkan rencana, tidak menyalin}';

    protected $description = 'Salin lampiran dari disk lokal ke object storage (S3/R2) untuk migrasi serverless';

    public function handle(): int
    {
        $fromName = (string) $this->option('from');
        $toName = (string) $this->option('to');
        $prefix = (string) $this->option('prefix');
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        if (! in_array($fromName, array_keys(config('filesystems.disks', [])), true)) {
            $this->error("Disk sumber '{$fromName}' tidak dikenal.");

            return self::FAILURE;
        }

        if (! in_array($toName, array_keys(config('filesystems.disks', [])), true)) {
            $this->error("Disk tujuan '{$toName}' tidak dikenal.");

            return self::FAILURE;
        }

        if ($fromName === $toName) {
            $this->error('Disk sumber dan tujuan tidak boleh sama.');

            return self::FAILURE;
        }

        $from = Storage::disk($fromName);
        $to = Storage::disk($toName);

        $this->info("Sumber : {$fromName} (".$this->describeDisk($fromName).')');
        $this->info("Tujuan : {$toName} (".$this->describeDisk($toName).')');

        if ($dryRun) {
            $this->warn('MODE DRY-RUN: tidak ada file yang disalin.');
        }

        // --- kumpulkan daftar file -------------------------------------------
        $files = $from->allFiles($prefix ?: '');

        // Jangan ikutkan dotfile (.gitignore) dan file sementara
        $files = array_values(array_filter($files, function (string $path): bool {
            foreach (explode('/', $path) as $segment) {
                if ($segment !== '' && str_starts_with($segment, '.')) {
                    return false;
                }
            }

            return true;
        }));

        if ($files === []) {
            $this->warn('Tidak ada file untuk disalin.');

            return self::SUCCESS;
        }

        $this->info('File ditemukan: '.count($files));

        // --- salin ------------------------------------------------------------
        $copied = 0;
        $skipped = 0;
        $failed = 0;
        $bytes = 0;

        $bar = $this->output->createProgressBar(count($files));
        $bar->start();

        foreach ($files as $path) {
            try {
                // Mode dry-run TIDAK boleh menyentuh disk tujuan sama sekali:
                // disk s3 mungkin belum punya kredensial, dan exists() akan
                // melempar exception yang menyesatkan.
                if ($dryRun) {
                    $copied++;
                    $bytes += (int) $from->size($path);
                    $bar->advance();

                    continue;
                }

                if (! $force && $to->exists($path)) {
                    $skipped++;
                    $bar->advance();

                    continue;
                }

                $stream = $from->readStream($path);

                if ($stream === null) {
                    $this->newLine();
                    $this->error("Gagal membaca: {$path}");
                    $failed++;
                    $bar->advance();

                    continue;
                }

                $to->writeStream($path, $stream, ['visibility' => 'public']);

                if (is_resource($stream)) {
                    fclose($stream);
                }

                $copied++;
                $bytes += (int) $from->size($path);
            } catch (Throwable $e) {
                $this->newLine();
                $this->error("Gagal: {$path} — {$e->getMessage()}");
                $failed++;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        // --- ringkasan --------------------------------------------------------
        $this->table(
            ['Status', 'Jumlah'],
            [
                [$dryRun ? 'Akan disalin' : 'Disalin', $copied],
                ['Dilewati (sudah ada)', $skipped],
                ['Gagal', $failed],
                ['Total file', count($files)],
                ['Total ukuran', $this->humanBytes($bytes)],
            ]
        );

        if ($failed > 0) {
            $this->error("Ada {$failed} file gagal. Jalankan ulang perintah ini untuk mencoba lagi.");

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->info('Dry-run selesai. Jalankan tanpa --dry-run untuk menyalin.');
            $this->line('Catatan: disk tujuan tidak disentuh pada mode ini, jadi');
            $this->line('         keberadaan file di tujuan belum diperiksa.');
        } else {
            $this->info('Selesai.');
        }

        // --- verifikasi cepat -------------------------------------------------
        if (! $dryRun) {
            $missing = 0;

            foreach ($files as $path) {
                if (! $to->exists($path)) {
                    $missing++;
                }
            }

            if ($missing === 0) {
                $this->info('Verifikasi: semua '.count($files).' file ada di tujuan.');
            } else {
                $this->error("Verifikasi: {$missing} file TIDAK ditemukan di tujuan.");
            }
        }

        return self::SUCCESS;
    }

    private function describeDisk(string $name): string
    {
        $cfg = (array) config("filesystems.disks.{$name}", []);

        return match ($cfg['driver'] ?? 'unknown') {
            'local' => (string) ($cfg['root'] ?? '-'),
            's3' => 'bucket='.($cfg['bucket'] ?? '-').' endpoint='.($cfg['endpoint'] ?? 'aws'),
            default => (string) ($cfg['driver'] ?? '-'),
        };
    }

    private function humanBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2).' '.$units[$i];
    }
}
