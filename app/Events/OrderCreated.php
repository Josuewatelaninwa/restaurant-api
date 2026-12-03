<?php

namespace App\Events;

/**
 * Diffuse une nouvelle commande : prise par un serveur, ou passée par QR code et en attente de validation.
 */
class OrderCreated extends OrderBroadcastEvent
{
    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    public function broadcastAs(): string
    {
        return 'commande.creee';
    }
}
