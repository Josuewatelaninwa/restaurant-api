<?php

namespace App\Events;

/**
 * Diffuse une nouvelle réservation, demandée depuis le QR code ou saisie par le personnel.
 */
class ReservationCreated extends ReservationBroadcastEvent
{
    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    public function broadcastAs(): string
    {
        return 'reservation.creee';
    }
}
