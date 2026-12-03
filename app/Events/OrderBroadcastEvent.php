<?php

namespace App\Events;

use App\Http\Resources\Api\OrderResource;
use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\WithoutRelations;
use Illuminate\Queue\SerializesModels;

/**
 * Base des événements de commande diffusés en temps réel sur le canal privé « commandes ».
 *
 * L'événement part après la validation de la transaction, puis la file d'attente le transmet à Reverb.
 */
abstract class OrderBroadcastEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Prépare l'événement pour la commande concernée.
     */
    public function __construct(#[WithoutRelations] public Order $order) {}

    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    abstract public function broadcastAs(): string;

    /**
     * Diffuse l'événement au personnel qui suit les commandes.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('commandes')];
    }

    /**
     * Fournit la commande complète, au même format JSON que l'API.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['commande' => $this->orderData()];
    }

    /**
     * Retourne la commande avec ses relations, telle que GET /orders/{order} la renvoie.
     *
     * @return array<string, mixed>
     */
    protected function orderData(): array
    {
        $this->order->loadMissing([
            'restaurantTable',
            'user',
            'orderItems.menuItem',
            'payments.caissier',
        ]);

        return OrderResource::make($this->order)->response()->getData(true)['data'];
    }
}
