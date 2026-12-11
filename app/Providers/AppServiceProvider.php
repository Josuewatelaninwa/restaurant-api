<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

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
     * Configure les limites de débit et la règle commune des mots de passe.
     *
     * - `login` : 5 essais par minute pour un même e-mail depuis une même adresse IP. Plusieurs
     *   membres du personnel peuvent donc se connecter en même temps depuis le Wi-Fi du restaurant.
     * - `table-qr` : 10 envois par minute (commande, appel, réservation) par table et par appareil.
     * - `table-qr-cart` : 60 mises à jour du panier par minute par table et par appareil, car
     *   chaque appui sur + ou − de la page QR envoie une requête.
     * - Mots de passe : 8 caractères au moins, avec au moins une lettre et un chiffre.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');

            return Limit::perMinute(5)->by(
                (is_string($email) ? Str::lower(trim($email)) : '').'|'.$request->ip(),
            );
        });

        RateLimiter::for('table-qr', function (Request $request): Limit {
            return Limit::perMinute(10)->by(
                $request->route()?->originalParameter('table').'|'.$request->ip(),
            );
        });

        RateLimiter::for('table-qr-cart', function (Request $request): Limit {
            return Limit::perMinute(60)->by(
                $request->route()?->originalParameter('table').'|'.$request->ip(),
            );
        });

        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());
    }
}
