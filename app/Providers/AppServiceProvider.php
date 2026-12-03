<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Configure les services de l'application, dont la limite des envois depuis le QR code d'une table.
     */
    public function boot(): void
    {
        RateLimiter::for('table-qr', function (Request $request): Limit {
            return Limit::perMinute(10)->by(
                $request->route()?->originalParameter('table').'|'.$request->ip(),
            );
        });
    }
}
