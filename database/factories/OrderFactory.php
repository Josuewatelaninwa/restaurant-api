<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Définit les attributs par défaut du modèle.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'emporter',
            'restaurant_table_id' => null,
            'user_id' => User::factory(),
            'nom_client' => fake()->name(),
            'statut' => 'en_attente',
            'total' => 0,
        ];
    }
}
