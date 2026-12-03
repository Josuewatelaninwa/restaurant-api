<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CategoryControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Retourne les rôles qui peuvent lire les catégories.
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
     * Retourne 401 lorsque la liste des catégories est appelée sans token.
     */
    public function test_category_index_returns_401_without_a_token(): void
    {
        $this->get('/api/v1/categories')->assertUnauthorized();
    }

    /**
     * Autorise la lecture des catégories à chaque rôle authentifié.
     */
    #[DataProvider('authenticatedRoles')]
    public function test_category_index_returns_200_for_each_authenticated_role(string $role): void
    {
        Category::factory()->create();
        $user = User::factory()->create(['role' => $role]);

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/v1/categories')
            ->assertOk();
    }

    /**
     * Filtre les catégories par nom et inclut leur nombre de plats dans l'ordre alphabétique.
     */
    public function test_category_index_searches_by_name_and_returns_item_counts(): void
    {
        $desserts = Category::factory()->create(['nom' => 'Desserts']);
        $otherDesserts = Category::factory()->create(['nom' => 'Desserts chauds']);
        Category::factory()->create(['nom' => 'Boissons']);
        MenuItem::factory()->count(2)->for($desserts)->create();
        MenuItem::factory()->for($otherDesserts)->create();
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/categories?search=Desserts');
        $showResponse = $this->withToken($token)->getJson('/api/v1/categories/'.$desserts->id);

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nom', 'Desserts')
            ->assertJsonPath('data.0.menu_items_count', 2)
            ->assertJsonPath('data.1.nom', 'Desserts chauds')
            ->assertJsonPath('data.1.menu_items_count', 1);
        $showResponse->assertOk()->assertJsonPath('data.menu_items_count', 2);
    }

    /**
     * Crée une catégorie avec un token administrateur et répond 201.
     */
    public function test_admin_can_create_a_category(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/v1/categories', ['nom' => 'Desserts']);

        $response->assertCreated()->assertJsonPath('data.nom', 'Desserts');
        $this->assertDatabaseHas('categories', ['nom' => 'Desserts']);
    }

    /**
     * Refuse la création d'une catégorie par un utilisateur non administrateur.
     */
    public function test_non_admin_cannot_create_a_category(): void
    {
        $user = User::factory()->create(['role' => 'serveur']);

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/v1/categories', ['nom' => 'Desserts'])
            ->assertForbidden();
    }

    /**
     * Retourne 422 et un message français quand le nom de catégorie est déjà utilisé.
     */
    public function test_category_creation_returns_422_for_a_duplicate_name(): void
    {
        Category::factory()->create(['nom' => 'Desserts']);
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/v1/categories', ['nom' => 'Desserts']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['nom'])
            ->assertJsonPath('errors.nom.0', 'Ce nom de catégorie est déjà utilisé.');
    }

    /**
     * Permet de conserver le nom actuel et de modifier une catégorie existante.
     */
    public function test_admin_can_update_a_category_without_failing_its_own_unique_rule(): void
    {
        $category = Category::factory()->create(['nom' => 'Desserts']);
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->patchJson('/api/v1/categories/'.$category->id, ['nom' => 'Desserts']);

        $response->assertOk()->assertJsonPath('data.nom', 'Desserts');
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'nom' => 'Desserts']);
    }

    /**
     * Refuse la suppression d'une catégorie tant qu'elle contient des plats.
     */
    public function test_category_deletion_returns_409_when_it_contains_menu_items(): void
    {
        $category = Category::factory()->create();
        MenuItem::factory()->for($category)->create();
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/categories/'.$category->id);

        $response->assertConflict()
            ->assertJsonPath('message', 'Impossible de supprimer une catégorie qui contient des plats.');
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    /**
     * Supprime une catégorie vide et retourne un message de succès.
     */
    public function test_admin_can_delete_an_empty_category(): void
    {
        $category = Category::factory()->create();
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/categories/'.$category->id);

        $response->assertOk()->assertJsonPath('message', 'Catégorie supprimée.');
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }
}
