<?php

namespace App\Providers;

use App\Http\Responses\CustomLogoutResponse;
use Filament\Http\Responses\Auth\Contracts\LogoutResponse as LogoutResponseContract;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->bind(LogoutResponseContract::class, CustomLogoutResponse::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Force HTTPS & Server HTTPS flag - app berjalan di balik Nginx / Cloudflare reverse proxy.
        // DEFAULT: selalu aktif (perilaku production tidak berubah).
        // Untuk development lokal (`php artisan serve` di http://127.0.0.1:8000),
        // set FORCE_HTTPS=false di .env supaya tidak dialihkan paksa ke https.
        $forceHttps = filter_var(config('app.force_https', true), FILTER_VALIDATE_BOOL);

        if ($forceHttps) {
            URL::forceScheme('https');
            request()->server->set('HTTPS', 'on');
        }
    }
}
