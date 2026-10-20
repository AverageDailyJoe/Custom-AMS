<?php

namespace App\Filament\Pages\Auth;

use Filament\Pages\Auth\Register as BaseRegister;

/**
 * Registrasi mandiri di panel user.
 *
 * PENTING (keamanan): kolom users.role punya default 'admin' di database, dan
 * form registrasi Filament tidak pernah mengisi role. Akibatnya setiap orang
 * yang mendaftar lewat /user/register otomatis menjadi ADMIN dan bisa membuka
 * panel /admin. Di sini role dipaksa 'user'.
 */
class CustomRegister extends BaseRegister
{
    protected function mutateFormDataBeforeRegister(array $data): array
    {
        $data = parent::mutateFormDataBeforeRegister($data);

        $data['role'] = 'user';

        return $data;
    }
}
