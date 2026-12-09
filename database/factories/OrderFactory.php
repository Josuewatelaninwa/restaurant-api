<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Définit les attributs par défaut du modèle : une commande prise et confirmée par un serveur.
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
            'origine' => 'serveur',
            'total' => 0,
            'validated_at' => now(),
        ];
    }

    /**
     * Indique une commande passée depuis le QR code d'une table, en attente de validation par un serveur.
     */
    public function awaitingValidation(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => 'sur_place',
            'restaurant_table_id' => RestaurantTable::factory(),
            'qr_table_id' => fn (array $attributes): mixed => $attributes['restaurant_table_id'],
            'user_id' => null,
            'statut' => 'a_valider',
            'origine' => 'qr',
            'validated_at' => null,
        ]);
    }
}
