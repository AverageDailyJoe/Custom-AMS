<?php

namespace App\Filament\Resources\DepartmentResource\Pages;

use App\Filament\Resources\DepartmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDepartment extends CreateRecord
{
    protected static string $resource = DepartmentResource::class;

    protected function getRedirectUrl(): string
    {
        // Kembali ke daftar supaya mudah menambah beberapa departemen berturut-turut.
        return $this->getResource()::getUrl('index');
    }
}
