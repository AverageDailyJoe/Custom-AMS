<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TicketResource\Pages;
use App\Models\Asset;
use App\Models\Ticket;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static ?string $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'IT Service (IT Staff)';

    protected static ?string $modelLabel = 'Tiket Kelola IT Staff';

    protected static ?string $pluralModelLabel = 'IT Service (IT Staff)';

    protected static ?int $navigationSort = 5;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Identitas Pelapor & Lokasi Pengerjaan')
                ->description('Diisi oleh User / Karyawan pelapor kendala')
                ->schema([
                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\TextInput::make('ticket_number')
                            ->label('No. Tiket')
                            ->default(fn () => Ticket::generateTicketNumber())
                            ->required()
                            ->unique(ignoreRecord: true),

                        Forms\Components\TextInput::make('reporter_name')
                            ->label('Nama Karyawan / Pelapor')
                            ->default(fn () => Auth::user()?->name)
                            ->placeholder('Contoh: Bambang Yulianto')
                            ->required(),

                        Forms\Components\Select::make('reporter_department')
                            ->label('Departemen Pelapor')
                            ->options(fn () => \App\Models\Department::options())
                            ->searchable()
                            ->placeholder('Pilih departemen')
                            ->required(),
                    ]),

                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\TextInput::make('contact_number')
                            ->label('No. HP / WA / Ext')
                            ->placeholder('Contoh: 08123456789 / Ext 104'),

                        Forms\Components\Select::make('location_id')
                            ->label('Lokasi Utama')
                            ->relationship('location', 'name')
                            ->searchable()
                            ->preload()
                            ->placeholder('Pilih lokasi pengerjaan')
                            ->helperText('Cabang memakai GUDANG <KOTA>: Medan, Makassar, Banjarmasin, Pontianak, Pekanbaru, Palembang, Denpasar, Surabaya.'),

                        Forms\Components\TextInput::make('room')
                            ->label('Ruangan Utama (Dari Asset)')
                            ->placeholder('Contoh: RUANG HCD, GUDANG FACTORY'),
                    ]),

                    Forms\Components\TextInput::make('room_notes')
                        ->label('Catatan Lokasi Sementara / Pengerjaan Khusus (Jika Sedang Rapat / Berada di Tempat Lain)')
                        ->placeholder('Misal: User sedang rapat di Ruang Direksi Lt 2 / Sedang di Pabrik Cikarang Line 3')
                        ->columnSpanFull(),
                ]),

            Forms\Components\Section::make('Perangkat / Asset IT Yang Bermasalah (AMS)')
                ->description('Pilih unit aset yang dilaporkan jika kendala terkait perangkat inventaris terdaftar')
                ->schema([
                    Forms\Components\Select::make('asset_id')
                        ->label('Pilih Unit Asset IT (Cari Tag / Serial / Model / User)')
                        ->placeholder('Ketik ID Inventaris (Contoh: GTK-02-03-21), Model, atau Nama User...')
                        ->searchable()
                        ->getSearchResultsUsing(function (string $search): array {
                            return Asset::query()
                                ->with(['assetModel', 'location'])
                                ->where('asset_tag', 'ILIKE', "%{$search}%")
                                ->orWhere('serial', 'ILIKE', "%{$search}%")
                                ->orWhere('primary_user', 'ILIKE', "%{$search}%")
                                ->orWhereHas('assetModel', function ($q) use ($search) {
                                    $q->where('name', 'ILIKE', "%{$search}%")
                                      ->orWhere('manufacturer', 'ILIKE', "%{$search}%");
                                })
                                ->limit(50)
                                ->get()
                                ->mapWithKeys(function ($asset) {
                                    $user = $asset->holder_name !== '-' ? " (User: {$asset->holder_name})" : '';
                                    $model = $asset->assetModel ? " - {$asset->assetModel->manufacturer} {$asset->assetModel->name}" : '';
                                    $statusBadge = " [{$asset->status}]";
                                    return [$asset->id => "{$asset->asset_tag}{$model}{$user}{$statusBadge}"];
                                })
                                ->toArray();
                        })
                        ->getOptionLabelUsing(function ($value): ?string {
                            $asset = Asset::with(['assetModel', 'location'])->find($value);
                            if (!$asset) return null;
                            $user = $asset->holder_name !== '-' ? " (User: {$asset->holder_name})" : '';
                            $model = $asset->assetModel ? " - {$asset->assetModel->manufacturer} {$asset->assetModel->name}" : '';
                            $statusBadge = " [{$asset->status}]";
                            return "{$asset->asset_tag}{$model}{$user}{$statusBadge}";
                        })
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state) {
                            if ($state) {
                                $asset = Asset::with(['assetModel', 'location'])->find($state);
                                if ($asset) {
                                    $set('asset_tag', $asset->asset_tag);
                                    $set('asset_name', "{$asset->assetModel?->manufacturer} {$asset->assetModel?->name}");
                                    
                                    // Smart Auto-Fill Data Pelapor & Lokasi
                                    if ($asset->holder_name !== '-') {
                                        $set('reporter_name', $asset->holder_name);
                                    }
                                    if (!empty($asset->department)) {
                                        $set('reporter_department', $asset->department);
                                    }
                                    if (!empty($asset->location_id)) {
                                        $set('location_id', $asset->location_id);
                                    }
                                    if (!empty($asset->room)) {
                                        $set('room', $asset->room);
                                    }
                                }
                            }
                        })
                        ->columnSpanFull(),

                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('asset_tag')
                            ->label('ID Inventaris / Tag'),

                        Forms\Components\TextInput::make('asset_name')
                            ->label('Nama / Model Unit'),

                        Forms\Components\Select::make('pengajuan_aset_id')
                            ->label('Link / Nomor Pengajuan Terkait (Opsional)')
                            ->placeholder('Pilih Pengajuan Aset (Jika ada pembelian parts/upgrade)')
                            ->options(\App\Models\PengajuanAset::orderBy('created_at', 'desc')->pluck('request_number', 'id'))
                            ->searchable()
                            ->nullable()
                            ->columnSpan(2),
                    ]),
                ]),

            Forms\Components\Section::make('Detail Kendala & Lampiran Pelapor')
                ->description('Informasi kendala yang dialami serta tangkapan layar/foto bukti dari User')
                ->schema([
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\Select::make('category')
                            ->label('Kategori Layanan / Kendala')
                            ->options([
                                'hardware' => 'Hardware / Perangkat Fisik',
                                'software' => 'Software / Aplikasi / OS',
                                'network_wifi' => 'Network / Internet / Wi-Fi',
                                'printer_scanner' => 'Printer / Scanner / PERIPHERAL',
                                'access_rights' => 'Hak Akses / Email / Reset Password',
                                'scheduled_service' => 'Maintenance Rutin Berjadwal',
                                'other' => 'Lain-lain',
                            ])
                            ->default('hardware')
                            ->required(),

                        Forms\Components\Select::make('priority')
                            ->label('Prioritas (SLA)')
                            ->options([
                                'low' => 'Low (Rendah - bisa menunggu)',
                                'medium' => 'Medium (Sedang - normal)',
                                'high' => 'High (Tinggi - perlu segera)',
                                'critical' => 'Critical (Mendesak - jaringan/NAS/UPS, berangkat saat itu juga)',
                            ])
                            ->default('medium')
                            ->required()
                            ->helperText('Prioritas hanya menentukan PERLU SEGERA atau tidak - bukan durasi SLA. SLA resmi: konfirmasi laporan < 30 menit jam kerja.'),
                    ]),

                    Forms\Components\TextInput::make('subject')
                        ->label('Judul Kendala / Permintaan')
                        ->placeholder('Contoh: Laptop mati total, Printer macet, Ganti SSD')
                        ->required(),

                    Forms\Components\Textarea::make('description')
                        ->label('Detail Kendala & Penjelasan')
                        ->placeholder('Jelaskan detail gejala masalah atau permintaan pengerjaan...')
                        ->rows(3)
                        ->required(),

                    Forms\Components\FileUpload::make('attachments')
                        ->label('Upload Foto / Tangkapan Layar Kendala (User)')
                        ->disk('public')
                        ->directory('ticket-attachments')
                        ->visibility('public')
                        ->multiple()
                        ->image()
                        ->imagePreviewHeight('250')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->reorderable()
                        ->appendFiles()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(20480)
                        ->removeUploadedFileButtonPosition('right')
                        ->imageResizeMode('contain')
                        ->imageResizeTargetWidth('2000')
                        ->imageResizeTargetHeight('2000')
                        ->imageResizeUpscale(false),
                ]),

            Forms\Components\Section::make('Penjadwalan & Penugasan IT (Dikelola Staf IT)')
                ->schema([
                    Forms\Components\Select::make('assigned_to')
                        ->label('Petugas IT Penanggung Jawab')
                        ->relationship('assignedToUser', 'name')
                        ->placeholder('-- Belum Ditugaskan --')
                        ->searchable()
                        ->preload(),

                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\DatePicker::make('scheduled_date')
                            ->label('Tanggal Rencana Pengerjaan IT')
                            ->default(now()),

                        Forms\Components\Select::make('scheduled_time_slot')
                            ->label('Waktu / Jam Pengerjaan')
                            ->options([
                                '08:00 - 10:00' => 'Pagi (08:00 - 10:00)',
                                '10:00 - 12:00' => 'Pagi (10:00 - 12:00)',
                                '13:00 - 15:00' => 'Siang (13:00 - 15:00)',
                                '15:00 - 17:00' => 'Sore (15:00 - 17:00)',
                                'flexible' => 'Fleksibel Seharian',
                            ])
                            ->default('10:00 - 12:00'),

                        Forms\Components\DateTimePicker::make('response_due_at')
                            ->label('Batas Respons (SLA 30 menit jam kerja)')
                            ->disabled()
                            ->helperText('Dihitung otomatis: waktu laporan + 30 menit JAM KERJA (Senin-Jumat 09:00-17:00).'),
                    ]),
                ]),

            Forms\Components\Section::make('Status Pengerjaan & Solusi IT (Staff IT)')
                ->schema([
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\Select::make('status')
                            ->label('Status Tiket')
                            ->options([
                                'open' => 'Open (Tiket Baru)',
                                'scheduled' => 'Scheduled (Terjadwal)',
                                'in_progress' => 'In Progress (Sedang Dikerjakan)',
                                'pending_sparepart' => 'Pending Sparepart (Menunggu PPB/LBS)',
                                'rescheduled' => 'Rescheduled (Jadwal Diubah)',
                                'resolved' => 'Resolved (Selesai Dikerjakan IT)',
                                'closed' => 'Closed (Ditutup)',
                                'cancelled' => 'Cancelled (Dibatalkan / Duplikat / Tidak Valid)',
                            ])
                            ->default('open')
                            ->required(),

                        Forms\Components\DateTimePicker::make('acknowledged_at')
                            ->label('Dikonfirmasi Diterima IT')
                            ->disabled()
                            ->helperText('Terisi otomatis oleh sistem (bukti konfirmasi < 30 menit).'),

                        Forms\Components\DateTimePicker::make('started_at')
                            ->label('Mulai Dikerjakan')
                            ->disabled()
                            ->helperText('Terisi otomatis saat status menjadi In Progress.'),

                        Forms\Components\DateTimePicker::make('resolved_at')
                            ->label('Waktu Selesai (Resolved At)')
                            ->disabled()
                            ->helperText('Terisi otomatis saat status menjadi Resolved.'),
                    ]),

                    Forms\Components\Textarea::make('cancel_reason')
                        ->label('Alasan Pembatalan Tiket')
                        ->placeholder('Misal: laporan ganda / duplikat, bukan kendala IT, dibatalkan pelapor')
                        ->rows(2)
                        ->required(fn (Forms\Get $get) => $get('status') === 'cancelled')
                        ->visible(fn (Forms\Get $get) => $get('status') === 'cancelled'),

                    Forms\Components\Textarea::make('reschedule_reason')
                        ->label('Alasan Perubahan / Penundaan Jadwal (Jika Rescheduled)')
                        ->placeholder('Misal: User sedang rapat / Menunggu barang pengadaan tiba')
                        ->rows(2),

                    Forms\Components\Textarea::make('resolution_notes')
                        ->label('Catatan Hasil Pengerjaan IT / Solusi')
                        ->placeholder('Tuliskan langkah perbaikan yang telah dilakukan...')
                        ->rows(3)
                        ->required(fn (Forms\Get $get) => in_array($get('status'), ['resolved', 'closed'], true))
                        ->helperText('Wajib diisi saat status diselesaikan — ini bukti pekerjaan untuk audit.'),

                    Forms\Components\FileUpload::make('it_attachments')
                        ->label('Upload Foto / PDF / Dokumen Bukti Hasil Perbaikan (Staff IT)')
                        ->disk('public')
                        ->directory('ticket-it-attachments')
                        ->visibility('public')
                        ->multiple()
                        ->imagePreviewHeight('250')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->reorderable()
                        ->appendFiles()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(20480)
                        ->removeUploadedFileButtonPosition('right')
                        ->imageResizeMode('contain')
                        ->imageResizeTargetWidth('2000')
                        ->imageResizeTargetHeight('2000')
                        ->imageResizeUpscale(false),
                ]),

            Forms\Components\Section::make('Penutupan Tiket (Closing)')
                ->description('Diisi oleh Staff IT saat tiket ditutup. Pesan closing WAJIB; lampiran opsional (foto, PDF, dokumen, atau arsip).')
                ->schema([
                    Forms\Components\DateTimePicker::make('closed_at')
                        ->label('Waktu Ditutup')
                        ->disabled()
                        ->helperText('Terisi otomatis oleh sistem saat status menjadi Closed.'),

                    Forms\Components\Textarea::make('closing_note')
                        ->label('Pesan Closing')
                        ->placeholder('Misal: Perbaikan selesai dan sudah diuji bersama pengguna. Unit kembali normal.')
                        ->rows(3)
                        ->required(fn (Forms\Get $get) => $get('status') === 'closed')
                        ->helperText('Wajib diisi saat status Closed.'),

                    Forms\Components\FileUpload::make('closing_attachments')
                        ->label('Lampiran Closing (Opsional)')
                        ->disk('public')
                        ->directory('ticket-closing-attachments')
                        ->visibility('public')
                        ->multiple()
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->reorderable()
                        ->appendFiles()
                        ->maxSize(20480)
->removeUploadedFileButtonPosition('right')
                        ->imageResizeMode('contain')
                        ->imageResizeTargetWidth('2000')
                        ->imageResizeTargetHeight('2000')
                        ->imageResizeUpscale(false)
                        ->acceptedFileTypes([
                            'image/jpeg', 'image/png', 'image/webp', 'image/gif',
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'text/plain',
                            'application/zip',
                            'application/vnd.rar',
                        ])
                        ->helperText('Foto, PDF, dokumen, atau arsip. Maksimal 20 MB per file.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('ticket_number')
                    ->label('No. Tiket')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('scheduled_date')
                    ->label('Tgl Jadwal')
                    ->date('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('scheduled_time_slot')
                    ->label('Waktu')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('response_due_at')
                    ->label('Batas Respons')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->description(fn (Ticket $record) => $record->response_overdue ? 'SLA TERLAMBAT' : null)
                    ->color(fn (Ticket $record) => $record->response_overdue ? 'danger' : null),

                Tables\Columns\TextColumn::make('reporter_name')
                    ->label('Pelapor')
                    ->searchable(),

                Tables\Columns\TextColumn::make('subject')
                    ->label('Kendala')
                    ->searchable()
                    ->limit(25),

                Tables\Columns\TextColumn::make('asset_tag')
                    ->label('Asset Tag')
                    ->searchable()
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('assignedToUser.name')
                    ->label('Teknisi IT')
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('priority')
                    ->label('Prioritas')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'low' => 'info',
                        'medium' => 'primary',
                        'high' => 'warning',
                        'critical' => 'danger',
                    }),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'open' => 'gray',
                        'scheduled' => 'info',
                        'in_progress' => 'warning',
                        'pending_sparepart' => 'danger',
                        'rescheduled' => 'warning',
                        'resolved' => 'success',
                        'closed' => 'success',
                        'cancelled' => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'open' => 'Open',
                        'scheduled' => 'Terjadwal',
                        'in_progress' => 'In Progress',
                        'pending_sparepart' => 'Pending Part',
                        'rescheduled' => 'Rescheduled',
                        'resolved' => 'Resolved',
                        'closed' => 'Closed',
                        'cancelled' => 'Dibatalkan',
                    }),

                Tables\Columns\TextColumn::make('response_minutes')
                    ->label('Respons IT')
                    ->badge()
                    ->suffix(' mnt')
                    ->placeholder('belum dikonfirmasi')
                    ->color(fn ($state) => match (true) {
                        $state === null => 'gray',
                        $state <= 30 => 'success',
                        $state <= 120 => 'warning',
                        default => 'danger',
                    })
                    ->tooltip('Menit JAM KERJA dari tiket dilaporkan sampai dikonfirmasi IT (target SLA: <= 30 menit)'),

                Tables\Columns\TextColumn::make('stale_level')
                    ->label('Umur Tiket')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'danger' => 'Menggantung > 3 hari kerja',
                        'warning' => 'Menggantung > 1 hari kerja',
                        default => 'Normal',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'danger' => 'danger',
                        'warning' => 'warning',
                        default => 'success',
                    })
                    ->tooltip(fn (Ticket $record) => 'Umur: ' . $record->age_working_hours . ' jam kerja (alarm internal, bukan SLA)'),

                Tables\Columns\TextColumn::make('reschedule_count')
                    ->label('Ubah Jadwal')
                    ->badge()
                    ->formatStateUsing(fn ($state) => ((int) $state) > 0 ? ((int) $state) . 'x' : '-')
                    ->color(fn ($state) => ((int) $state) >= 2 ? 'warning' : 'gray')
                    ->tooltip('Berapa kali jadwal tiket ini diubah'),
            ])
            ->defaultSort('scheduled_date', 'asc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'open' => 'Open',
                        'scheduled' => 'Terjadwal',
                        'in_progress' => 'In Progress',
                        'pending_sparepart' => 'Pending Part',
                        'rescheduled' => 'Rescheduled',
                        'resolved' => 'Resolved',
                        'closed' => 'Closed',
                        'cancelled' => 'Dibatalkan',
                    ]),

                Tables\Filters\SelectFilter::make('category')
                    ->options([
                        'hardware' => 'Hardware',
                        'software' => 'Software',
                        'network_wifi' => 'Network',
                        'printer_scanner' => 'Printer/Scanner',
                        'access_rights' => 'Hak Akses',
                        'scheduled_service' => 'Scheduled Service',
                        'other' => 'Lain-lain',
                    ]),

                Tables\Filters\Filter::make('scheduled_today')
                    ->label('Jadwal Hari Ini')
                    ->query(fn ($query) => $query->whereDate('scheduled_date', now())),
            ])
            ->actions([
                Tables\Actions\Action::make('reschedule')
                    ->label('Ubah Jadwal')
                    ->icon('heroicon-o-calendar')
                    ->color('warning')
                    ->form([
                        Forms\Components\DatePicker::make('scheduled_date')
                            ->label('Tanggal Pengerjaan Baru')
                            ->default(now())
                            ->required(),
                        Forms\Components\Select::make('scheduled_time_slot')
                            ->label('Waktu / Jam Pengerjaan')
                            ->options([
                                '08:00 - 10:00' => 'Pagi (08:00 - 10:00)',
                                '10:00 - 12:00' => 'Pagi (10:00 - 12:00)',
                                '13:00 - 15:00' => 'Siang (13:00 - 15:00)',
                                '15:00 - 17:00' => 'Sore (15:00 - 17:00)',
                                'flexible' => 'Fleksibel Seharian',
                            ])
                            ->default('10:00 - 12:00')
                            ->required(),
                        Forms\Components\Textarea::make('reschedule_reason')
                            ->label('Alasan Perubahan Jadwal')
                            ->required(),
                    ])
                    ->action(function (Ticket $record, array $data) {
                        $record->update([
                            'scheduled_date' => $data['scheduled_date'],
                            'scheduled_time_slot' => $data['scheduled_time_slot'],
                            'reschedule_reason' => $data['reschedule_reason'],
                            // Status TIDAK ditimpa. Dulu diubah menjadi 'rescheduled' sehingga
                            // status pengerjaan (in_progress/pending_sparepart) hilang.
                            // Hanya tiket yang masih 'open' yang dinaikkan menjadi 'scheduled'.
                            'status' => $record->status === 'open' ? 'scheduled' : $record->status,
                            'reschedule_count' => (int) ($record->reschedule_count ?? 0) + 1,
                        ]);

                        Notification::make()
                            ->title("Jadwal Tiket {$record->ticket_number} berhasil diperbarui")
                            ->body('Status pengerjaan tidak diubah. Perubahan jadwal ke-' . ((int) ($record->reschedule_count ?? 0) + 1) . '.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('pdf_ticket')
                    ->label('Cetak Work Order')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->url(fn ($record) => route('tickets.pdf', $record))
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('konfirmasi_terima')
                    ->label('Konfirmasi Terima')
                    ->icon('heroicon-o-hand-thumb-up')
                    ->color('info')
                    ->visible(fn (Ticket $record) => $record->acknowledged_at === null
                        && !in_array($record->status, ['resolved', 'closed', 'cancelled'], true))
                    ->requiresConfirmation()
                    ->modalHeading('Konfirmasi tiket diterima & akan ditangani IT?')
                    ->modalDescription('Waktu konfirmasi ini dicatat otomatis sebagai bukti respons IT (target PROTAP: < 30 menit).')
                    ->action(function (Ticket $record) {
                        $record->update(['acknowledged_at' => now()]);

                        Notification::make()
                            ->title("Tiket {$record->ticket_number} dikonfirmasi diterima")
                            ->body('Waktu respons tercatat otomatis.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('batalkan')
                    ->label('Batalkan')
                    ->icon('heroicon-o-no-symbol')
                    ->color('gray')
                    ->visible(fn (Ticket $record) => !in_array($record->status, ['closed', 'cancelled'], true))
                    ->form([
                        Forms\Components\Textarea::make('cancel_reason')
                            ->label('Alasan Pembatalan')
                            ->placeholder('Misal: laporan ganda, bukan kendala IT, dibatalkan pelapor')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function (Ticket $record, array $data) {
                        $record->update([
                            'status' => 'cancelled',
                            'cancel_reason' => $data['cancel_reason'],
                        ]);

                        Notification::make()
                            ->title("Tiket {$record->ticket_number} dibatalkan")
                            ->warning()
                            ->send();
                    }),

                Tables\Actions\Action::make('tutup_tiket')
                    ->label('Tutup Tiket')
                    ->icon('heroicon-o-lock-closed')
                    ->color('success')
                    ->visible(fn (Ticket $record) => !in_array($record->status, ['closed', 'cancelled'], true))
                    ->fillForm(fn (Ticket $record): array => [
                        'resolution_notes' => $record->resolution_notes,
                        'closing_note' => $record->closing_note,
                    ])
                    ->form([
                        Forms\Components\Textarea::make('resolution_notes')
                            ->label('Catatan Hasil Pengerjaan IT')
                            ->rows(3)
                            ->required()
                            ->helperText('Wajib - catatan pekerjaan yang sudah dilakukan (bukti audit).'),

                        Forms\Components\Textarea::make('closing_note')
                            ->label('Pesan Closing')
                            ->rows(3)
                            ->required()
                            ->helperText('Wajib - pesan penutupan tiket.'),

                        Forms\Components\FileUpload::make('closing_attachments')
                            ->label('Lampiran Closing (Opsional)')
                            ->disk('public')
                            ->directory('ticket-closing-attachments')
                            ->visibility('public')
                            ->multiple()
                            ->openable()
                            ->downloadable()
                            ->previewable()
                            ->maxSize(20480)
->removeUploadedFileButtonPosition('right')
                            ->imageResizeMode('contain')
                            ->imageResizeTargetWidth('2000')
                            ->imageResizeTargetHeight('2000')
                            ->imageResizeUpscale(false)
                            ->acceptedFileTypes([
                                'image/jpeg', 'image/png', 'image/webp', 'image/gif',
                                'application/pdf',
                                'application/msword',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                                'application/vnd.ms-excel',
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'text/plain',
                                'application/zip',
                                'application/vnd.rar',
                            ])
                            ->helperText('Foto, PDF, dokumen, atau arsip. Maksimal 20 MB per file.'),
                    ])
                    ->action(function (Ticket $record, array $data) {
                        $record->update([
                            'status' => 'closed',
                            'resolution_notes' => $data['resolution_notes'],
                            'closing_note' => $data['closing_note'],
                            'closing_attachments' => $data['closing_attachments'] ?? $record->closing_attachments,
                        ]);

                        Notification::make()
                            ->title("Tiket {$record->ticket_number} ditutup")
                            ->body('Pesan closing dan lampiran tersimpan.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTickets::route('/'),
            'create' => Pages\CreateTicket::route('/create'),
            'edit' => Pages\EditTicket::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()
            ->with(['location', 'asset', 'assignedToUser']);
    }
}
