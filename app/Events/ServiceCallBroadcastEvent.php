<?php

namespace App\Events;

use App\Http\Resources\Api\ServiceCallResource;
use App\Models\ServiceCall;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\WithoutRelations;
use Illuminate\Queue\SerializesModels;

/**
 * Base des événements d'appel diffusés en temps réel sur le canal privé « appels ».
 */
abstract class ServiceCallBroadcastEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Prépare l'événement pour l'appel concerné.
     */
    public function __construct(#[WithoutRelations] public ServiceCall $serviceCall) {}

    /**
     * Retourne le nom de l'événement reçu par les applications.
     */
    abstract public function broadcastAs(): string;

    /**
     * Diffuse l'événement aux serveurs, caissiers et administrateurs.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('appels')];
    }

    /**
     * Fournit l'appel complet, au même format JSON que l'API.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->serviceCall->loadMissing(['restaurantTable', 'traitePar']);

        return ['appel' => ServiceCallResource::make($this->serviceCall)->response()->getData(true)['data']];
    }
}
