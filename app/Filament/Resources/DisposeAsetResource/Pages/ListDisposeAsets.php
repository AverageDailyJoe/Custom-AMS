<?php

namespace App\Filament\Resources\DisposeAsetResource\Pages;

use App\Filament\Resources\DisposeAsetResource;
use App\Filament\Resources\DisposeAsetResource\Widgets\DisposedWithoutDisposalWidget;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListDisposeAsets extends ListRecords
{
    protected static string $resource = DisposeAsetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Buat Disposal Baru'),
        ];
    }

    /**
     * Panel "Disposed tapi belum punya dokumen disposal" ditaruh di atas tabel utama,
     * supaya aset yang statusnya sudah disposed tapi belum berdisposal tetap terlihat.
     */
    protected function getHeaderWidgets(): array
    {
        return [
            DisposedWithoutDisposalWidget::class,
        ];
    }
}
