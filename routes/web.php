<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HandoverFormController;
use App\Http\Controllers\Auth\OtpRegisterController;
use App\Http\Controllers\Auth\OtpResetPasswordController;

use App\Filament\Pages\Auth\CustomLogin;
use Filament\Facades\Filament;

Route::get('/', function () {
    if (auth()->check()) {
        return (auth()->user() && method_exists(auth()->user(), 'isAdmin') && auth()->user()->isAdmin())
            ? redirect('/admin')
            : redirect('/user');
    }
    return redirect('/gondowangi/login');
});

Route::get('/gondowangi/login', function () {
    if (auth()->check()) {
        return (auth()->user() && method_exists(auth()->user(), 'isAdmin') && auth()->user()->isAdmin())
            ? redirect('/admin')
            : redirect('/user');
    }
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    return app()->make(CustomLogin::class)();
})->middleware([
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Routing\Middleware\SubstituteBindings::class,
    \Filament\Http\Middleware\DisableBladeIconComponents::class,
    \Filament\Http\Middleware\DispatchServingFilamentEvent::class,
])->name('gondowangi.login');

Route::post('/gondowangi/login', function () {
    return redirect('/gondowangi/login');
});

Route::get('/login', function () {
    return redirect('/gondowangi/login');
})->name('login');

Route::get('/admin/login', function () {
    return redirect('/gondowangi/login');
})->name('filament.admin.auth.login');

Route::get('/user/login', function () {
    return redirect('/gondowangi/login');
})->name('filament.user.auth.login');

Route::get('/verify/{token}', [\App\Http\Controllers\AssetVerificationController::class, 'show'])->name('asset.verify');

Route::middleware(['auth'])->group(function () {
    // Boleh diakses user biasa, TAPI hanya untuk tiket miliknya sendiri
    // (kepemilikan dicek di HandoverFormController::downloadTicket).
    Route::get('/admin/tickets/{ticket}/pdf', [HandoverFormController::class, 'downloadTicket'])->name('tickets.pdf');
});

// Route khusus admin & staff IT. Sebelumnya hanya 'auth', sehingga user biasa
// bisa mengunduh rekap aset, rekap tiket, form serah terima karyawan, dll.
Route::middleware(['auth', \App\Http\Middleware\EnsureUserIsAdmin::class])->group(function () {
    Route::get('/admin/checkouts/{checkout}/pdf-handover', [HandoverFormController::class, 'downloadHandover'])->name('checkouts.pdf-handover');
    Route::get('/admin/checkouts/{checkout}/pdf-return', [HandoverFormController::class, 'downloadReturn'])->name('checkouts.pdf-return');
    Route::get('/admin/berita-acaras/{beritaAcara}/pdf', [HandoverFormController::class, 'downloadBeritaAcara'])->name('berita-acaras.pdf');
    Route::get('/admin/pengajuan-asets/{pengajuanAset}/pdf-ppb', [HandoverFormController::class, 'downloadPengajuanAset'])->name('pengajuan-asets.pdf-ppb');
    Route::get('/admin/pengajuan-asets/{pengajuanAset}/pdf-lbs', [HandoverFormController::class, 'downloadLBS'])->name('pengajuan-asets.pdf-lbs');
    Route::get('/admin/pengajuan-asets/{pengajuanAset}/pdf', [HandoverFormController::class, 'downloadPengajuanAset'])->name('pengajuan-asets.pdf');
    Route::get('/admin/dispose-asets/{disposeAset}/pdf', [HandoverFormController::class, 'downloadDisposal'])->name('dispose-asets.pdf');
    Route::get('/admin/dispose-asets/{disposeAset}/pdf-serah-terima', [HandoverFormController::class, 'downloadSerahTerimaDisposal'])->name('dispose-asets.pdf-serah-terima');
    Route::get('/admin/dispose-asets/{disposeAset}/pdf-quotation', [HandoverFormController::class, 'downloadQuotationDisposal'])->name('dispose-asets.pdf-quotation');
    Route::get('/admin/rekap-aset/pdf', [HandoverFormController::class, 'downloadRekapAset'])->name('rekap-aset.pdf');
    Route::get('/admin/rekap-aset/excel', [HandoverFormController::class, 'exportAsetExcel'])->name('rekap-aset.excel');
    Route::get('/admin/rekap-tiket/pdf', [HandoverFormController::class, 'downloadRekapTiket'])->name('rekap-tiket.pdf');
    Route::get('/admin/laporan/download', [\App\Http\Controllers\ReportExportController::class, 'download'])->name('laporan.download');
    Route::get('/admin/rekap-penambahan-aset/excel', [\App\Http\Controllers\RekapPenambahanAsetController::class, 'export'])->name('rekap-penambahan-aset.excel');
    Route::get('/admin/assets/sticker-103', [HandoverFormController::class, 'downloadSticker103'])->name('assets.sticker-103.bulk');
    Route::get('/admin/assets/{asset}/sticker-103', [HandoverFormController::class, 'downloadSticker103'])->name('assets.sticker-103');
});


