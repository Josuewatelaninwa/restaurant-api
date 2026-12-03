<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Diffuse la suppression d'une commande par l'administrateur.
 *
 * La commande n'existe plus en base : l'événement transporte seulement ses identifiants.
 */
class OrderDeleted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    /**
     * Prépare l'événement avec les informations de la commande supprimée.
     */
    public function __construct(
        public int $orderId,
        public ?int $tableId,
        public string $status,
    ) {}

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
     * Retourne le nom de l'événement reçu par les applications.
     */
    public function broadcastAs(): string
    {
        return 'commande.supprimee';
    }

    /**
     * Fournit les identifiants de la commande supprimée.
     *
     * @return array{commande_id: int, table_id: int|null, statut: string}
     */
    public function broadcastWith(): array
    {
        return [
            'commande_id' => $this->orderId,
            'table_id' => $this->tableId,
            'statut' => $this->status,
        ];
    }
}
