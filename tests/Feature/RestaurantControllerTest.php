<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RestaurantControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Rôles du personnel qui peuvent se connecter à l'application.
     *
     * @return array<string, array{string}>
     */
    public static function authenticatedRoles(): array
    {
        return [
            'administrateur' => ['admin'],
            'serveur' => ['serveur'],
            'cuisinier' => ['cuisinier'],
            'caissier' => ['caissier'],
        ];
    }

    /**
     * Retourne 401 lorsque les informations du restaurant sont demandées sans token.
     */
    public function test_restaurant_information_requires_a_token(): void
    {
        $this->getJson('/api/v1/restaurant')->assertUnauthorized();
    }

    /**
     * Donne à chaque rôle connecté les informations du restaurant lues depuis la configuration.
     */
    #[DataProvider('authenticatedRoles')]
    public function test_each_role_receives_the_restaurant_information_from_the_configuration(string $role): void
    {
        config([
            'app.timezone' => 'Africa/Lubumbashi',
            'restaurant.name' => 'Furaha Restaurant',
            'restaurant.address' => '12 avenue du Lac, Goma',
            'restaurant.phone' => '+243 000 000 000',
            'restaurant.currency' => 'USD',
            'restaurant.payment_modes' => [
                'especes' => 'Espèces',
                'mobile_money' => 'Mobile money',
            ],
        ]);
        $user = User::factory()->create(['role' => $role]);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/v1/restaurant');

        $response->assertOk()->assertExactJson([
            'data' => [
                'nom' => 'Furaha Restaurant',
                'adresse' => '12 avenue du Lac, Goma',
                'telephone' => '+243 000 000 000',
                'devise' => 'USD',
                'fuseau_horaire' => 'Africa/Lubumbashi',
                'modes_paiement' => [
                    ['code' => 'especes', 'libelle' => 'Espèces'],
                    ['code' => 'mobile_money', 'libelle' => 'Mobile money'],
                ],
            ],
        ]);
    }
}
