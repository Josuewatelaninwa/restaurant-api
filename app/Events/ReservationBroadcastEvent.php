<?php

namespace App\Events;

use App\Http\Resources\Api\ReservationResource;
use App\Models\Reservation;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\WithoutRelations;
use Illuminate\Queue\SerializesModels;

/**
 * Base des événements de réservation diffusés en temps réel sur le canal privé « reservations ».
 */
abstract class ReservationBroadcastEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Prépare l'événement pour la réservation concernée.
     */
    public function __construct(#[WithoutRelations] public Reservation $reservation) {}

    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    abstract public function broadcastAs(): string;

    /**
     * Diffuse l'événement aux serveurs et administrateurs, seuls à gérer les réservations.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('reservations')];
    }

    /**
     * Fournit la réservation complète, au même format JSON que l'API.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->reservation->loadMissing('restaurantTable');

        return ['reservation' => ReservationResource::make($this->reservation)->response()->getData(true)['data']];
    }
}
