<?php

namespace App\Filament\Resources\BeritaAcaraResource\Pages;

use App\Filament\Resources\BeritaAcaraResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateBeritaAcara extends CreateRecord
{
    protected static string $resource = BeritaAcaraResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = Auth::id();

        if (empty($data['title'])) {
            $data['title'] = 'Berita Acara IT';
        }

        // Isi juga kolom lama dari unit pertama, supaya bagian lain yang masih
        // membaca asset_tag/asset_name (laporan, filter) tetap mendapat data.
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
}
