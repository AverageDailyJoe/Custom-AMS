<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi route khusus admin (export Excel/CSV, rekap PDF, stiker, PDF
 * pengajuan/disposal/berita acara/checkout) hanya untuk role admin & it_staff.
 *
 * Sebelumnya route-route ini hanya memakai middleware 'auth', sehingga user
 * biasa (termasuk akun hasil registrasi mandiri) bisa mengunduh seluruh data
 * aset, tiket, dan form serah terima karyawan hanya dengan menebak URL.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! method_exists($user, 'isAdmin') || ! $user->isAdmin()) {
            abort(403, 'Akses ditolak.');
        }

        return $next($request);
    }
}
