<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DepartmentResource\Pages;
use App\Models\Department;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Master data DEPARTEMEN (grup Setup).
 *
 * Menambah/menghapus departemen yang muncul di dropdown form aset, tiket,
 * pengajuan, checkout, dan berita acara.
 */
class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Setup';

    protected static ?string $modelLabel = 'Departemen';

    protected static ?string $pluralModelLabel = 'Departemen';

    protected static ?string $navigationLabel = 'Departemen';

    protected static ?int $navigationSort = 4;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->label('Nama Departemen')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true)
                ->placeholder('Contoh: FINANCE & ACCOUNTING')
                ->helperText('Nama ini yang akan muncul di dropdown. Disarankan huruf besar agar konsisten.'),

            Forms\Components\TextInput::make('code')
                ->label('Kode Singkat')
                ->maxLength(20)
                ->placeholder('Contoh: FA, IT, HCD')
                ->helperText('Opsional. Berguna untuk laporan atau dokumen cetak.'),

            Forms\Components\Toggle::make('is_active')
                ->label('Aktif')
                ->default(true)
                ->helperText('Kalau dimatikan, departemen tidak muncul di dropdown tapi data lama tetap aman.'),

            Forms\Components\TextInput::make('sort_order')
                ->label('Urutan')
                ->numeric()
                ->default(0)
                ->helperText('Angka kecil tampil lebih dulu.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('name')
                ->label('Nama Departemen')
                ->searchable()
                ->sortable()
                ->weight('medium'),

            Tables\Columns\TextColumn::make('code')
                ->label('Kode')
                ->badge()
                ->placeholder('-')
                ->toggleable(),

            Tables\Columns\IconColumn::make('is_active')
                ->label('Aktif')
                ->boolean(),

            Tables\Columns\TextColumn::make('sort_order')
                ->label('Urutan')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),

            Tables\Columns\TextColumn::make('updated_at')
                ->label('Diubah')
                ->dateTime('d M Y H:i')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->before(function (Tables\Actions\DeleteAction $action, Department $record) {
                        // Cegah hapus kalau masih dipakai, supaya dropdown tidak
                        // kehilangan pilihan yang sedang aktif dipakai.
                        $used = $record->isUsed();

                        if ($used) {
                            \Filament\Notifications\Notification::make()
                                ->title('Tidak bisa dihapus')
                                ->body("Departemen \"{$record->name}\" masih dipakai {$used} data. Nonaktifkan saja agar tidak muncul di dropdown.")
                                ->danger()
                                ->send();

                            $action->cancel();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDepartments::route('/'),
            'create' => Pages\CreateDepartment::route('/create'),
            'edit' => Pages\EditDepartment::route('/{record}/edit'),
        ];
    }
}
