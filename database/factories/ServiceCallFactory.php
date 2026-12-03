<?php

namespace Database\Factories;

use App\Models\RestaurantTable;
use App\Models\ServiceCall;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceCall>
 */
class ServiceCallFactory extends Factory
{
    /**
     * Définit les attributs par défaut du modèle : un appel de serveur encore en attente.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'restaurant_table_id' => RestaurantTable::factory(),
            'type' => 'serveur',
            'statut' => 'en_attente',
        ];
    }

    /**
     * Indique que l'appel a déjà été pris en charge par le membre du personnel donné.
     */
    public function handledBy(User $staffMember): static
    {
        return $this->state(fn (array $attributes): array => [
            'statut' => 'traite',
            'traite_par_id' => $staffMember->id,
            'traite_at' => now(),
        ]);
    }
}
