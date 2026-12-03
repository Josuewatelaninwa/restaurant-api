<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ServiceCallsChannelTest extends TestCase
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
     * Fournit les rôles qui reçoivent les appels des clients.
     *
     * @return array<string, array{string}>
     */
    public static function rolesReceivingCalls(): array
    {
        return [
            'administrateur' => ['admin'],
            'serveur' => ['serveur'],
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
     * Signe l'abonnement au canal des appels pour les serveurs, caissiers et administrateurs.
     */
    #[DataProvider('rolesReceivingCalls')]
    public function test_staff_member_receiving_calls_gets_a_signature_for_the_calls_channel(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => self::SOCKET_ID,
            'channel_name' => 'private-appels',
        ]);

        $response->assertOk()->assertJsonPath(
            'auth',
            'cle-test:'.hash_hmac('sha256', self::SOCKET_ID.':private-appels', 'secret-test'),
        );
    }

    /**
     * Refuse avec 403 l'abonnement du cuisinier au canal des appels.
     */
    public function test_cook_cannot_subscribe_to_the_calls_channel_and_receives_403(): void
    {
        $cook = User::factory()->create(['role' => 'cuisinier']);

        $response = $this->withToken($this->tokenFor($cook))->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => self::SOCKET_ID,
            'channel_name' => 'private-appels',
        ]);

        $response->assertForbidden();
    }
}
