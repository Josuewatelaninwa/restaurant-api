<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * Définit les attributs par défaut du modèle : une facture d'une commande payée.
     *
     * Le numéro suit le format réel (FAC-AAAA-000001) sans passer par le compteur annuel.
     * La copie figée reste vide, comme pour une facture émise avant son existence :
     * elle est enregistrée à la génération suivante du PDF.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory()->state(['statut' => 'payee']),
            'numero' => sprintf('FAC-%d-%06d', now()->year, fake()->unique()->numberBetween(1, 999999)),
            'issued_at' => now(),
        ];
    }
}
