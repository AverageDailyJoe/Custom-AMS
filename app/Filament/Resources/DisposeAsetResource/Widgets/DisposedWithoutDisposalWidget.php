<?php

namespace App\Filament\Resources\DisposeAsetResource\Widgets;

use App\Filament\Resources\AssetResource;
use App\Filament\Resources\DisposeAsetResource;
use App\Models\Asset;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Panel "gap": menampilkan aset yang SUDAH berstatus disposed tetapi BELUM punya
 * dokumen disposal di tabel dispose_asets. Tanpa panel ini, aset seperti itu tidak
 * terlihat sama sekali di halaman Dispose Aset IT (halaman itu hanya membaca tabel
 * dispose_asets), sehingga tidak pernah dibuatkan dokumennya.
 */
class DisposedWithoutDisposalWidget extends BaseWidget
{
    protected static ?string $heading = 'Disposed tapi belum punya dokumen disposal';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    /** Sembunyikan panel otomatis kalau semua aset disposed sudah berdisposal. */
    public static function canView(): bool
    {
        return static::query()->exists();
    }

    public static function query(): Builder
    {
        return Asset::query()
            ->where('assets.status', 'disposed')
            ->whereNotExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('dispose_asets')
                    ->whereColumn('dispose_asets.asset_id', 'assets.id');
            })
            ->with('assetModel')
            ->orderBy('assets.asset_tag');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(static::query())
            ->description('Aset berikut sudah berstatus Disposed tetapi belum punya dokumen disposal (mis. disposisi terjadi sebelum sistem dipakai). Klik "Buat Disposal" untuk membuatkan dokumennya.')
            ->columns([
                Tables\Columns\TextColumn::make('asset_tag')
                    ->label('ID Inventaris')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('assetModel.name')
                    ->label('Model Unit')
                    ->limit(24)
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('condition')
                    ->label('Kondisi')
                    ->badge()
                    ->color('danger'),

                Tables\Columns\TextColumn::make('department')
                    ->label('Departemen')
                    ->limit(22)
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('notes')
                    ->label('Keterangan')
                    ->limit(45)
                    ->tooltip(fn (Asset $record): ?string => $record->notes)
                    ->placeholder('-'),
            ])
            ->actions([
                Tables\Actions\Action::make('buat_disposal')
                    ->label('Buat Disposal')
                    ->icon('heroicon-o-plus-circle')
                    ->color('success')
                    ->url(fn (Asset $record): string => DisposeAsetResource::getUrl('create', ['asset_id' => $record->getKey()])),

                Tables\Actions\Action::make('lihat_asset')
                    ->label('Lihat Aset')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (Asset $record): string => AssetResource::getUrl('edit', ['record' => $record]))
                    ->openUrlInNewTab(),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10);
    }
}
