<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_the_expected_restaurant_data(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseCount('categories', 4);
        $this->assertDatabaseCount('menu_items', 15);
        $this->assertDatabaseCount('restaurant_tables', 8);

        foreach ([
            'admin@resto.test' => 'admin',
            'serveur@resto.test' => 'serveur',
            'cuisinier@resto.test' => 'cuisinier',
            'caissier@resto.test' => 'caissier',
        ] as $email => $role) {
            $this->assertDatabaseHas('users', [
                'email' => $email,
                'role' => $role,
                'actif' => true,
            ]);
        }

        $this->assertTrue(Hash::check(
            'password123',
            User::query()->where('email', 'admin@resto.test')->value('password'),
        ));
    }
}
