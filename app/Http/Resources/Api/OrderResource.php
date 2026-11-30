<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Expose la commande et ses relations uniquement lorsqu'elles sont chargées.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'statut' => $this->statut->value,
            'nom_client' => $this->nom_client,
            'total' => (float) $this->total,
            'table' => $this->whenLoaded('restaurantTable', fn () => $this->restaurantTable === null
                ? null
                : [
                    'id' => $this->restaurantTable->id,
                    'numero' => $this->restaurantTable->numero,
                ]),
            'serveur' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'nom' => $this->user->name,
            ]),
            'items' => OrderItemResource::collection($this->whenLoaded('orderItems')),
            'created_at' => $this->created_at,
            'preparation_started_at' => $this->preparation_started_at,
            'ready_at' => $this->ready_at,
            'served_at' => $this->served_at,
        ];
    }
}
