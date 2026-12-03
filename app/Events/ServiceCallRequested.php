<?php

namespace App\Events;

/**
 * Diffuse un nouvel appel de serveur ou une nouvelle demande d'addition depuis une table.
 */
class ServiceCallRequested extends ServiceCallBroadcastEvent
{
    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    public function broadcastAs(): string
    {
        return 'appel.cree';
    }
}
