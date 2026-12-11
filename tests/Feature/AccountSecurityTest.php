<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Renvoie la date d'expiration du token et l'enregistre en base selon la configuration.
     */
    public function test_login_returns_the_token_expiration_date(): void
    {
        config(['sanctum.expiration' => 720]);
        $this->freezeSecond();
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertOk()->assertJsonPath('expires_at', now()->addMinutes(720)->toIso8601String());
        $this->assertTrue($user->tokens()->firstOrFail()->expires_at->equalTo(now()->addMinutes(720)));
    }

    /**
     * Ne renvoie aucune date d'expiration lorsque l'expiration est désactivée.
     */
    public function test_login_returns_null_expiration_when_tokens_never_expire(): void
    {
        config(['sanctum.expiration' => null]);
        $user = User::factory()->create();

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('expires_at', null);
    }

    /**
     * Refuse un token mobile une fois sa durée de validité dépassée.
     */
    public function test_an_expired_token_is_rejected(): void
    {
        config(['sanctum.expiration' => 720]);
        $user = User::factory()->create();
        $token = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->json('token');

        $this->travel(719)->minutes();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        Auth::forgetGuards();
        $this->travel(2)->minutes();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    /**
     * Révoque les tokens de tous les appareils de l'utilisateur, et seulement les siens.
     */
    public function test_logout_all_revokes_every_token_of_the_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $currentToken = $user->createToken('mobile')->plainTextToken;
        $user->createToken('tablette');
        $otherUser->createToken('mobile');

        $this->withToken($currentToken)->postJson('/api/v1/logout-all')
            ->assertOk()
            ->assertJsonPath('message', 'Déconnexion de tous les appareils réussie.');

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, $otherUser->tokens()->count());

        Auth::forgetGuards();
        $this->withToken($currentToken)->getJson('/api/v1/me')->assertUnauthorized();
    }

    /**
     * Change le mot de passe, conserve le token courant et déconnecte les autres appareils.
     */
    public function test_user_can_change_own_password(): void
    {
        $user = User::factory()->create(['role' => 'cuisinier']);
        $currentToken = $user->createToken('mobile')->plainTextToken;
        $user->createToken('autre-appareil');

        $this->withToken($currentToken)->putJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'nouveau-secret-2026',
            'password_confirmation' => 'nouveau-secret-2026',
        ])->assertOk()->assertJsonPath('message', 'Mot de passe modifié. Vos autres appareils ont été déconnectés.');

        $this->assertTrue(Hash::check('nouveau-secret-2026', $user->refresh()->password));
        $this->assertSame(['mobile'], $user->tokens()->pluck('name')->all());

        Auth::forgetGuards();
        $this->withToken($currentToken)->getJson('/api/v1/me')->assertOk();
    }

    /**
     * Refuse un mot de passe actuel incorrect ou un nouveau mot de passe identique.
     */
    public function test_password_change_requires_the_correct_current_password_and_a_new_value(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'incorrect',
            'password' => 'nouveau-secret-2026',
            'password_confirmation' => 'nouveau-secret-2026',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.current_password.0', 'Le mot de passe actuel est incorrect.');

        $this->withToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Le nouveau mot de passe doit être différent de l’actuel.');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    /**
     * Retourne 401 sans token pour les routes de sécurité du compte.
     */
    public function test_account_security_routes_require_authentication(): void
    {
        $this->postJson('/api/v1/logout-all')->assertUnauthorized();
        $this->putJson('/api/v1/me/password', [])->assertUnauthorized();
    }

    /**
     * Refuse un nouveau mot de passe sans chiffre et garde l'ancien.
     */
    public function test_user_cannot_choose_a_weak_new_password(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'motdepasse',
            'password_confirmation' => 'motdepasse',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password', ['Le nouveau mot de passe doit contenir au moins un chiffre.']);

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }
}
