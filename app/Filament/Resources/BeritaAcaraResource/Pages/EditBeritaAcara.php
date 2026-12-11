<?php

namespace App\Filament\Resources\BeritaAcaraResource\Pages;

use App\Filament\Resources\BeritaAcaraResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditBeritaAcara extends EditRecord
{
    protected static string $resource = BeritaAcaraResource::class;

    /**
     * Data lama hanya punya SATU unit (kolom asset_tag/asset_name/quantity/
     * completeness). Saat dibuka di form baru, isi repeater dari kolom lama
     * supaya dokumen lama tidak tampil kosong dan tetap bisa disunting.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $items = $data['assets_items'] ?? [];

        if (is_string($items)) {
            $items = json_decode($items, true) ?: [];
        }

        if (empty($items)) {
            $tag = $data['asset_tag'] ?? null;
            $name = $data['asset_name'] ?? null;

            if ($tag || $name) {
                $items = [[
                    'asset_id' => $data['asset_id'] ?? null,
                    'asset_tag' => $tag,
                    'asset_name' => $name,
                    'quantity' => $data['quantity'] ?? '1 Unit',
                    'completeness' => $data['completeness'] ?? null,
                ]];
            }
        }

        $data['assets_items'] = $items;

        return $data;
    }

    /**
     * Kolom lama ikut disegarkan dari unit pertama, supaya data yang masih
     * dibaca bagian lain (laporan, filter) tetap konsisten.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $items = $data['assets_items'] ?? [];

        if (is_array($items) && $items !== []) {
            $first = $items[0];

            $data['asset_id'] = $first['asset_id'] ?? null;
            $data['asset_tag'] = $first['asset_tag'] ?? null;
            $data['asset_name'] = $first['asset_name'] ?? null;
            $data['quantity'] = $first['quantity'] ?? '1 Unit';
            $data['completeness'] = $first['completeness'] ?? null;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('pdf_berita_acara')
                ->label('Cetak PDF')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->url(fn ($record) => route('berita-acaras.pdf', $record))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }
}
