<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AssetResource\Pages;
use App\Filament\Resources\AssetResource\RelationManagers\CheckoutsRelationManager;
use App\Filament\Resources\AssetResource\RelationManagers\TicketsRelationManager;
use App\Filament\Resources\AssetResource\RelationManagers\PengajuanAsetsRelationManager;
use App\Models\Asset;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class AssetResource extends Resource
{
    protected static ?string $model = Asset::class;

    protected static ?string $navigationIcon = 'heroicon-o-computer-desktop';

    protected static ?string $navigationLabel = 'Assets';

    protected static ?string $modelLabel = 'Asset';

    protected static ?string $pluralModelLabel = 'Assets';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Informasi Utama')
                ->schema([
                    Forms\Components\TextInput::make('asset_tag')
                        ->label('ID Inventaris / Tag')
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                    Forms\Components\Select::make('asset_model_id')
                        ->label('Type / Model Unit')
                        ->relationship('assetModel', 'name')
                        ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->manufacturer} {$record->name}")
                        ->required()
                        ->searchable()
                        ->preload()
                        ->createOptionForm([
                            Forms\Components\Select::make('category_id')
                                ->label('Kategori')
                                ->relationship('category', 'name')
                                ->required()
                                ->searchable()
                                ->preload()
                                ->createOptionForm([
                                    Forms\Components\TextInput::make('name')
                                        ->label('Nama Kategori')
                                        ->required()
                                        ->maxLength(255),
                                    Forms\Components\Select::make('type')
                                        ->label('Tipe Kategori')
                                        ->options([
                                            'asset' => 'Asset',
                                            'accessory' => 'Accessory',
                                            'consumable' => 'Consumable',
                                            'license' => 'License',
                                            'component' => 'Component',
                                        ])
                                        ->default('asset')
                                        ->required(),
                                ]),
                            Forms\Components\TextInput::make('name')
                                ->label('Nama Model Unit')
                                ->placeholder('Contoh: PC Desktop, Latitude 5420')
                                ->required()
                                ->maxLength(255),
                            Forms\Components\TextInput::make('manufacturer')
                                ->label('Merk / Manufaktur')
                                ->placeholder('Contoh: Dell, Custom, LG, ViewSonic')
                                ->maxLength(255),
                            Forms\Components\TextInput::make('model_number')
                                ->label('Nomor Model')
                                ->maxLength(255),
                        ]),
                    Forms\Components\TextInput::make('serial')
                        ->label('Serial Number')
                        ->maxLength(255),
                    Forms\Components\Select::make('location_id')
                        ->label('Lokasi Utama')
                        ->relationship('location', 'name')
                        ->searchable()
                        ->preload()
                        ->createOptionForm([
                            Forms\Components\TextInput::make('name')
                                ->label('Nama Lokasi')
                                ->placeholder('Contoh: FACTORY, HEAD OFFICE')
                                ->required()
                                ->maxLength(255),
                            Forms\Components\Textarea::make('address')
                                ->label('Alamat / Keterangan')
                                ->maxLength(500),
                        ]),
                    Forms\Components\TextInput::make('room')
                        ->label('Ruangan / Detail Lokasi')
                        ->placeholder('Contoh: OFFICE ATAS, RUANGAN PRODUKSI'),
                ])->columns(2),

            Forms\Components\Section::make('Pengguna & Penanggung Jawab')
                ->description('Informasi Karyawan / Pemegang Unit Aset')
                ->schema([
                    Forms\Components\TextInput::make('primary_user')
                        ->label('Pengguna 1 (Utama)')
                        ->placeholder('Nama Pengguna Utama'),
                    Forms\Components\TextInput::make('secondary_user')
                        ->label('Pengguna 2 (Pendamping)')
                        ->placeholder('Nama Pengguna Cadangan / Pendamping'),
                    Forms\Components\Select::make('department')
                        ->label('Departemen')
                        ->options(fn () => \App\Models\Department::options())
                        ->searchable()
                        ->placeholder('Pilih departemen')
                        ->helperText('Daftar diatur di Setup → Departemen.'),
                    Forms\Components\TextInput::make('position')
                        ->label('Posisi / Jabatan Karyawan')
                        ->placeholder('Contoh: Data Analyst, SPV HRD'),
                    Forms\Components\TextInput::make('approver_name')
                        ->label('Nama Atasan / SPV (Mengetahui)')
                        ->default('SETYADI CANDRAWINATA')
                        ->placeholder('Contoh: SETYADI CANDRAWINATA')
                        ->columnSpanFull(),
                ])->columns(2),

            Forms\Components\Section::make('Spesifikasi Hardware')
                ->schema([
                    Forms\Components\TextInput::make('processor')
                        ->label('Processor')
                        ->placeholder('Contoh: Core i5-11400, Intel Pentium'),
                    Forms\Components\TextInput::make('ram')
                        ->label('RAM (GB)')
                        ->numeric()
                        ->suffix('GB')
                        ->placeholder('Contoh: 8, 16'),
                    Forms\Components\TextInput::make('storage_hdd')
                        ->label('HDD (GB)')
                        ->numeric()
                        ->suffix('GB')
                        ->placeholder('Contoh: 500, 1000'),
                    Forms\Components\TextInput::make('storage_ssd')
                        ->label('SSD (GB)')
                        ->numeric()
                        ->suffix('GB')
                        ->placeholder('Contoh: 256, 512'),
                    Forms\Components\TextInput::make('vga_card')
                        ->label('VGA Card')
                        ->placeholder('Contoh: NVIDIA GeForce GT 610'),
                    Forms\Components\TextInput::make('operating_system')
                        ->label('Operating System (OS)')
                        ->placeholder('Contoh: Windows 11 Pro, Windows 10 Home, Ubuntu 22.04'),
                ])->columns(3),

            Forms\Components\Section::make('Informasi Monitor')
                ->schema([
                    Forms\Components\TextInput::make('monitor_id')
                        ->label('ID Monitor')
                        ->placeholder('Contoh: GTK-M-01-01-01'),
                    Forms\Components\TextInput::make('monitor_spec')
                        ->label('Monitor (Merk / Ukuran)')
                        ->placeholder('Contoh: VIEWSONIC 19", LG 14"'),
                ])->columns(2),

            Forms\Components\Section::make('Status & Pembelian')
                ->schema([
                    Forms\Components\Select::make('status')
                        ->label('Status Asset')
                        ->options([
                            'in_stock' => 'In stock (Tersedia)',
                            'checked_out' => 'Checked out (Digunakan)',
                            'in_repair' => 'In repair (Perbaikan)',
                            'archived' => 'Archived (Diarsipkan)',
                            'disposed' => 'Disposed (Dibuang / Penghapusan)',
                        ])
                        ->disabled(fn (?Asset $record) => ($record?->isCheckedOut() ?? false) || ($record?->status === 'disposed'))
                        ->required(),
                    Forms\Components\Select::make('condition')
                        ->label('Kondisi Asset')
                        ->options([
                            'bagus' => 'Bagus',
                            'rusak' => 'Rusak',
                            'maintenance' => 'Perlu Maintenance',
                        ])
                        ->default('bagus')
                        ->required(),
                    Forms\Components\TextInput::make('purchase_year')
                        ->label('Tahun Pembelian')
                        ->numeric()
                        ->minValue(1990)
                        ->maxValue((int) date('Y') + 1)
                        ->placeholder('Contoh: 2024'),
                    Forms\Components\DatePicker::make('purchase_date')
                        ->label('Tanggal Pembelian'),
                    Forms\Components\TextInput::make('purchase_cost')
                        ->label('Harga Pembelian')
                        ->numeric()
                        ->prefix('Rp')
                        ->placeholder('Contoh: 8500000'),
                    Forms\Components\TextInput::make('warranty')
                        ->label('Garansi')
                        ->placeholder('Garansi'),
                    Forms\Components\Textarea::make('notes')
                        ->label('Keterangan / Catatan')
                        ->columnSpanFull(),
                ])->columns(3),

            Forms\Components\Section::make('Analisis Depresiasi & Nilai Buku Sisa (Finance)')
                ->description('Penyusutan otomatis metode garis lurus (Straight-Line) berbasis standar akuntansi masa manfaat IT 4 Tahun (25%/tahun).')
                ->icon('heroicon-o-calculator')
                ->schema([
                    Forms\Components\Placeholder::make('depreciation_rate_display')
                        ->label('Tarif Depresiasi Tahunan')
                        ->content(fn (?Asset $record) => $record ? "{$record->depreciation_rate}% / tahun (Masa Manfaat " . (int)(100 / $record->depreciation_rate) . " Tahun)" : '25% / tahun'),

                    Forms\Components\Placeholder::make('age_display')
                        ->label('Umur Terpakai Unit')
                        ->content(fn (?Asset $record) => $record ? "{$record->age_in_years} Tahun" : '-'),

                    Forms\Components\Placeholder::make('deprec_percent_display')
                        ->label('Total Penyusutan Terakumulasi')
                        ->content(fn (?Asset $record) => $record ? "{$record->depreciation_percent}%" : '-'),

                    Forms\Components\Placeholder::make('book_value_display')
                        ->label('Estimasi Nilai Buku Sisa (Rp)')
                        ->content(fn (?Asset $record) => $record && $record->purchase_cost > 0 
                            ? 'Rp ' . number_format($record->current_book_value, 0, ',', '.')
                            : 'Rp 0 (Belum diisi harga beli)')
                        ->columnSpanFull(),
                ])->columns(3)->visible(fn ($operation) => $operation === 'edit' || $operation === 'view'),
            Forms\Components\Section::make('Dokumen Fisik & Manual Attachment')
                ->description('Upload dokumen fisik pendukung (Invoice, Manual Book, Kartu Garansi, Nota Pembelian) untuk mencegah hilang / rusaknya arsip fisik.')
                ->icon('heroicon-o-paper-clip')
                ->schema([
                    Forms\Components\FileUpload::make('attachments')
                        ->label('Upload Dokumen Fisik (Foto / PDF)')
                        ->disk('public')
                        ->directory('asset-documents')
                        ->visibility('public')
                        ->multiple()
                        ->reorderable()
                        ->appendFiles()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(20480)
->removeUploadedFileButtonPosition('right')
                        ->imageResizeMode('contain')
                        ->imageResizeTargetWidth('2000')
                        ->imageResizeTargetHeight('2000')
                        ->imageResizeUpscale(false)
                        ->openable()
                        ->downloadable()
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('asset_tag')
                    ->label('ID Inventaris')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('serial')
                    ->label('Serial Number')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('assetModel.name')
                    ->label('Model')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('assetModel.category.name')
                    ->label('Category')
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'in_stock' => 'success',
                        'checked_out' => 'warning',
                        'in_repair' => 'danger',
                        'archived' => 'gray',
                        'disposed' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('location.name')
                    ->label('Location')
                    ->searchable(),
                Tables\Columns\TextColumn::make('holder_name')
                    ->label('Checked out to')
                    ->searchable(query: function ($query, string $search) {
                        return $query->whereHas('checkouts', function ($q) use ($search) {
                            $q->whereNull('checked_in_at')
                              ->where(function ($sub) use ($search) {
                                  $sub->where('primary_user', 'ilike', "%{$search}%")
                                      ->orWhere('secondary_user', 'ilike', "%{$search}%");
                              });
                        });
                    })
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('department')
                    ->label('Departemen')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('room')
                    ->label('Ruangan')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('operating_system')
                    ->label('OS')
                    ->searchable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('current_book_value')
                    ->label('Nilai Buku Sisa (Rp)')
                    ->money('IDR')
                    ->placeholder('Rp 0')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordClasses(fn (Asset $record) => $record->status === 'disposed' ? 'opacity-50 line-through' : null)
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    'in_stock' => 'In stock',
                    'checked_out' => 'Checked out',
                    'in_repair' => 'In repair',
                    'archived' => 'Archived',
                    'disposed' => 'Disposed',
                ]),
                Tables\Filters\SelectFilter::make('location_id')
                    ->relationship('location', 'name')
                    ->label('Location'),
                Tables\Filters\SelectFilter::make('department')
                    ->label('Departemen')
                    ->options(fn () => \App\Models\Asset::query()
                        ->whereNotNull('department')
                        ->where('department', '!=', '')
                        ->distinct()
                        ->pluck('department', 'department')
                        ->toArray()
                    )
                    ->searchable(),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('maintenance_now')
                        ->label('Maintenance Dadakan')
                        ->icon('heroicon-o-wrench')
                        ->color('danger')
                        ->visible(fn ($record) => $record->status !== 'disposed')
                        ->requiresConfirmation()
                        ->modalHeading(fn ($record) => "Mulai Maintenance Darurat: {$record->asset_tag}?")
                        ->modalDescription('Ini akan membuat tiket berstatus Open untuk unit aset ini segera.')
                        ->action(function ($record) {
                            $ticket = \App\Models\Ticket::create([
                                'ticket_number' => \App\Models\Ticket::generateTicketNumber(),
                                'reporter_name' => $record->holder_name !== '-' ? $record->holder_name : 'Tim IT',
                                'reporter_department' => $record->department ?? 'IT Operations',
                                'contact_number' => 'Ext IT',
                                'location_id' => $record->location_id,
                                'room' => $record->room ?? 'Ruangan IT',
                                'asset_id' => $record->id,
                                'asset_tag' => $record->asset_tag,
                                'asset_name' => "{$record->assetModel?->manufacturer} {$record->assetModel?->name}",
                                'category' => 'hardware',
                                'subject' => "Incident / Darurat - {$record->asset_tag}",
                                'description' => "Perbaikan dadakan untuk unit {$record->asset_tag}.",
                                'priority' => 'high',
                                'status' => 'open',
                                'assigned_to' => \Illuminate\Support\Facades\Auth::id() ?: 1,
                                'created_by' => \Illuminate\Support\Facades\Auth::id(),
                            ]);
                            \Filament\Notifications\Notification::make()->title("Tiket {$ticket->ticket_number} Dibuat")->success()->send();
                        }),
                Tables\Actions\Action::make('schedule_maintenance')
                    ->label('Jadwalkan Maintenance')
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->color('warning')
                    ->visible(fn (Asset $record) => $record->status !== 'disposed')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Asset $record) => "Jadwalkan Maintenance Rutin Berkala: {$record->asset_tag}?")
                    ->modalDescription('Sistem akan otomatis menerbitkan Tiket IT Service berjadwal untuk unit aset ini.')
                    ->action(function (Asset $record) {
                        $ticket = \App\Models\Ticket::create([
                            'ticket_number' => \App\Models\Ticket::generateTicketNumber(),
                            'reporter_name' => $record->holder_name !== '-' ? $record->holder_name : 'Tim IT Maintenance',
                            'reporter_department' => $record->department ?? 'IT Operations',
                            'contact_number' => 'Ext IT',
                            'location_id' => $record->location_id,
                            'room' => $record->room ?? 'Ruangan Pengerjaan',
                            'asset_id' => $record->id,
                            'asset_tag' => $record->asset_tag,
                            'asset_name' => "{$record->assetModel?->manufacturer} {$record->assetModel?->name}",
                            'category' => 'scheduled_service',
                            'subject' => "Preventive Maintenance Rutin Berkala - {$record->asset_tag}",
                            'description' => "Jadwal maintenance rutin berkala IT untuk unit {$record->asset_tag} ({$record->assetModel?->name}). Pengerjaan meliputi: Pembersihan fisik/debu, pengecekan komponen, backup data, dan update OS/antivirus.",
                            'scheduled_date' => now(),
                            'scheduled_time_slot' => '10:00 - 12:00',
                            'priority' => 'medium',
                            'status' => 'scheduled',
                            'assigned_to' => \Illuminate\Support\Facades\Auth::id() ?: 1,
                            'created_by' => \Illuminate\Support\Facades\Auth::id(),
                        ]);

                        Notification::make()
                            ->title("Tiket Maintenance {$ticket->ticket_number} Berhasil Diterbitkan")
                            ->success()
                            ->send();
                    }),
                Tables\Actions\Action::make('view_disposal')
                    ->label('Lihat Disposal')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (Asset $record) => $record->status === 'disposed')
                    ->url(fn (Asset $record) => route('filament.admin.resources.dispose-asets.index') . '?tableSearch=' . $record->asset_tag)
                    ->openUrlInNewTab(),
                Tables\Actions\Action::make('checkout')
                    ->label('Checkout')
                    ->icon('heroicon-o-arrow-right-circle')
                    ->color('warning')
                    ->visible(fn (Asset $record) => $record->status === 'in_stock' && empty($record->primary_user))
                    ->form([
                        Forms\Components\TextInput::make('primary_user')
                            ->label('Pengguna 1 (Utama)')
                            ->required(),
                        Forms\Components\TextInput::make('secondary_user')
                            ->label('Pengguna 2 (Pendamping)'),
                        Forms\Components\Select::make('department')
                            ->label('Departemen / Bagian')
                            ->options(fn () => \App\Models\Department::options())
                            ->searchable()
                            ->required(),
                        Forms\Components\TextInput::make('position')
                            ->label('Posisi / Jabatan')
                            ->required(),
                        Forms\Components\Select::make('location_id')
                            ->label('Lokasi Utama')
                            ->relationship('location', 'name')
                            ->searchable()
                            ->required(),
                        Forms\Components\TextInput::make('room')
                            ->label('Ruangan / Posisi Detail'),
                        Forms\Components\Textarea::make('notes')
                            ->label('Catatan Checkout'),
                        Forms\Components\FileUpload::make('checkout_attachments')
                            ->label('Lampiran / Bukti Serah Terima (Bisa Banyak Foto / PDF)')
                            ->disk('public')
                            ->directory('checkout-attachments')
                            ->visibility('public')
                            ->multiple()
                            ->reorderable()
                            ->appendFiles()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                            ->maxSize(20480)
->removeUploadedFileButtonPosition('right')
                            ->imageResizeMode('contain')
                            ->imageResizeTargetWidth('2000')
                            ->imageResizeTargetHeight('2000')
                            ->imageResizeUpscale(false)
                            ->openable()
                            ->downloadable(),
                    ])
                    ->action(function (Asset $record, array $data) {
                        $record->checkoutToUser(
                            $data['primary_user'],
                            $data['secondary_user'] ?? null,
                            $data['department'] ?? null,
                            $data['position'] ?? null,
                            $data['location_id'] ?? null,
                            $data['room'] ?? null,
                            null,
                            $data['notes'] ?? null,
                            $data['checkout_attachments'] ?? null
                        );

                        Notification::make()
                            ->title("Asset {$record->asset_tag} checked out to {$data['primary_user']}")
                            ->success()
                            ->send();
                    }),
                Tables\Actions\Action::make('checkin')
                    ->label('Checkin')
                    ->icon('heroicon-o-arrow-left-circle')
                    ->color('success')
                    ->visible(fn (Asset $record) => $record->status !== 'disposed' && ($record->status === 'checked_out' || !empty($record->primary_user)))
                    ->form([
                        Forms\Components\Textarea::make('notes')
                            ->label('Catatan Pengembalian (Checkin)'),

                        Forms\Components\Section::make('Pengecekan Kondisi Komponen & Aksesoris')
                            ->description('Pilih kondisi (Baik/Rusak) dan isi keterangan untuk masing-masing komponen saat pengembalian')
                            ->collapsible()
                            ->schema([
                                Forms\Components\Grid::make(3)->schema([
                                    Forms\Components\Select::make('component_checklist.layar_status')->label('1. Layar')->options(['baik' => 'Baik', 'rusak' => 'Rusak'])->default('baik')->required(),
                                    Forms\Components\TextInput::make('component_checklist.layar_notes')->label('Ket. Layar')->default('Normal')->columnSpan(2),
                                ]),
                                Forms\Components\Grid::make(3)->schema([
                                    Forms\Components\Select::make('component_checklist.keyboard_status')->label('2. Keyboard')->options(['baik' => 'Baik', 'rusak' => 'Rusak'])->default('baik')->required(),
                                    Forms\Components\TextInput::make('component_checklist.keyboard_notes')->label('Ket. Keyboard')->default('Normal')->columnSpan(2),
                                ]),
                                Forms\Components\Grid::make(3)->schema([
                                    Forms\Components\Select::make('component_checklist.ram_status')->label('3. RAM / Memory')->options(['baik' => 'Baik', 'rusak' => 'Rusak'])->default('baik')->required(),
                                    Forms\Components\TextInput::make('component_checklist.ram_notes')->label('Ket. RAM')->default('Normal')->columnSpan(2),
                                ]),
                                Forms\Components\Grid::make(3)->schema([
                                    Forms\Components\Select::make('component_checklist.ssd_status')->label('4. SSD / Storage')->options(['baik' => 'Baik', 'rusak' => 'Rusak'])->default('baik')->required(),
                                    Forms\Components\TextInput::make('component_checklist.ssd_notes')->label('Ket. Storage')->default('Normal')->columnSpan(2),
                                ]),
                                Forms\Components\Grid::make(3)->schema([
                                    Forms\Components\Select::make('component_checklist.trackpad_status')->label('5. Trackpad / Mouse')->options(['baik' => 'Baik', 'rusak' => 'Rusak'])->default('baik')->required(),
                                    Forms\Components\TextInput::make('component_checklist.trackpad_notes')->label('Ket. Trackpad')->default('Normal')->columnSpan(2),
                                ]),
                                Forms\Components\Grid::make(3)->schema([
                                    Forms\Components\Select::make('component_checklist.baterai_status')->label('6. Baterai')->options(['baik' => 'Baik', 'rusak' => 'Rusak'])->default('baik')->required(),
                                    Forms\Components\TextInput::make('component_checklist.baterai_notes')->label('Ket. Baterai')->default('Berfungsi baik')->columnSpan(2),
                                ]),
                                Forms\Components\Grid::make(3)->schema([
                                    Forms\Components\Select::make('component_checklist.hardware_status')->label('7. Hardware & CPU')->options(['baik' => 'Baik', 'rusak' => 'Rusak'])->default('baik')->required(),
                                    Forms\Components\TextInput::make('component_checklist.hardware_notes')->label('Ket. Hardware')->default('Normal')->columnSpan(2),
                                ]),
                                Forms\Components\Grid::make(3)->schema([
                                    Forms\Components\Select::make('component_checklist.charger_status')->label('8. Charger / Power')->options(['baik' => 'Baik', 'rusak' => 'Rusak'])->default('baik')->required(),
                                    Forms\Components\TextInput::make('component_checklist.charger_notes')->label('Ket. Charger')->default('Lengkap dengan kabel power')->columnSpan(2),
                                ]),
                            ]),

                        Forms\Components\FileUpload::make('checkin_attachments')
                            ->label('Lampiran / Bukti Pengembalian (Bisa Banyak Foto / PDF)')
                            ->disk('public')
                            ->directory('checkin-attachments')
                            ->visibility('public')
                            ->multiple()
                            ->reorderable()
                            ->appendFiles()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                            ->maxSize(20480)
->removeUploadedFileButtonPosition('right')
                            ->imageResizeMode('contain')
                            ->imageResizeTargetWidth('2000')
                            ->imageResizeTargetHeight('2000')
                            ->imageResizeUpscale(false)
                            ->openable()
                            ->downloadable(),
                    ])
                    ->action(function (Asset $record, array $data) {
                        $record->checkin(
                            $data['notes'] ?? null,
                            $data['checkin_attachments'] ?? null,
                            'in_stock',
                            $data['component_checklist'] ?? null
                        );

                        Notification::make()
                            ->title("Asset {$record->asset_tag} checked in")
                            ->success()
                            ->send();
                    }),
                Tables\Actions\Action::make('print_sticker')
                    ->label('Stiker Tag')
                    ->icon('heroicon-o-qr-code')
                    ->color('warning')
                    ->modalHeading(fn (Asset $record) => "Cetak Stiker Tag: {$record->asset_tag}")
                    ->modalDescription('Pilih posisi slot (1 s/d 12) pada kertas label Tom & Jerry 103.')
                    ->modalSubmitActionLabel('Buka Halaman Cetak')
                    ->form([
                        Forms\Components\Select::make('slot')
                            ->label('Posisi Slot Stiker (Tom & Jerry 103)')
                            ->options([
                                1 => 'Slot 1 (Baris 1 - Kiri)',
                                2 => 'Slot 2 (Baris 1 - Tengah)',
                                3 => 'Slot 3 (Baris 1 - Kanan)',
                                4 => 'Slot 4 (Baris 2 - Kiri)',
                                5 => 'Slot 5 (Baris 2 - Tengah)',
                                6 => 'Slot 6 (Baris 2 - Kanan)',
                                7 => 'Slot 7 (Baris 3 - Kiri)',
                                8 => 'Slot 8 (Baris 3 - Tengah)',
                                9 => 'Slot 9 (Baris 3 - Kanan)',
                                10 => 'Slot 10 (Baris 4 - Kiri)',
                                11 => 'Slot 11 (Baris 4 - Tengah)',
                                12 => 'Slot 12 (Baris 4 - Kanan)',
                            ])
                            ->default(1)
                            ->required(),
                    ])
                    ->action(function (Asset $record, array $data, $livewire) {
                        $url = route('assets.sticker-103', [
                            'asset' => $record->id,
                            'slot' => $data['slot'] ?? 1,
                        ]);
                        $livewire->js("window.open('{$url}', '_blank');");
                    }),
                Tables\Actions\Action::make('print_checkout')
                    ->label('Form Serah Terima (PDF)')
                    ->icon('heroicon-o-document-text')
                    ->color('warning')
                    ->visible(fn (\App\Models\Asset $record) => $record->checkouts()->exists())
                    ->url(fn (\App\Models\Asset $record) => route('checkouts.pdf-handover', $record->checkouts()->latest('checked_out_at')->first()))
                    ->openUrlInNewTab(),
                Tables\Actions\Action::make('print_checkin')
                    ->label('Form Pengembalian (PDF)')
                    ->icon('heroicon-o-arrow-left-on-rectangle')
                    ->color('danger')
                    ->visible(fn (\App\Models\Asset $record) => $record->checkouts()->whereNotNull('checked_in_at')->exists())
                    ->url(fn (\App\Models\Asset $record) => route('checkouts.pdf-return', $record->checkouts()->whereNotNull('checked_in_at')->latest('checked_in_at')->first()))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make()
                    ->visible(fn (Asset $record) => $record->status !== 'disposed'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Asset $record) => $record->status !== 'disposed'),
                ])->label('Actions')->icon('heroicon-m-ellipsis-vertical')->button(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('print_selected_stickers')
                        ->label('Cetak Stiker Terpilih (103)')
                        ->icon('heroicon-o-qr-code')
                        ->color('warning')
                        ->modalHeading('Cetak Stiker Aset Terpilih (Tom & Jerry 103)')
                        ->modalDescription('Pilih posisi slot mulai (1 s/d 12) pada lembar label Tom & Jerry.')
                        ->form([
                            Forms\Components\Select::make('start_slot')
                                ->label('Mulai Cetak Dari Posisi Slot')
                                ->options([
                                    1 => 'Slot 1 (Baris 1 - Kiri)',
                                    2 => 'Slot 2 (Baris 1 - Tengah)',
                                    3 => 'Slot 3 (Baris 1 - Kanan)',
                                    4 => 'Slot 4 (Baris 2 - Kiri)',
                                    5 => 'Slot 5 (Baris 2 - Tengah)',
                                    6 => 'Slot 6 (Baris 2 - Kanan)',
                                    7 => 'Slot 7 (Baris 3 - Kiri)',
                                    8 => 'Slot 8 (Baris 3 - Tengah)',
                                    9 => 'Slot 9 (Baris 3 - Kanan)',
                                    10 => 'Slot 10 (Baris 4 - Kiri)',
                                    11 => 'Slot 11 (Baris 4 - Tengah)',
                                    12 => 'Slot 12 (Baris 4 - Kanan)',
                                ])
                                ->default(1)
                                ->required(),
                        ])
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records, array $data, $livewire) {
                            $ids = implode(',', $records->pluck('id')->toArray());
                            $url = route('assets.sticker-103.bulk') . '?asset_ids=' . $ids . '&slot=' . ($data['start_slot'] ?? 1);
                            $livewire->js("window.open('{$url}', '_blank');");
                        }),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }


    public static function getRelations(): array
    {
        return [
            CheckoutsRelationManager::class,
            TicketsRelationManager::class,
            PengajuanAsetsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAssets::route('/'),
            'create' => Pages\CreateAsset::route('/create'),
            'edit' => Pages\EditAsset::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'assetModel.category',
                'location',
                'checkouts',
                'currentCheckout',
            ]);
    }
}

