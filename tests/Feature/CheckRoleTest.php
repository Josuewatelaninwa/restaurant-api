<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckRoleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Refuse l'accès à la route admin avec un rôle serveur.
     */
    public function test_admin_ping_returns_403_for_a_non_admin_role(): void
    {
        $user = User::factory()->create(['role' => 'serveur']);
        $token = $user->createToken('mobile')->plainTextToken;

        $response = $this->withToken($token)->get('/api/v1/admin/ping');

        $response->assertForbidden()->assertJsonPath('message', 'Accès interdit.');
    }

    /**
     * Autorise l'accès à la route admin avec le rôle administrateur.
     */
    public function test_admin_ping_returns_200_for_an_admin_role(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mobile')->plainTextToken;

        $response = $this->withToken($token)->get('/api/v1/admin/ping');

        $response->assertOk()->assertJsonPath('message', 'pong');
    }

    /**
     * Refuse l'accès si le compte est désactivé après la création du token.
     */
    public function test_admin_ping_returns_403_for_an_inactive_admin(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mobile')->plainTextToken;
        $user->update(['actif' => false]);

        $response = $this->withToken($token)->get('/api/v1/admin/ping');

        $response->assertForbidden()->assertJsonPath('message', 'Accès interdit.');
    }
}
