<?php

namespace App\Filament\Resources\DisposeAsetResource\Pages;

use App\Filament\Resources\DisposeAsetResource;
use App\Models\Asset;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateDisposeAset extends CreateRecord
{
    protected static string $resource = DisposeAsetResource::class;

    /**
     * Prefill dari panel gap: /admin/dispose-asets/create?asset_id=123
     */
    public function mount(): void
    {
        parent::mount();

        $assetId = (int) request()->integer('asset_id');
        if ($assetId <= 0) {
            return;
        }

        $asset = Asset::with('assetModel')->find($assetId);
        if (!$asset) {
            return;
        }

        $this->form->fill([
            'asset_id' => $asset->getKey(),
            'asset_tag' => $asset->asset_tag,
            'asset_name' => trim("{$asset->assetModel?->manufacturer} {$asset->assetModel?->name}"),
            // Penanda khusus untuk disposisi yang terjadi sebelum sistem dipakai.
            'disposal_reason' => 'DISPOSED SEBELUM HANDOVER | ' . ($asset->notes ?: 'Unit sudah tidak ada / dibuang sebelum sistem dipakai.'),
        ]);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = Auth::id();
        return $data;
    }
}
