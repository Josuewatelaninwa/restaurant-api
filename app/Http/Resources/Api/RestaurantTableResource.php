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
     * Expose les informations d'une table ; l'adresse de son QR code n'est visible que par l'administrateur.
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
            'qr_url' => $this->when(
                $request->user()?->role === 'admin',
                fn (): string => $this->qrUrl(),
            ),
        ];
    }
}
