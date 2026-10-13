<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Checkout;
use App\Models\Location;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportAssetsCsv extends Command
{
    protected $signature = 'ams:import-csv
                            {file : Path ke file CSV/TSV master data asset}
                            {--apply : Benar-benar menulis ke database (default hanya dry-run)}
                            {--only-new : Hanya buat asset baru; asset yang sudah ada dilewati}
                            {--no-status : Jangan ubah status asset yang sudah ada}';

    protected $description = 'Sinkronisasi master data asset dari CSV/TSV ke PostgreSQL (default DRY-RUN, pakai --apply untuk menulis)';

    /**
     * Pemetaan kolom "Status" di file master -> enum status aplikasi.
     * Nilai di luar daftar ini DITOLAK (fail-closed): asset tidak diubah dan dilaporkan,
     * supaya data yang tidak dikenal tidak pernah diam-diam menjadi "Tersedia".
     */
    private const STATUS_MAP = [
        'AKTIF' => 'checked_out',
        'SPARE' => 'in_stock',
        'PERBAIKAN' => 'in_repair',
        'RUSAK' => 'in_repair',
        'DISPOSED' => 'disposed',
    ];

    /** Pemetaan kolom "Kondisi" -> enum kondisi di form aplikasi (bagus/rusak/maintenance). */
    private const CONDITION_MAP = [
        'BAGUS' => 'bagus',
        'KURANG OPTIMAL' => 'maintenance',
        'MATI TOTAL' => 'rusak',
        'RUSAK' => 'rusak',
        'RUSAK BERAT' => 'rusak',
        'CASING RUSAK' => 'rusak',
        'TIDAK DISPLAY' => 'rusak',
        'TIDAK DIKETAHUI' => 'rusak',
    ];

    /** Kolom "Catatan" yang menandakan unit sudah dibuang/dijual meski statusnya RUSAK. */
    private const DISPOSAL_NOTE_PATTERN = '/SCARP|DIJUAL|JUAL|PENGHAPUSAN|HILANG|LELANG/';

    private array $stat = [
        'baris_dibaca' => 0,
        'tanpa_tag' => 0,
        'dibuat' => 0,
        'diubah' => 0,
        'status_diubah' => 0,
        'checkout_dibuat' => 0,
        'skip_checkout_terbuka' => 0,
        'skip_only_new' => 0,
        'tanpa_perubahan' => 0,
        'nilai_lama_dipertahankan' => 0,
    ];

    /** @var array<int, string> */
    private array $warnings = [];

    /** @var array<int, string> */
    private array $notes = [];

    /** @var array<int, array<string, string>> */
    private array $preview = [];

    public function handle(): int
    {
        $filePath = (string) $this->argument('file');

        if (!is_file($filePath)) {
            $this->error("File tidak ditemukan: {$filePath}");

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $onlyNew = (bool) $this->option('only-new');
        $noStatus = (bool) $this->option('no-status');

        $this->newLine();
        if ($apply) {
            $this->line('  <fg=white;bg=red;options=bold> MODE APPLY </> perubahan AKAN ditulis ke database.');
        } else {
            $this->line('  <fg=black;bg=yellow;options=bold> MODE DRY-RUN </> tidak ada perubahan. Tambahkan --apply untuk menulis.');
        }
        $this->newLine();

        $content = file_get_contents($filePath);
        $firstLine = strtok($content, "\r\n");
        $delimiter = $this->detectDelimiter((string) $firstLine);

        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            $this->error("Gagal membuka file: {$filePath}");

            return self::FAILURE;
        }

        $rawHeader = fgetcsv($handle, 8192, $delimiter);
        if ($rawHeader === false) {
            $this->error('File CSV kosong atau formatnya tidak valid.');
            fclose($handle);

            return self::FAILURE;
        }

        $header = $this->normalizeHeader($rawHeader);

        $this->line('Delimiter terdeteksi : ' . ($delimiter === "\t" ? 'TAB' : $delimiter));
        $this->line('Judul kolom          : ' . implode(' | ', array_filter($header)));
        $this->newLine();

        $adminId = (int) (User::query()->orderBy('id')->value('id') ?? 1);

        if ($apply) {
            DB::beginTransaction();
        }

        try {
            $count = 0;
            while (($row = fgetcsv($handle, 8192, $delimiter)) !== false) {
                if (empty(array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== ''))) {
                    continue;
                }

                $data = [];
                foreach ($header as $index => $colName) {
                    if ($colName !== '') {
                        $data[$colName] = $row[$index] ?? null;
                    }
                }

                $this->stat['baris_dibaca']++;
                $this->processRow($data, $apply, $onlyNew, $noStatus, $adminId);
                $count++;
            }
        } catch (\Throwable $e) {
            if ($apply) {
                DB::rollBack();
            }
            fclose($handle);
            $this->error('Gagal di tengah proses, semua perubahan dibatalkan: ' . $e->getMessage());
            $this->line($e->getFile() . ':' . $e->getLine());

            return self::FAILURE;
        }

        fclose($handle);

        if ($apply) {
            DB::commit();
        }

        $this->renderReport($apply, $count);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, ?string>  $data
     */
    private function processRow(array $data, bool $apply, bool $onlyNew, bool $noStatus, int $adminId): void
    {
        $assetTag = trim((string) $this->pick($data, ['ID INVENTARIS', 'ASSET TAG', 'ASSET TAG / ID INVENTARIS']));
        if ($assetTag === '') {
            $this->stat['tanpa_tag']++;

            return;
        }

        // ---------- 1. Status (fail-closed) ----------
        $statusRaw = strtoupper(trim((string) $this->pick($data, ['STATUS'])));
        $catatan = strtoupper(trim((string) $this->pick($data, ['CATATAN', 'KETERANGAN TAMBAHAN'])));
        $keterangan = trim((string) $this->pick($data, ['KETERANGAN', 'KETERANGAN / CATATAN']));

        $status = null;
        if ($statusRaw !== '') {
            if (!array_key_exists($statusRaw, self::STATUS_MAP)) {
                $this->warnings[] = "Status tidak dikenal \"{$statusRaw}\" -> asset {$assetTag} DILEWATI (status tidak diubah)";

                return;
            }

            $status = self::STATUS_MAP[$statusRaw];

            // RUSAK bisa berarti "menunggu diperbaiki" atau "sudah dibuang".
            // Kolom Catatan yang menentukan.
            if ($statusRaw === 'RUSAK' && preg_match(self::DISPOSAL_NOTE_PATTERN, $catatan) === 1) {
                $status = 'disposed';
            }
        }

        // ---------- 2. Pengguna ----------
        [, $primaryRaw] = $this->value($data, ['PENGGUNA SEKARANG', 'PENGGUNA', 'PENGGUNA 1', 'USER 1']);
        [, $secondaryRaw] = $this->value($data, ['PENGGUNA 2', 'PENDAMPING', 'PENGGUNA PENDAMPING', 'USER 2']);
        // Pemegang sebelumnya BUKAN pendamping: disimpan ke catatan, tidak pernah ke secondary_user.
        [, $previousRaw] = $this->value($data, ['PENGGUNA SEBELUMNNYA', 'PENGGUNA SEBELUMNYA']);

        $primary = $this->clean($primaryRaw);
        $secondary = $this->clean($secondaryRaw);
        $previous = $this->clean($previousRaw);

        // Unit yang dipegang orang tidak boleh berstatus "Tersedia".
        if ($primary !== null && $status === 'in_stock') {
            $status = 'checked_out';
            $this->notes[] = "asset {$assetTag}: ada pemegang ({$primary}) tetapi status file SPARE -> dijadikan checked_out";
        }

        // ---------- 3. Asset: baru atau lama ----------
        $asset = Asset::query()->where('asset_tag', $assetTag)->first();
        $isNew = $asset === null;

        if (!$isNew && $onlyNew) {
            $this->stat['skip_only_new']++;

            return;
        }

        // ---------- 4. Lokasi / kategori / model ----------
        // Di mode dry-run hanya firstOrNew (tidak menulis), supaya dry-run benar-benar read-only.
        $locationName = $this->clean($this->pick($data, ['LOKASI'])) ?? 'FACTORY';
        $location = $apply
            ? Location::firstOrCreate(['name' => $locationName], ['address' => $locationName])
            : Location::firstOrNew(['name' => $locationName], ['address' => $locationName]);

        $categoryName = $this->clean($this->pick($data, ['TYPE ASSET', 'JENIS ASSET'])) ?? 'PC';
        $category = $apply
            ? Category::firstOrCreate(['name' => $categoryName], ['type' => 'asset'])
            : Category::firstOrNew(['name' => $categoryName], ['type' => 'asset']);

        $modelName = $this->clean($this->pick($data, ['TYPE/MODEL UNIT', 'MODEL UNIT', 'JENIS LAPTOP'])) ?? "{$categoryName} Standard Unit";
        $assetModel = $apply
            ? AssetModel::firstOrCreate(
                ['name' => $modelName, 'category_id' => $category->id],
                ['manufacturer' => 'Custom / General']
            )
            : AssetModel::firstOrNew(
                ['name' => $modelName, 'category_id' => $category->id],
                ['manufacturer' => 'Custom / General']
            );

        // ---------- 5. Guard: asset yang sedang dipakai tidak boleh ditimpa data handover-nya ----------
        $hasOpenCheckout = !$isNew && $asset->currentCheckout()->exists();
        $skipUserFields = false;

        if ($hasOpenCheckout) {
            $this->stat['skip_checkout_terbuka']++;
            $this->notes[] = "asset {$assetTag}: masih ada checkout terbuka (pemegang: {$asset->primary_user}) -> status & pengguna dari file TIDAK ditimpa";
            $status = null;
            $skipUserFields = true;
        }

        // ---------- 6. Nilai turunan ----------
        [, $kondisiRaw] = $this->value($data, ['KONDISI', 'CONDITION']);

        $notes = $this->buildNotes($keterangan, $data, $previous, $primary);

        $condition = $this->mapCondition(
            (string) $kondisiRaw,
            $isNew ? null : $asset->condition,
            $assetTag
        );

        $payload = [
            'asset_model_id' => $assetModel->id,
            'location_id' => $location->id,
            'condition' => $condition,
        ];

        // Hanya kolom yang MEMANG ADA di file yang ditulis. Kolom yang tidak ada di file
        // dibiarkan apa adanya, supaya data yang sudah benar di database tidak terhapus
        // (mis. kolom USER 2 yang belum ada berkas fisiknya).
        $optional = [
            'serial' => ['SERIAL NUMBER', 'SERIAL'],
            'room' => ['RUANGAN', 'RUANGAN / DETAIL LOKASI', 'LOKASI SPESIFIK'],
            'department' => ['DEPARTEMEN'],
            'primary_user' => ['PENGGUNA SEKARANG', 'PENGGUNA', 'PENGGUNA 1', 'USER 1'],
            'secondary_user' => ['PENGGUNA 2', 'PENDAMPING', 'PENGGUNA PENDAMPING', 'USER 2'],
            'processor' => ['PROCESSOR'],
            'ram' => ['RAM'],
            'storage_hdd' => ['HDD', 'HARDISK'],
            'storage_ssd' => ['SSD'],
            'vga_card' => ['VGA CARD'],
            'monitor_id' => ['ID MONITOR'],
            'monitor_spec' => ['MONITOR', 'JENIS MONITOR & UKURAN'],
            'purchase_year' => ['TAHUN PEMBELIAN', 'ESTIMASI PEMBELIAN'],
            'purchase_cost' => ['HARGA', 'HARGA PEMBELIAN'],
            'warranty' => ['GARANSI'],
            'notes' => ['KETERANGAN', 'KETERANGAN / CATATAN', 'VENDOR', 'PRIORITAS', 'PENGGUNA SEBELUMNNYA', 'PENGGUNA SEBELUMNYA'],
        ];

        foreach ($optional as $column => $keys) {
            if ($skipUserFields && in_array($column, ['primary_user', 'secondary_user'], true)) {
                continue;
            }

            [$present, $raw] = $this->value($data, $keys);
            if (!$present) {
                continue;
            }

            $newValue = match ($column) {
                'purchase_year' => $this->parseYear($raw, $assetTag),
                'purchase_cost' => $this->parseMoney($raw, $assetTag),
                'notes' => $notes,
                default => $this->clean($raw),
            };

            // Sel di file yang KOSONG berarti "tidak ada informasi", bukan "hapus nilai lama".
            // Data finansial & spesifikasi yang sudah tercatat tidak boleh hilang karena file kosong.
            if (!$isNew && ($newValue === null || $newValue === '')
                && $asset->getAttribute($column) !== null
                && $asset->getAttribute($column) !== '') {
                $this->stat['nilai_lama_dipertahankan']++;

                continue;
            }

            $payload[$column] = $newValue;
        }

        // Konflik departemen pada asset yang sedang dipakai perlu dilihat manusia,
        // karena departemen biasanya mengikuti data handover di aplikasi.
        if ($hasOpenCheckout && array_key_exists('department', $payload)
            && !$this->sameValue($asset->department, $payload['department'])) {
            $this->warnings[] = "asset {$assetTag}: departemen berbeda (DB: \"{$asset->department}\" vs file: \"{$payload['department']}\") -> nilai dari file dipakai, mohon dicek";
        }

        // ---------- 7. Tulis ----------
        $statusBefore = $isNew ? '(baru)' : $asset->status;
        $statusAfter = $status ?? $statusBefore;

        if ($status !== null && (!$noStatus || $isNew)) {
            $payload['status'] = $status;
        }

        // Deteksi perubahan dipakai untuk mode dry-run maupun apply, supaya laporan akurat.
        $changed = $isNew;
        if (!$isNew) {
            foreach ($payload as $key => $value) {
                if (!$this->sameValue($asset->getAttribute($key), $value)) {
                    $changed = true;
                    break;
                }
            }
        }

        if ($apply) {
            if ($isNew) {
                $asset = Asset::create(array_merge(['asset_tag' => $assetTag], $payload));
            } elseif ($changed) {
                $asset->update($payload);
            }
        }

        if ($isNew) {
            $this->stat['dibuat']++;
        } elseif ($changed) {
            $this->stat['diubah']++;
        } else {
            $this->stat['tanpa_perubahan']++;
        }

        if ($status !== null && $status !== $statusBefore) {
            $this->stat['status_diubah']++;
        }

        // ---------- 8. Riwayat checkout ----------
        if ($status === 'checked_out' && $primary !== null && $asset !== null) {
            $hasOpen = $asset->currentCheckout()->exists();

            if (!$hasOpen) {
                if ($apply) {
                    Checkout::create([
                        'asset_id' => $asset->id,
                        'primary_user' => $primary,
                        'secondary_user' => $secondary,
                        'checked_out_by' => $adminId,
                        'checked_out_at' => now(),
                        'checkout_notes' => 'Import dari master data Excel/CSV',
                    ]);
                }
                $this->stat['checkout_dibuat']++;
            }
        } elseif ($status === 'checked_out' && $primary === null) {
            $this->warnings[] = "asset {$assetTag}: status AKTIF tetapi pemegang KOSONG -> status checked_out, pemegang perlu dilengkapi manual";
        }

        if (count($this->preview) < 15 && ($isNew || $changed)) {
            $this->preview[] = [
                'tag' => $assetTag,
                'baris' => $isNew ? 'BARU' : 'UBAH',
                'status' => $statusBefore . ' -> ' . $statusAfter,
                'user1' => $skipUserFields ? '(dibiarkan)' : ($primary ?? '-'),
                'user2' => $skipUserFields ? '(dibiarkan)' : ($secondary ?? '-'),
            ];
        }
    }

    private function detectDelimiter(string $firstLine): string
    {
        $tab = substr_count($firstLine, "\t");
        $semi = substr_count($firstLine, ';');
        $comma = substr_count($firstLine, ',');

        if ($tab > $comma && $tab >= $semi) {
            return "\t";
        }
        if ($semi > $comma) {
            return ';';
        }

        return ',';
    }

    /**
     * @param  array<int, ?string>  $rawHeader
     * @return array<int, string>
     */
    private function normalizeHeader(array $rawHeader): array
    {
        return array_map(function ($h) {
            $h = (string) $h;
            // Buang BOM + karakter kontrol saja; karakter non-ASCII (mis. aksen) dipertahankan.
            $h = preg_replace('/[\x00-\x1F\x7F]/u', '', $h) ?? $h;

            return strtoupper(trim($h));
        }, $rawHeader);
    }

    /**
     * @param  array<string, ?string>  $data
     * @param  array<int, string>  $keys
     */
    private function pick(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                $value = $data[$key];
                if ($value !== null && trim((string) $value) !== '') {
                    return (string) $value;
                }
            }
        }

        return null;
    }

    /**
     * Baca nilai sekaligus tahu apakah kolomnya MEMANG ADA di file.
     * Kolom yang tidak ada di file tidak boleh menimpa data yang sudah benar di database.
     *
     * @param  array<string, ?string>  $data
     * @param  array<int, string>  $keys
     * @return array{0: bool, 1: ?string}  [kolom ada?, nilai mentah]
     */
    private function value(array $data, array $keys): array
    {
        $present = false;

        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }

            $present = true;
            $raw = $data[$key];

            // Pakai nilai non-kosong pertama; kalau semua kolom alternatif kosong,
            // berarti memang dikosongkan (bukan "kolomnya tidak ada").
            if ($raw !== null && trim((string) $raw) !== '') {
                return [true, (string) $raw];
            }
        }

        return [$present, null];
    }

    private function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || $value === '-' || strtoupper($value) === 'N/A') {
            return null;
        }

        return $value;
    }

    /**
     * Bandingkan nilai lama vs baru; angka dibandingkan sebagai angka
     * supaya "2750000.00" tidak dianggap berbeda dari 2750000.
     */
    private function sameValue(mixed $old, mixed $new): bool
    {
        if ($old === null && $new === null) {
            return true;
        }
        if ($old !== null && $new !== null && is_numeric($old) && is_numeric($new)) {
            return abs((float) $old - (float) $new) < 0.00001;
        }

        return (string) ($old ?? '') === (string) ($new ?? '');
    }

    /**
     * @param  array<string, ?string>  $data
     */
    private function buildNotes(?string $keterangan, array $data, ?string $previous, ?string $primary): ?string
    {
        $parts = [];
        if ($keterangan !== null && $keterangan !== '') {
            $parts[] = $keterangan;
        }

        $vendor = $this->clean($this->pick($data, ['VENDOR']));
        if ($vendor !== null) {
            $parts[] = "Vendor: {$vendor}";
        }

        $priority = $this->clean($this->pick($data, ['PRIORITAS']));
        if ($priority !== null) {
            $parts[] = "Prioritas: {$priority}";
        }

        // Pemegang sebelumnya disimpan sebagai keterangan, BUKAN sebagai pendamping (USER 2).
        if ($previous !== null && $primary === null) {
            $parts[] = "Pemegang sebelumnya: {$previous}";
        }

        return $parts === [] ? null : implode(' | ', $parts);
    }

    private function mapCondition(string $raw, ?string $current, string $assetTag): string
    {
        $key = strtoupper(trim($raw));
        if ($key === '') {
            return $current ?? 'bagus';
        }
        if (array_key_exists($key, self::CONDITION_MAP)) {
            return self::CONDITION_MAP[$key];
        }

        $this->warnings[] = "Kondisi tidak dikenal \"{$raw}\" pada asset {$assetTag} -> nilai lama dipertahankan";

        return $current ?? 'bagus';
    }

    private function parseYear(?string $raw, string $assetTag): ?int
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        if (preg_match('/(19|20)\d{2}/', $raw, $m) === 1) {
            return (int) $m[0];
        }

        $this->warnings[] = "Tahun tidak bisa dibaca \"{$raw}\" pada asset {$assetTag} -> dikosongkan";

        return null;
    }

    /**
     * Mendukung format angka Indonesia: 5.200.000 / 5,200,000 / 5200,50 / Rp 5.200.000
     */
    private function parseMoney(?string $raw, string $assetTag): ?float
    {
        if ($raw === null) {
            return null;
        }

        $s = preg_replace('/[^0-9.,]/', '', $raw) ?? '';
        if ($s === '') {
            return null;
        }

        $hasDot = str_contains($s, '.');
        $hasComma = str_contains($s, ',');

        if ($hasDot && $hasComma) {
            // Format 1.234.567,89 -> titik ribuan, koma desimal
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif ($hasDot && substr_count($s, '.') > 1) {
            $s = str_replace('.', '', $s);
        } elseif ($hasDot) {
            [$int, $dec] = explode('.', $s, 2);
            $s = strlen($dec) === 3 ? $int . $dec : $int . '.' . $dec;
        } elseif ($hasComma) {
            $s = substr_count($s, ',') > 1
                ? str_replace(',', '', $s)
                : str_replace(',', '.', $s);
        }

        if (!is_numeric($s)) {
            $this->warnings[] = "Harga tidak bisa dibaca \"{$raw}\" pada asset {$assetTag} -> dikosongkan";

            return null;
        }

        return (float) $s;
    }

    private function renderReport(bool $apply, int $rows): void
    {
        $this->newLine();
        $this->line('<options=bold>Ringkasan</>');
        $this->table(['Keterangan', 'Jumlah'], [
            ['Baris dibaca', $this->stat['baris_dibaca']],
            ['Baris tanpa ID Inventaris (dilewati)', $this->stat['tanpa_tag']],
            [$apply ? 'Asset dibuat' : 'Asset akan dibuat', $this->stat['dibuat']],
            [$apply ? 'Asset diubah' : 'Asset akan diubah', $this->stat['diubah']],
            ['Status berubah', $this->stat['status_diubah']],
            [$apply ? 'Checkout baru dibuat' : 'Checkout baru akan dibuat', $this->stat['checkout_dibuat']],
            ['Status/pengguna tidak ditimpa (checkout terbuka)', $this->stat['skip_checkout_terbuka']],
            ['Dilewati: --only-new', $this->stat['skip_only_new']],
            ['Sudah sama (tanpa perubahan)', $this->stat['tanpa_perubahan']],
            ['Nilai lama dipertahankan (sel file kosong)', $this->stat['nilai_lama_dipertahankan']],
        ]);

        if ($this->preview !== []) {
            $this->newLine();
            $this->line('<options=bold>Contoh 15 baris pertama</>');
            $this->table(['Asset Tag', 'Aksi', 'Status', 'USER 1', 'USER 2'], $this->preview);
        }

        if ($this->notes !== []) {
            $this->newLine();
            $this->line('<options=bold>Catatan otomatis</> (' . count($this->notes) . ')');
            foreach (array_slice($this->notes, 0, 15) as $note) {
                $this->line('  - ' . $note);
            }
        }

        if ($this->warnings !== []) {
            $this->newLine();
            $this->line('<fg=yellow;options=bold>Perlu perhatian</> (' . count($this->warnings) . ')');
            foreach (array_slice($this->warnings, 0, 25) as $warning) {
                $this->line('  - ' . $warning);
            }
            if (count($this->warnings) > 25) {
                $this->line('  ... dan ' . (count($this->warnings) - 25) . ' peringatan lain');
            }
        }

        $this->newLine();
        if (!$apply) {
            $this->line('<fg=yellow>DRY-RUN selesai, tidak ada data yang berubah. Jalankan ulang dengan --apply untuk menyimpan.</>');
        } else {
            $this->info("Selesai. {$rows} baris diproses.");
        }
    }
}
