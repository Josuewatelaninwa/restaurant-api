<?php

namespace App\Http\Resources\Api;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderItem
 */
class OrderItemResource extends JsonResource
{
    /**
     * Expose l'article, le nom du plat chargé et son sous-total numérique.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'menu_item_id' => $this->menu_item_id,
            'nom' => $this->whenLoaded('menuItem', fn () => $this->menuItem?->nom),
            'quantite' => $this->quantite,
            'prix_unitaire' => (float) $this->prix_unitaire,
            'sous_total' => round((float) $this->prix_unitaire * $this->quantite, 2),
            'note' => $this->note,
        ];
    }
}
