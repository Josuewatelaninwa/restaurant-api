<?php

namespace App\Http\Resources\Api;

use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reservation
 */
class ReservationResource extends JsonResource
{
    /**
     * Expose la réservation. date_heure et fin_prevue sont données à l'heure du restaurant,
     * avec leur décalage (par exemple « 2026-12-20T19:30:00+02:00 ») ; la table n'apparaît
     * que si elle est chargée, et vaut null tant qu'aucune table n'est attribuée.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom_client' => $this->nom_client,
            'telephone' => $this->telephone,
            'date_heure' => $this->date_heure->toIso8601String(),
            'fin_prevue' => $this->endsAt()->toIso8601String(),
            'nombre_personnes' => $this->nombre_personnes,
            'note' => $this->note,
            'statut' => $this->statut->value,
            'origine' => $this->origine,
            'table' => $this->whenLoaded('restaurantTable', fn (): ?array => $this->restaurantTable === null
                ? null
                : [
                    'id' => $this->restaurantTable->id,
                    'numero' => $this->restaurantTable->numero,
                ]),
            'created_at' => $this->created_at,
        ];
    }
}
