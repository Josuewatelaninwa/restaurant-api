<?php

namespace App\Events;

/**
 * Diffuse le remplacement des articles d'une commande encore en attente.
 */
class OrderUpdated extends OrderBroadcastEvent
{
    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    public function broadcastAs(): string
    {
        return 'commande.modifiee';
    }
}
