<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fournit les rôles non administrateurs.
     *
     * @return array<string, array{string}>
     */
    public static function nonAdministratorRoles(): array
    {
        return [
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
     * Fournit des mots de passe trop faibles et le message attendu.
     *
     * @return array<string, array{string, string}>
     */
    public static function weakPasswords(): array
    {
        return [
            'sans chiffre' => ['motdepasse', 'Le mot de passe doit contenir au moins un chiffre.'],
            'sans lettre' => ['12345678', 'Le mot de passe doit contenir au moins une lettre.'],
        ];
    }

    /**
     * Crée un administrateur actif.
     */
    private function createAdministrator(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /**
     * Retourne 401 sans token pour la liste des utilisateurs.
     */
    public function test_user_index_returns_json_401_without_a_token(): void
    {
        $this->get('/api/v1/users')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    /**
     * Réserve toute la gestion des utilisateurs aux administrateurs.
     */
    #[DataProvider('nonAdministratorRoles')]
    public function test_non_administrators_cannot_manage_users(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $token = $this->tokenFor($user);

        $this->withToken($token)->getJson('/api/v1/users')->assertForbidden();
        $this->withToken($token)->getJson("/api/v1/users/{$user->id}")->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/users', [])->assertForbidden();
        $this->withToken($token)->patchJson("/api/v1/users/{$user->id}", ['role' => 'admin'])->assertForbidden();
        $this->withToken($token)->deleteJson("/api/v1/users/{$user->id}")->assertForbidden();

        $this->assertSame($role, $user->refresh()->role);
    }

    /**
     * Pagine la liste et filtre par recherche, rôle et état sans exposer le mot de passe.
     */
    public function test_admin_can_search_and_filter_users(): void
    {
        $administrator = $this->createAdministrator();
        $activeCook = User::factory()->create(['name' => 'Awa Cuisine', 'role' => 'cuisinier']);
        User::factory()->create(['name' => 'Bruno Cuisine', 'role' => 'cuisinier', 'actif' => false]);
        User::factory()->create(['name' => 'Chloé Salle', 'role' => 'serveur']);
        $token = $this->tokenFor($administrator);

        $this->withToken($token)->getJson('/api/v1/users?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 4)
            ->assertJsonMissingPath('data.0.password');

        $this->withToken($token)->getJson('/api/v1/users?search=cuisine&role=cuisinier&actif=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeCook->id);
    }

    /**
     * Crée un compte avec un mot de passe haché et une réponse 201.
     */
    public function test_admin_can_create_a_user(): void
    {
        $administrator = $this->createAdministrator();

        $response = $this->withToken($this->tokenFor($administrator))->postJson('/api/v1/users', [
            'name' => 'Nouveau Caissier',
            'email' => 'caisse2@resto.test',
            'password' => 'motdepasse123',
            'password_confirmation' => 'motdepasse123',
            'role' => 'caissier',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'caisse2@resto.test')
            ->assertJsonPath('data.role', 'caissier')
            ->assertJsonPath('data.actif', true)
            ->assertJsonMissingPath('data.password');

        $createdUser = User::query()->where('email', 'caisse2@resto.test')->firstOrFail();
        $this->assertTrue(Hash::check('motdepasse123', $createdUser->password));
    }

    /**
     * Refuse un e-mail déjà utilisé, un rôle inconnu et un mot de passe non confirmé.
     */
    public function test_user_creation_is_validated_with_french_messages(): void
    {
        $administrator = $this->createAdministrator();

        $response = $this->withToken($this->tokenFor($administrator))->postJson('/api/v1/users', [
            'name' => 'Doublon',
            'email' => $administrator->email,
            'password' => 'court',
            'password_confirmation' => 'autre',
            'role' => 'patron',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password', 'role'])
            ->assertJsonPath('errors.email.0', 'Cette adresse e-mail est déjà utilisée.')
            ->assertJsonPath('errors.role.0', 'Le rôle doit être admin, serveur, cuisinier ou caissier.');
    }

    /**
     * Retourne un compte précis.
     */
    public function test_admin_can_show_a_user(): void
    {
        $administrator = $this->createAdministrator();
        $server = User::factory()->create();

        $this->withToken($this->tokenFor($administrator))->getJson("/api/v1/users/{$server->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $server->id)
            ->assertJsonPath('data.role', 'serveur');
    }

    /**
     * Modifie le nom et l'e-mail sans révoquer les tokens du compte.
     */
    public function test_admin_can_update_profile_fields_without_revoking_tokens(): void
    {
        $administrator = $this->createAdministrator();
        $server = User::factory()->create();
        $server->createToken('mobile');

        $this->withToken($this->tokenFor($administrator))->patchJson("/api/v1/users/{$server->id}", [
            'name' => 'Nom Corrigé',
            'email' => $server->email,
        ])->assertOk()->assertJsonPath('data.name', 'Nom Corrigé');

        $this->assertSame(1, $server->tokens()->count());
    }

    /**
     * Désactive un compte et révoque immédiatement tous ses tokens.
     */
    public function test_deactivating_a_user_revokes_all_of_their_tokens(): void
    {
        $administrator = $this->createAdministrator();
        $server = User::factory()->create();
        $serverToken = $this->tokenFor($server);

        $this->withToken($this->tokenFor($administrator))->patchJson("/api/v1/users/{$server->id}", [
            'actif' => false,
        ])->assertOk()->assertJsonPath('data.actif', false);

        $this->assertSame(0, $server->tokens()->count());

        Auth::forgetGuards();

        $this->withToken($serverToken)->getJson('/api/v1/me')->assertUnauthorized();
    }

    /**
     * Change le rôle d'un compte et révoque ses tokens.
     */
    public function test_changing_a_user_role_revokes_their_tokens(): void
    {
        $administrator = $this->createAdministrator();
        $server = User::factory()->create();
        $server->createToken('mobile');

        $this->withToken($this->tokenFor($administrator))->patchJson("/api/v1/users/{$server->id}", [
            'role' => 'caissier',
        ])->assertOk()->assertJsonPath('data.role', 'caissier');

        $this->assertSame(0, $server->tokens()->count());
    }

    /**
     * Réinitialise le mot de passe d'un compte et révoque ses tokens.
     */
    public function test_admin_can_reset_a_user_password_and_revoke_their_tokens(): void
    {
        $administrator = $this->createAdministrator();
        $server = User::factory()->create();
        $server->createToken('mobile');

        $this->withToken($this->tokenFor($administrator))->patchJson("/api/v1/users/{$server->id}", [
            'password' => 'nouveau-secret-2026',
            'password_confirmation' => 'nouveau-secret-2026',
        ])->assertOk();

        $this->assertTrue(Hash::check('nouveau-secret-2026', $server->refresh()->password));
        $this->assertSame(0, $server->tokens()->count());
    }

    /**
     * Interdit à l'administrateur de modifier son propre rôle ou de se désactiver.
     */
    public function test_admin_cannot_change_own_role_or_deactivate_themselves(): void
    {
        $administrator = $this->createAdministrator();
        User::factory()->create(['role' => 'admin']);
        $token = $this->tokenFor($administrator);

        $this->withToken($token)->patchJson("/api/v1/users/{$administrator->id}", ['role' => 'serveur'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Vous ne pouvez pas modifier votre propre rôle.');
        $this->withToken($token)->patchJson("/api/v1/users/{$administrator->id}", ['actif' => false])
            ->assertForbidden()
            ->assertJsonPath('message', 'Vous ne pouvez pas désactiver votre propre compte.');

        $administrator->refresh();
        $this->assertSame('admin', $administrator->role);
        $this->assertTrue($administrator->actif);
    }

    /**
     * Conserve le token courant quand l'administrateur change son propre mot de passe via la gestion des comptes.
     */
    public function test_admin_resetting_own_password_keeps_the_current_token(): void
    {
        $administrator = $this->createAdministrator();
        $administrator->createToken('autre-appareil');
        $token = $this->tokenFor($administrator);

        $this->withToken($token)->patchJson("/api/v1/users/{$administrator->id}", [
            'password' => 'nouveau-secret-2026',
            'password_confirmation' => 'nouveau-secret-2026',
        ])->assertOk();

        $this->assertSame(['test'], $administrator->tokens()->pluck('name')->all());
    }

    /**
     * Refuse de rétrograder, désactiver ou supprimer le dernier administrateur actif, même en cas d'accès concurrent.
     */
    public function test_the_service_protects_the_last_active_administrator(): void
    {
        $lastAdministrator = $this->createAdministrator();
        $formerAdministrator = User::factory()->create(['role' => 'admin', 'actif' => false]);
        $userService = app(UserService::class);

        foreach ([['role' => 'serveur'], ['actif' => false]] as $attributes) {
            try {
                $userService->updateUser($lastAdministrator, $attributes, $formerAdministrator, null);
                $this->fail('Le dernier administrateur actif ne doit pas pouvoir être retiré.');
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
            }
        }

        try {
            $userService->deleteUser($lastAdministrator, $formerAdministrator);
            $this->fail('Le dernier administrateur actif ne doit pas pouvoir être supprimé.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $lastAdministrator->refresh();
        $this->assertSame('admin', $lastAdministrator->role);
        $this->assertTrue($lastAdministrator->actif);
    }

    /**
     * Permet de rétrograder un administrateur lorsqu'un autre administrateur actif reste en place.
     */
    public function test_admin_can_demote_another_administrator(): void
    {
        $administrator = $this->createAdministrator();
        $otherAdministrator = User::factory()->create(['role' => 'admin']);

        $this->withToken($this->tokenFor($administrator))
            ->patchJson("/api/v1/users/{$otherAdministrator->id}", ['role' => 'serveur'])
            ->assertOk()
            ->assertJsonPath('data.role', 'serveur');
    }

    /**
     * Supprime un compte jamais utilisé ainsi que ses tokens.
     */
    public function test_admin_can_delete_an_unused_user(): void
    {
        $administrator = $this->createAdministrator();
        $cook = User::factory()->create(['role' => 'cuisinier']);
        $cook->createToken('mobile');

        $this->withToken($this->tokenFor($administrator))->deleteJson("/api/v1/users/{$cook->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Utilisateur supprimé.');

        $this->assertModelMissing($cook);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $cook->id]);
    }

    /**
     * Refuse avec 409 la suppression d'un serveur ayant pris une commande ou d'un caissier ayant encaissé.
     */
    public function test_admin_cannot_delete_a_user_linked_to_orders_or_payments(): void
    {
        $administrator = $this->createAdministrator();
        $order = Order::factory()->create();
        $payment = Payment::factory()->create();
        $token = $this->tokenFor($administrator);

        foreach ([$order->user_id, $payment->caissier_id] as $linkedUserId) {
            $this->withToken($token)->deleteJson("/api/v1/users/{$linkedUserId}")
                ->assertConflict()
                ->assertJsonPath(
                    'message',
                    'Ce compte est lié à des commandes ou des paiements. Désactivez-le plutôt que de le supprimer.',
                );

            $this->assertDatabaseHas('users', ['id' => $linkedUserId]);
        }
    }

    /**
     * Interdit à l'administrateur de supprimer son propre compte.
     */
    public function test_admin_cannot_delete_themselves(): void
    {
        $administrator = $this->createAdministrator();

        $this->withToken($this->tokenFor($administrator))->deleteJson("/api/v1/users/{$administrator->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'Vous ne pouvez pas supprimer votre propre compte.');

        $this->assertModelExists($administrator);
    }

    /**
     * Refuse un mot de passe sans lettre ou sans chiffre, à la création comme à la modification d'un compte.
     */
    #[DataProvider('weakPasswords')]
    public function test_admin_cannot_create_or_reset_an_account_with_a_weak_password(string $password, string $message): void
    {
        $administrator = $this->createAdministrator();
        $user = User::factory()->create(['role' => 'serveur']);
        $token = $this->tokenFor($administrator);

        $this->withToken($token)->postJson('/api/v1/users', [
            'name' => 'Nouveau Serveur',
            'email' => 'nouveau@resto.test',
            'password' => $password,
            'password_confirmation' => $password,
            'role' => 'serveur',
        ])->assertUnprocessable()->assertJsonPath('errors.password', [$message]);

        $this->withToken($token)->patchJson('/api/v1/users/'.$user->id, [
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertUnprocessable()->assertJsonPath('errors.password', [$message]);

        $this->assertDatabaseMissing('users', ['email' => 'nouveau@resto.test']);
        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }
}
