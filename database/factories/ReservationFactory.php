<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\RestaurantTable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * Définit les attributs par défaut du modèle : une demande envoyée depuis le QR code,
     * pour dans trois jours à 19 h 30, sans table attribuée.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nom_client' => fake()->name(),
            'telephone' => fake()->numerify('+243 9## ### ###'),
            'date_heure' => now()->addDays(3)->setTime(19, 30),
            'nombre_personnes' => fake()->numberBetween(1, 8),
            'note' => null,
            'restaurant_table_id' => null,
            'statut' => 'demandee',
            'origine' => 'qr',
        ];
    }

    /**
     * Indique une réservation confirmée, avec une table attribuée.
     */
    public function confirmed(?RestaurantTable $table = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'statut' => 'confirmee',
            'restaurant_table_id' => $table?->id ?? RestaurantTable::factory(),
        ]);
    }

    /**
     * Indique une réservation annulée.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'statut' => 'annulee',
        ]);
    }

    /**
     * Indique une réservation honorée : le client est venu à la table attribuée.
     */
    public function honored(?RestaurantTable $table = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'statut' => 'honoree',
            'restaurant_table_id' => $table?->id ?? RestaurantTable::factory(),
        ]);
    }

    /**
     * Indique une réservation saisie par le personnel.
     */
    public function byStaff(): static
    {
        return $this->state(fn (array $attributes): array => [
            'origine' => 'personnel',
        ]);
    }
}
