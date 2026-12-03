<?php

namespace App\Http\Resources\Api;

use App\Models\ServiceCall;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ServiceCall
 */
class ServiceCallResource extends JsonResource
{
    /**
     * Expose l'appel, sa table et le membre du personnel qui l'a pris en charge, s'ils sont chargés.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'statut' => $this->statut,
            'table' => $this->whenLoaded('restaurantTable', fn (): array => [
                'id' => $this->restaurantTable->id,
                'numero' => $this->restaurantTable->numero,
            ]),
            'traite_par' => $this->whenLoaded('traitePar', fn (): ?array => $this->traitePar === null
                ? null
                : [
                    'id' => $this->traitePar->id,
                    'nom' => $this->traitePar->name,
                ]),
            'created_at' => $this->created_at,
            'traite_at' => $this->traite_at,
        ];
    }
}
