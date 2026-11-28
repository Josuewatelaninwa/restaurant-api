<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * Définit les attributs par défaut du modèle.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'nom' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'prix' => fake()->randomFloat(2, 5, 60),
            'image' => null,
            'disponible' => true,
        ];
    }
}
