<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrdersChannelTest extends TestCase
{
    use RefreshDatabase;

    private const SOCKET_ID = '1234.5678';

    /**
     * Configure Reverb avec des clés de test et enregistre les canaux sur ce diffuseur.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'cle-test',
            'broadcasting.connections.reverb.secret' => 'secret-test',
            'broadcasting.connections.reverb.app_id' => 'app-test',
        ]);

        require base_path('routes/channels.php');
    }

    /**
     * Fournit tous les rôles du personnel.
     *
     * @return array<string, array{string}>
     */
    public static function staffRoles(): array
    {
        return [
            'administrateur' => ['admin'],
            'serveur' => ['serveur'],
            'cuisinier' => ['cuisinier'],
            'caissier' => ['caissier'],
        ];
    }

    /**
     * Retourne un token Sanctum utilisable par les requêtes de test.
     */
    private function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /**
     * Signe l'abonnement au canal des commandes pour chaque rôle actif du personnel, selon le protocole Pusher.
     */
    #[DataProvider('staffRoles')]
    public function test_active_staff_member_receives_a_signature_for_the_orders_channel(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => self::SOCKET_ID,
            'channel_name' => 'private-commandes',
        ]);

        $response->assertOk()->assertJsonPath(
            'auth',
            'cle-test:'.hash_hmac('sha256', self::SOCKET_ID.':private-commandes', 'secret-test'),
        );
    }

    /**
     * Refuse avec 401 un abonnement envoyé sans token.
     */
    public function test_subscription_without_a_token_returns_401(): void
    {
        $response = $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => self::SOCKET_ID,
            'channel_name' => 'private-commandes',
        ]);

        $response->assertUnauthorized();
    }

    /**
     * Refuse avec 403 un compte désactivé dont le token existe encore.
     */
    public function test_inactive_account_cannot_subscribe_and_receives_403(): void
    {
        $user = User::factory()->create(['actif' => false]);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => self::SOCKET_ID,
            'channel_name' => 'private-commandes',
        ]);

        $response->assertForbidden();
    }
}
