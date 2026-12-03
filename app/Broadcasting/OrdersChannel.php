<?php

namespace App\Broadcasting;

use App\Models\User;

class OrdersChannel
{
    /**
     * Autorise tout membre actif du personnel à suivre les commandes en temps réel.
     */
    public function join(User $user): bool
    {
        return $user->actif && in_array($user->role, User::ROLES, true);
    }
}
