<?php

namespace App\Events;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Queue\Attributes\WithoutRelations;

/**
 * Diffuse le changement de statut d'une commande, avec son statut précédent.
 */
class OrderStatusChanged extends OrderBroadcastEvent
{
    /**
     * Prépare l'événement pour la commande et le statut qu'elle vient de quitter.
     */
    public function __construct(#[WithoutRelations] Order $order, public OrderStatus $previousStatus)
    {
        parent::__construct($order);
    }

    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    public function broadcastAs(): string
    {
        return 'commande.statut-modifie';
    }

    /**
     * Fournit la commande complète et son statut précédent.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'commande' => $this->orderData(),
            'ancien_statut' => $this->previousStatus->value,
        ];
    }
}
