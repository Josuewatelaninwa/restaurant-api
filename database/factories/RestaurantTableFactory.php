<?php

namespace Database\Factories;

use App\Models\RestaurantTable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RestaurantTable>
 */
class RestaurantTableFactory extends Factory
{
    /**
     * Définit les attributs par défaut du modèle.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'numero' => fake()->unique()->numberBetween(1, 100),
            'capacite' => fake()->randomElement([2, 4, 6, 8]),
            'statut' => 'libre',
            'qr_token' => RestaurantTable::newQrToken(),
        ];
    }
}
