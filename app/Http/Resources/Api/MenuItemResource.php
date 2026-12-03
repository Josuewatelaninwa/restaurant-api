<?php

namespace App\Http\Resources\Api;

use App\Models\MenuItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MenuItem
 */
class MenuItemResource extends JsonResource
{
    /**
     * Expose les informations du plat et sa catégorie uniquement si elle est chargée.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->nom,
            'description' => $this->description,
            'prix' => (float) $this->prix,
            'disponible' => $this->disponible,
            'image_url' => $this->image ? asset('storage/'.$this->image) : null,
            'category' => CategoryResource::make($this->whenLoaded('category')),
        ];
    }
}
