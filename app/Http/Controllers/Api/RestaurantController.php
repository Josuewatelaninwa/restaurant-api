<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Restaurant', 'Informations générales du restaurant, lues depuis la configuration du serveur.', weight: 1)]
class RestaurantController extends Controller
{
    /**
     * Retourne le nom, l'adresse, le téléphone, la devise, le fuseau horaire et les modes de paiement acceptés.
     *
     * Accessible à tous les rôles connectés. Les valeurs viennent du fichier `.env` du serveur
     * (clés `RESTAURANT_*` et `APP_TIMEZONE`) : l'application n'a rien à coder en dur.
     */
    public function show(): JsonResponse
    {
        $paymentModes = [];

        foreach ((array) config('restaurant.payment_modes', []) as $code => $label) {
            $paymentModes[] = [
                'code' => (string) $code,
                'libelle' => (string) $label,
            ];
        }

        return response()->json([
            'data' => [
                'nom' => (string) config('restaurant.name'),
                'adresse' => (string) config('restaurant.address'),
                'telephone' => (string) config('restaurant.phone'),
                'devise' => (string) config('restaurant.currency'),
                'fuseau_horaire' => (string) config('app.timezone'),
                'modes_paiement' => $paymentModes,
            ],
        ]);
    }
}
