<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Définit les attributs par défaut du modèle.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'montant' => fake()->randomFloat(2, 5, 200),
            'mode' => fake()->randomElement(['especes', 'carte', 'mobile_money']),
            'caissier_id' => User::factory()->state(['role' => 'caissier']),
            'paid_at' => now(),
        ];
    }
}
