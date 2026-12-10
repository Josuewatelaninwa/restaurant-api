<?php

namespace App\Broadcasting;

use App\Models\User;

class ReservationsChannel
{
    /**
     * Autorise les serveurs et administrateurs actifs à recevoir les réservations, qui
     * contiennent le téléphone des clients.
     */
    public function join(User $user): bool
    {
        return $user->actif && in_array($user->role, ['admin', 'serveur'], true);
    }
}