/*
 * Penyaji file lampiran.
 *
 * Dulu membaca langsung dari storage_path() sehingga hanya bekerja untuk disk
 * lokal. Sekarang lewat Storage facade, jadi tetap benar ketika lampiran
 * dipindah ke object storage (S3/R2) di lingkungan serverless.
 *
 * Di Cloud Run, URL publik berasal langsung dari R2; route ini menjadi
 * cadangan untuk disk lokal dan untuk menjaga kompatibilitas URL lama.
 */
Route::get('/storage/{path}', function (string $path) {
    // Cegah path traversal & akses dotfile (.env, .gitignore, dsb)
    abort_if(str_contains($path, '..'), 404);
    abort_if(
        collect(explode('/', $path))->contains(fn ($seg) => $seg !== '' && str_starts_with($seg, '.')),
        404
    );

    /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
    $disk = \Illuminate\Support\Facades\Storage::disk('public');

    if ($disk->exists($path)) {
        return $disk->response($path);
    }

    // Cadangan: file lama yang tersimpan di storage/app (di luar disk public)
    $private = \Illuminate\Support\Facades\Storage::disk('local');
    abort_unless($private->exists($path), 404);

    return $private->response($path);
})->where('path', '.*')->name('storage.file');

/*
 * Endpoint cron internal untuk serverless (Render Cron / cron-job.org /
 * Cloud Scheduler). Di VPS, pengingat SLA dijalankan oleh scheduler Laravel;
 * di serverless tidak ada cron, sehingga dipanggil dari luar via HTTP.
 *
 * Aman karena butuh token yang cocok dengan CRON_TOKEN (header X-Cron-Token
 * atau query ?token=...), dan dibatasi throttle.
 */
Route::match(['GET', 'POST'], '/internal/cron/sla', function (\Illuminate\Http\Request $request) {
    $expected = (string) config('app.cron_token');
    $token = (string) ($request->header('X-Cron-Token') ?? $request->query('token', ''));

    // Tanpa token terkonfigurasi -> endpoint dinonaktifkan.
    if ($expected === '') {
        abort(404);
    }

    abort_unless(hash_equals($expected, $token), 403, 'Token cron tidak valid.');

    \Illuminate\Support\Facades\Artisan::call('ams:check-ticket-sla');

    return response('ok', 200, ['Content-Type' => 'text/plain']);
})->middleware('throttle:10,1')->name('internal.cron.sla');

// Registrasi mandiri DINONAKTIFKAN (20 Okt 2026).
// Alasan: jalur pendaftaran publik dipakai untuk membuat akun tanpa kontrol.
// Pembuatan akun sekarang hanya lewat admin: /admin/users.
// Nama route tetap didaftarkan (tapi selalu 404) supaya route('register') di
// view lama tidak melempar RouteNotFoundException.
Route::any('/register', fn () => abort(404))->name('register');
Route::any('/register/verify-otp', fn () => abort(404))->name('otp.verify.show');
Route::any('/register/verify', fn () => abort(404))->name('otp.verify');

// Routes Reset Password & OTP dengan Protection Rate Limiting (Throttle 3x/menit)
Route::get('/forgot-password', [OtpResetPasswordController::class, 'showForgotPasswordForm'])->name('password.request');
Route::post('/forgot-password', [OtpResetPasswordController::class, 'sendResetOtp'])->name('password.email')->middleware('throttle:3,1');
Route::get('/reset-password-otp', [OtpResetPasswordController::class, 'showResetForm'])->name('password.reset.verify.show');
Route::post('/reset-password-otp', [OtpResetPasswordController::class, 'resetPassword'])->name('password.update')->middleware('throttle:5,1');

