<?php

namespace App\Providers\Filament;

use App\Filament\Resources\UserTicketResource;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class UserPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $middleware = [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            AuthenticateSession::class,
            ShareErrorsFromSession::class,
            SubstituteBindings::class,
            DisableBladeIconComponents::class,
            DispatchServingFilamentEvent::class,
        ];

        if (!app()->environment(['local', 'testing'])) {
            $middleware = array_merge($middleware, [PreventRequestForgery::class]);
        }

        return $panel
            ->id('user')
            ->path('user')
            ->login(\App\Filament\Pages\Auth\CustomLogin::class)
            // Registrasi mandiri DINONAKTIFKAN (20 Okt 2026): halaman /user/register
            // terbuka untuk umum tanpa batasan domain, dan setiap akun baru langsung
            // bisa mengakses route export/rekap yang saat itu hanya butuh login.
            // Pembuatan akun sekarang lewat admin (/admin/users) atau alur OTP
            // berdomain korporat di /register.
            // ->registration(\App\Filament\Pages\Auth\CustomRegister::class)
            ->passwordReset()  // OTP disabled sementara, pakai reset password manual Filament
            ->brandName('GTK Portal - Service User')
            ->brandLogo(fn () => asset('images/logo.png'))
            ->brandLogoHeight('2.5rem')
            ->favicon(fn () => asset('images/logo.png'))
            ->colors([
                'primary' => Color::hex('#0d630d'),
            ])
            ->resources([
                UserTicketResource::class,
            ])
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                \App\Filament\Widgets\UserHelpdeskInfoWidget::class,
                \App\Filament\Widgets\UserStatsOverviewWidget::class,
                \App\Filament\Widgets\UserRecentTicketsWidget::class,
            ])
            ->middleware($middleware)
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
