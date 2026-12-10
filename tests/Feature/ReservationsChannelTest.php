<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReservationsChannelTest extends TestCase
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
     * Fournit les rôles qui reçoivent les réservations.
     *
     * @return array<string, array{string}>
     */
    public static function rolesReceivingReservations(): array
    {
        return [
            'administrateur' => ['admin'],
            'serveur' => ['serveur'],
        ];
    }

    /**
     * Fournit les rôles exclus du canal des réservations.
     *
     * @return array<string, array{string}>
     */
    public static function rolesWithoutReservations(): array
    {
        return [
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
     * Signe l'abonnement au canal des réservations pour les serveurs et administrateurs.
     */
    #[DataProvider('rolesReceivingReservations')]
    public function test_waiters_and_admins_get_a_signature_for_the_reservations_channel(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => self::SOCKET_ID,
            'channel_name' => 'private-reservations',
        ]);

        $response->assertOk()->assertJsonPath(
            'auth',
            'cle-test:'.hash_hmac('sha256', self::SOCKET_ID.':private-reservations', 'secret-test'),
        );
    }

    /**
     * Refuse avec 403 l'abonnement des cuisiniers et caissiers, qui ne gèrent pas les réservations.
     */
    #[DataProvider('rolesWithoutReservations')]
    public function test_cooks_and_cashiers_cannot_subscribe_to_the_reservations_channel(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => self::SOCKET_ID,
            'channel_name' => 'private-reservations',
        ]);

        $response->assertForbidden();
    }
}
