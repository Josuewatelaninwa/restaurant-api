<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Retourne un token mobile et les seules données publiques après connexion.
     */
    public function test_login_returns_a_token_and_safe_user_data_for_active_credentials(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'name', 'email', 'role', 'actif'],
            ])
            ->assertJsonMissingPath('user.password')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.actif', true);

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    /**
     * Refuse les identifiants incorrects avec le même message sans créer de token.
     */
    public function test_login_returns_the_same_401_message_for_unknown_email_and_wrong_password(): void
    {
        $user = User::factory()->create();

        $wrongPasswordResponse = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'incorrect',
        ]);
        $unknownEmailResponse = $this->postJson('/api/v1/login', [
            'email' => 'absent@example.test',
            'password' => 'incorrect',
        ]);

        $wrongPasswordResponse->assertUnauthorized()
            ->assertJsonPath('message', 'Identifiants invalides.');
        $unknownEmailResponse->assertUnauthorized()
            ->assertJsonPath('message', $wrongPasswordResponse->json('message'));

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * Refuse la connexion d'un compte désactivé sans émettre de token.
     */
    public function test_login_returns_403_for_an_inactive_account(): void
    {
        $user = User::factory()->create(['actif' => false]);

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('message', 'Compte désactivé.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * Retourne des erreurs de validation en français au format JSON sans en-tête Accept.
     */
    public function test_login_returns_french_json_validation_errors(): void
    {
        $response = $this->post('/api/v1/login', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password'])
            ->assertJsonPath('errors.email.0', 'L’adresse e-mail est obligatoire.')
            ->assertJsonPath('errors.password.0', 'Le mot de passe est obligatoire.');
    }

    /**
     * Retourne une réponse JSON 401 pour un utilisateur sans token.
     */
    public function test_me_returns_json_401_without_a_token(): void
    {
        $response = $this->get('/api/v1/me');

        $response->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    /**
     * Retourne l'utilisateur authentifié sans exposer son mot de passe.
     */
    public function test_me_returns_the_authenticated_user_with_safe_fields(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $response = $this->withToken($token)->get('/api/v1/me');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => ['id', 'name', 'email', 'role', 'actif'],
            ])
            ->assertJsonMissingPath('data.password')
            ->assertJsonPath('data.id', $user->id);
    }

    /**
     * Révoque seulement le token courant et refuse ensuite son utilisation.
     */
    public function test_logout_invalidates_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $currentToken = $user->createToken('mobile')->plainTextToken;
        $otherToken = $user->createToken('other-device')->plainTextToken;

        $logoutResponse = $this->withToken($currentToken)->post('/api/v1/logout');

        $logoutResponse->assertOk()->assertJsonPath('message', 'Déconnexion réussie.');
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'mobile']);
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'other-device']);

        Auth::forgetGuards();

        $this->withToken($currentToken)->get('/api/v1/me')->assertUnauthorized();
        $this->withToken($otherToken)->get('/api/v1/me')->assertOk();
    }

    /**
     * Rend les erreurs 404 des routes API au format JSON sans en-tête Accept.
     */
    public function test_unknown_api_route_returns_json_404(): void
    {
        $response = $this->get('/api/v1/route-inconnue');

        $response->assertNotFound()->assertJsonStructure(['message']);
    }

    /**
     * N'expose les routes de l'API que sous le préfixe versionné /api/v1.
     */
    public function test_api_routes_are_only_available_under_the_v1_prefix(): void
    {
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'password'];

        $this->postJson('/api/login', $credentials)->assertNotFound();
        $this->postJson('/api/v1/login', $credentials)->assertOk();
    }

    /**
     * Limite la connexion par e-mail et par adresse IP : un collègue sur le même Wi-Fi peut encore se connecter.
     */
    public function test_login_is_limited_per_email_and_ip_without_blocking_colleagues(): void
    {
        $blockedUser = User::factory()->create();
        $colleague = User::factory()->create();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/login', ['email' => $blockedUser->email, 'password' => 'incorrect'])
                ->assertUnauthorized();
        }

        $this->postJson('/api/v1/login', ['email' => strtoupper($blockedUser->email), 'password' => 'password'])
            ->assertTooManyRequests();
        $this->postJson('/api/v1/login', ['email' => $colleague->email, 'password' => 'password'])
            ->assertOk();
    }

    /**
     * Derrière un proxy de confiance, lit la vraie adresse du client : chaque client a sa propre limite.
     */
    public function test_trusted_proxy_gives_each_client_its_own_login_limit(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.1']);
        $user = User::factory()->create();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withHeader('X-Forwarded-For', '203.0.113.10')
                ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'incorrect'])
                ->assertUnauthorized();
        }

        $this->withHeader('X-Forwarded-For', '203.0.113.10')
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests();
        $this->withHeader('X-Forwarded-For', '203.0.113.20')
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk();
    }

    /**
     * Sans proxy de confiance, ignore l'en-tête X-Forwarded-For : il ne permet pas de contourner la limite.
     */
    public function test_forwarded_for_header_is_ignored_without_a_trusted_proxy(): void
    {
        config(['trustedproxy.proxies' => null]);
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withHeader('X-Forwarded-For', '203.0.113.10')
                ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'incorrect'])
                ->assertUnauthorized();
        }

        $this->withHeader('X-Forwarded-For', '203.0.113.20')
            ->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests();
    }
}
