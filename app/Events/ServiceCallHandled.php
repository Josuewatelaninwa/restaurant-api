<?php

namespace App\Events;

/**
 * Diffuse la prise en charge d'un appel, pour le retirer des écrans des autres membres du personnel.
 */
class ServiceCallHandled extends ServiceCallBroadcastEvent
{
    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    public function broadcastAs(): string
    {
        return 'appel.traite';
    }
}
