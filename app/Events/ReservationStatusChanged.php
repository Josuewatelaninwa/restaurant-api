<?php

namespace App\Events;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Queue\Attributes\WithoutRelations;

/**
 * Diffuse le changement de statut d'une réservation (confirmée, annulée ou honorée), avec son statut précédent.
 */
class ReservationStatusChanged extends ReservationBroadcastEvent
{
    /**
     * Prépare l'événement pour la réservation et le statut qu'elle vient de quitter.
     */
    public function __construct(#[WithoutRelations] Reservation $reservation, public ReservationStatus $previousStatus)
    {
        parent::__construct($reservation);
    }

    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    public function broadcastAs(): string
    {
        return 'reservation.statut-modifie';
    }

    /**
     * Fournit la réservation complète et son statut précédent.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            ...parent::broadcastWith(),
            'ancien_statut' => $this->previousStatus->value,
        ];
    }
}
