<?php

namespace App\Http\Resources\Api;

use App\Models\RestaurantTable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RestaurantTable
 */
class RestaurantTableResource extends JsonResource
{
    /**
     * Expose les informations publiques d'une table du restaurant.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'capacite' => $this->capacite,
            'statut' => $this->statut,
        ];
    }
}
