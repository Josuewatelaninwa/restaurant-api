<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MenuItemControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Retourne tous les rôles autorisés à consulter le menu.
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
     * Retourne les rôles autorisés à modifier la disponibilité.
     *
     * @return array<string, array{string}>
     */
    public static function availabilityRoles(): array
    {
        return [
            'administrateur' => ['admin'],
            'cuisinier' => ['cuisinier'],
        ];
    }

    /**
     * Retourne 401 lorsque la liste des plats est appelée sans token.
     */
    public function test_menu_item_index_returns_401_without_a_token(): void
    {
        $this->get('/api/v1/menu-items')->assertUnauthorized();
    }

    /**
     * Autorise la lecture des plats à chaque rôle authentifié.
     */
    #[DataProvider('authenticatedRoles')]
    public function test_menu_item_index_returns_200_for_each_authenticated_role(string $role): void
    {
        MenuItem::factory()->create();
        $user = User::factory()->create(['role' => $role]);

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/v1/menu-items')
            ->assertOk();
    }

    /**
     * Retourne un plat et sa catégorie dans la ressource détaillée.
     */
    public function test_menu_item_show_returns_the_loaded_category(): void
    {
        $menuItem = MenuItem::factory()->create(['prix' => 12.50]);
        $user = User::factory()->create();

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->getJson('/api/v1/menu-items/'.$menuItem->id);

        $response->assertOk()
            ->assertJsonPath('data.id', $menuItem->id)
            ->assertJsonPath('data.category.id', $menuItem->category_id)
            ->assertJsonPath('data.prix', 12.5)
            ->assertJsonPath('data.image_url', null);
    }

    /**
     * Crée un plat et son image pour un administrateur avec une réponse 201.
     */
    public function test_admin_can_create_a_menu_item_with_an_image(): void
    {
        Storage::fake('public');
        $category = Category::factory()->create();
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/menu-items', [
                'category_id' => $category->id,
                'nom' => 'Pizza du jour',
                'description' => 'Pizza aux légumes frais.',
                'prix' => '12.50',
                'disponible' => true,
                'image' => $this->validPngUpload('pizza.png'),
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.nom', 'Pizza du jour')
            ->assertJsonPath('data.prix', 12.5)
            ->assertJsonPath('data.category.id', $category->id);

        $menuItem = MenuItem::query()->findOrFail($response->json('data.id'));
        Storage::disk('public')->assertExists($menuItem->image);
        $response->assertJsonPath('data.image_url', asset('storage/'.$menuItem->image));
        $this->assertDatabaseHas('menu_items', [
            'id' => $menuItem->id,
            'category_id' => $category->id,
            'nom' => 'Pizza du jour',
            'prix' => '12.50',
        ]);
    }

    /**
     * Refuse la création d'un plat par un utilisateur non administrateur.
     */
    public function test_non_admin_cannot_create_a_menu_item(): void
    {
        $category = Category::factory()->create();
        $user = User::factory()->create(['role' => 'serveur']);

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/v1/menu-items', [
                'category_id' => $category->id,
                'nom' => 'Pizza du jour',
                'prix' => 12.50,
            ])
            ->assertForbidden();
    }

    /**
     * Retourne 422 lorsqu'un plat a un prix négatif.
     */
    public function test_menu_item_creation_returns_422_for_a_negative_price(): void
    {
        $category = Category::factory()->create();
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/v1/menu-items', [
                'category_id' => $category->id,
                'nom' => 'Pizza du jour',
                'prix' => -1,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['prix'])
            ->assertJsonPath('errors.prix.0', 'Le prix ne peut pas être négatif.');
    }

    /**
     * Retourne 422 et un message français pour un fichier qui n'est pas une image.
     */
    public function test_menu_item_creation_returns_422_for_an_invalid_image_format(): void
    {
        Storage::fake('public');
        $category = Category::factory()->create();
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/menu-items', [
                'category_id' => $category->id,
                'nom' => 'Pizza du jour',
                'prix' => 12.50,
                'image' => UploadedFile::fake()->create('document.txt', 10, 'text/plain'),
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['image'])
            ->assertJsonPath('errors.image.0', 'Le fichier doit être une image.');
    }

    /**
     * Modifie les champs du plat, remplace son image et supprime l'ancienne.
     */
    public function test_admin_can_update_a_menu_item_and_replace_its_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('menu/ancienne.jpg', 'ancienne image');
        $menuItem = MenuItem::factory()->create(['image' => 'menu/ancienne.jpg']);
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->patch('/api/v1/menu-items/'.$menuItem->id, [
                'nom' => 'Nom mis à jour',
                'image' => $this->validPngUpload('nouvelle.png'),
            ]);

        $response->assertOk()->assertJsonPath('data.nom', 'Nom mis à jour');

        $updatedMenuItem = MenuItem::query()->findOrFail($menuItem->id);
        $this->assertDatabaseHas('menu_items', [
            'id' => $menuItem->id,
            'nom' => 'Nom mis à jour',
        ]);
        Storage::disk('public')->assertMissing('menu/ancienne.jpg');
        Storage::disk('public')->assertExists($updatedMenuItem->image);
        $this->assertSame(
            asset('storage/'.$updatedMenuItem->image),
            $response->json('data.image_url'),
        );
    }

    /**
     * Applique la recherche, la catégorie, la disponibilité et les bornes de prix sans fuite OR.
     */
    public function test_menu_item_index_applies_all_filters_and_groups_search_conditions(): void
    {
        $selectedCategory = Category::factory()->create();
        $otherCategory = Category::factory()->create();
        $matchingName = MenuItem::factory()->for($selectedCategory)->create([
            'nom' => 'Pizza margherita',
            'description' => 'Tomates fraîches',
            'prix' => 12,
            'disponible' => true,
        ]);
        MenuItem::factory()->for($selectedCategory)->create([
            'nom' => 'Ravioli',
            'description' => 'Pizza farcie',
            'prix' => 18,
            'disponible' => false,
        ]);
        MenuItem::factory()->for($selectedCategory)->create([
            'nom' => 'Lasagne',
            'description' => 'Sauce bolognaise',
            'prix' => 25,
            'disponible' => true,
        ]);
        MenuItem::factory()->for($otherCategory)->create([
            'nom' => 'Risotto',
            'description' => 'Pizza blanche',
            'prix' => 14,
            'disponible' => true,
        ]);
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $searchResponse = $this->withToken($token)->getJson('/api/v1/menu-items?search=pizza');
        $categoryResponse = $this->withToken($token)
            ->getJson('/api/v1/menu-items?category_id='.$selectedCategory->id);
        $availabilityResponse = $this->withToken($token)->getJson('/api/v1/menu-items?disponible=false');
        $priceResponse = $this->withToken($token)->getJson('/api/v1/menu-items?min_prix=14&max_prix=18');
        $combinedResponse = $this->withToken($token)->getJson(
            '/api/v1/menu-items?search=pizza&category_id='.$selectedCategory->id.'&disponible=true&min_prix=10&max_prix=15',
        );

        $searchResponse->assertOk()->assertJsonCount(3, 'data');
        $categoryResponse->assertOk()->assertJsonCount(3, 'data');
        $availabilityResponse->assertOk()->assertJsonCount(1, 'data');
        $priceResponse->assertOk()->assertJsonCount(2, 'data');
        $combinedResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingName->id)
            ->assertJsonPath('data.0.category.id', $selectedCategory->id);
    }

    /**
     * Trie les plats sur les colonnes autorisées et ignore une colonne non autorisée.
     */
    public function test_menu_item_index_sorts_by_allowed_columns_and_ignores_invalid_sort(): void
    {
        $category = Category::factory()->create();
        $bravo = MenuItem::factory()->for($category)->create([
            'nom' => 'Bravo',
            'prix' => 10,
            'created_at' => '2025-01-02 00:00:00',
        ]);
        $alpha = MenuItem::factory()->for($category)->create([
            'nom' => 'Alpha',
            'prix' => 20,
            'created_at' => '2025-01-03 00:00:00',
        ]);
        $charlie = MenuItem::factory()->for($category)->create([
            'nom' => 'Charlie',
            'prix' => 15,
            'created_at' => '2025-01-01 00:00:00',
        ]);
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $defaultSort = $this->withToken($token)->getJson('/api/v1/menu-items');
        $priceSort = $this->withToken($token)->getJson('/api/v1/menu-items?sort=prix&direction=desc');
        $createdAtSort = $this->withToken($token)->getJson('/api/v1/menu-items?sort=created_at&direction=asc');
        $invalidSort = $this->withToken($token)->getJson('/api/v1/menu-items?sort=password');

        $defaultSort->assertOk()
            ->assertJsonPath('data.0.id', $alpha->id)
            ->assertJsonPath('data.1.id', $bravo->id);
        $priceSort->assertOk()
            ->assertJsonPath('data.0.id', $alpha->id)
            ->assertJsonPath('data.1.id', $charlie->id)
            ->assertJsonPath('data.2.id', $bravo->id);
        $createdAtSort->assertOk()
            ->assertJsonPath('data.0.id', $charlie->id)
            ->assertJsonPath('data.1.id', $bravo->id)
            ->assertJsonPath('data.2.id', $alpha->id);
        $invalidSort->assertOk()
            ->assertJsonPath('data.0.id', $alpha->id)
            ->assertJsonPath('data.1.id', $bravo->id);
    }

    /**
     * Pagine les résultats et plafonne per_page à 100.
     */
    public function test_menu_item_index_paginates_and_caps_per_page_at_100(): void
    {
        $category = Category::factory()->create();
        MenuItem::factory()->count(105)->for($category)->create();
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $cappedResponse = $this->withToken($token)->getJson('/api/v1/menu-items?per_page=500');
        $secondPageResponse = $this->withToken($token)
            ->getJson('/api/v1/menu-items?per_page=10&page=2');

        $cappedResponse->assertOk()
            ->assertJsonCount(100, 'data')
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.total', 105);
        $secondPageResponse->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.current_page', 2);
    }

    /**
     * Refuse la suppression d'un plat référencé dans une ligne de commande.
     */
    public function test_menu_item_deletion_returns_409_when_it_is_ordered(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('menu/commande.jpg', 'image');
        $menuItem = MenuItem::factory()->create(['image' => 'menu/commande.jpg']);
        OrderItem::factory()->create(['menu_item_id' => $menuItem->id]);
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/menu-items/'.$menuItem->id);

        $response->assertConflict()
            ->assertJsonPath(
                'message',
                'Ce plat est lié à une commande. Rendez-le indisponible plutôt que de le supprimer.',
            );
        $this->assertDatabaseHas('menu_items', ['id' => $menuItem->id]);
        Storage::disk('public')->assertExists('menu/commande.jpg');
    }

    /**
     * Supprime un plat non commandé et son image avec une réponse 200.
     */
    public function test_admin_can_delete_an_unordered_menu_item_and_its_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('menu/a-supprimer.jpg', 'image');
        $menuItem = MenuItem::factory()->create(['image' => 'menu/a-supprimer.jpg']);
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/menu-items/'.$menuItem->id);

        $response->assertOk()->assertJsonPath('message', 'Plat supprimé.');
        $this->assertDatabaseMissing('menu_items', ['id' => $menuItem->id]);
        Storage::disk('public')->assertMissing('menu/a-supprimer.jpg');
    }

    /**
     * Supprime le fichier de l'image d'un plat et remet `image_url` à null sans toucher au plat.
     */
    public function test_admin_can_delete_the_image_of_a_menu_item(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('menu/a-retirer.jpg', 'image');
        Storage::disk('public')->put('menu/autre-plat.jpg', 'image');
        $menuItem = MenuItem::factory()->create(['nom' => 'Brochettes', 'image' => 'menu/a-retirer.jpg']);
        MenuItem::factory()->create(['image' => 'menu/autre-plat.jpg']);
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($admin->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/menu-items/'.$menuItem->id.'/image');

        $response->assertOk()
            ->assertJsonPath('data.id', $menuItem->id)
            ->assertJsonPath('data.nom', 'Brochettes')
            ->assertJsonPath('data.image_url', null);
        $this->assertDatabaseHas('menu_items', ['id' => $menuItem->id, 'image' => null]);
        Storage::disk('public')->assertMissing('menu/a-retirer.jpg');
        Storage::disk('public')->assertExists('menu/autre-plat.jpg');
    }

    /**
     * Refuse aux autres rôles la suppression de l'image d'un plat, qui reste en place.
     */
    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_cannot_delete_the_image_of_a_menu_item(string $role): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('menu/a-garder.jpg', 'image');
        $menuItem = MenuItem::factory()->create(['image' => 'menu/a-garder.jpg']);
        $user = User::factory()->create(['role' => $role]);

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/menu-items/'.$menuItem->id.'/image')
            ->assertForbidden();

        $this->assertDatabaseHas('menu_items', ['id' => $menuItem->id, 'image' => 'menu/a-garder.jpg']);
        Storage::disk('public')->assertExists('menu/a-garder.jpg');
    }

    /**
     * Rôles du personnel qui ne gèrent pas le menu.
     *
     * @return array<string, array{string}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'serveur' => ['serveur'],
            'cuisinier' => ['cuisinier'],
            'caissier' => ['caissier'],
        ];
    }

    /**
     * Permet aux administrateurs et cuisiniers de modifier la disponibilité.
     */
    #[DataProvider('availabilityRoles')]
    public function test_admin_and_cook_can_update_menu_item_availability(string $role): void
    {
        $menuItem = MenuItem::factory()->create(['disponible' => true]);
        $user = User::factory()->create(['role' => $role]);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->patchJson('/api/v1/menu-items/'.$menuItem->id.'/availability', ['disponible' => false]);

        $response->assertOk()->assertJsonPath('data.disponible', false);
        $this->assertDatabaseHas('menu_items', ['id' => $menuItem->id, 'disponible' => false]);
    }

    /**
     * Refuse la modification de disponibilité à un serveur.
     */
    public function test_server_cannot_update_menu_item_availability(): void
    {
        $menuItem = MenuItem::factory()->create(['disponible' => true]);
        $user = User::factory()->create(['role' => 'serveur']);

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->patchJson('/api/v1/menu-items/'.$menuItem->id.'/availability', ['disponible' => false])
            ->assertForbidden();

        $this->assertDatabaseHas('menu_items', ['id' => $menuItem->id, 'disponible' => true]);
    }

    /**
     * Réduit une grande image de plat à 800 pixels de côté en gardant ses proportions et son format.
     */
    public function test_dish_image_is_reduced_to_800_pixels_on_upload(): void
    {
        Storage::fake('public');
        $category = Category::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($admin->createToken('mobile')->plainTextToken)
            ->post('/api/v1/menu-items', [
                'category_id' => $category->id,
                'nom' => 'Plateau du chef',
                'prix' => '18.00',
                'image' => UploadedFile::fake()->image('grand.jpg', 1600, 1200),
            ]);

        $response->assertCreated();
        $menuItem = MenuItem::query()->findOrFail($response->json('data.id'));
        $this->assertStringStartsWith('menu/', $menuItem->image);
        $this->assertStringEndsWith('.jpg', $menuItem->image);
        $this->assertStoredImage($menuItem->image, 800, 600, 'image/jpeg');
    }

    /**
     * Garde la taille d'une petite image de plat au lieu de l'agrandir.
     */
    public function test_small_dish_image_is_not_enlarged(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('menu/ancienne.jpg', 'ancienne image');
        $menuItem = MenuItem::factory()->create(['image' => 'menu/ancienne.jpg']);
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($admin->createToken('mobile')->plainTextToken)
            ->patch('/api/v1/menu-items/'.$menuItem->id, [
                'image' => UploadedFile::fake()->image('petite.png', 300, 200),
            ]);

        $response->assertOk();
        $this->assertStoredImage((string) $menuItem->refresh()->image, 300, 200, 'image/png');
    }

    /**
     * Refuse, à la création comme à la modification, une image de plus de 6000 pixels de côté.
     */
    #[DataProvider('menuItemImageRequests')]
    public function test_dish_image_wider_than_6000_pixels_is_refused(string $method, bool $existingMenuItem): void
    {
        Storage::fake('public');
        $category = Category::factory()->create();
        $menuItem = $existingMenuItem ? MenuItem::factory()->create(['nom' => 'Plat existant']) : null;
        $admin = User::factory()->create(['role' => 'admin']);
        $uri = $menuItem === null ? '/api/v1/menu-items' : '/api/v1/menu-items/'.$menuItem->id;

        $response = $this->withToken($admin->createToken('mobile')->plainTextToken)
            ->{$method}($uri, [
                'category_id' => $category->id,
                'nom' => 'Plat panoramique',
                'prix' => '9.00',
                'image' => UploadedFile::fake()->image('immense.png', 6001, 10),
            ], ['Accept' => 'application/json']);

        $response->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'L’image ne peut pas dépasser 6000 pixels de côté.');
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseMissing('menu_items', ['nom' => 'Plat panoramique']);
    }

    /**
     * Requêtes qui envoient une image de plat : création et modification.
     *
     * @return array<string, array{string, bool}>
     */
    public static function menuItemImageRequests(): array
    {
        return [
            'création' => ['post', false],
            'modification' => ['patch', true],
        ];
    }

    /**
     * Vérifie les dimensions et le format réel d'une image enregistrée sur le disque public.
     */
    private function assertStoredImage(string $path, int $width, int $height, string $mimeType): void
    {
        $imageInfo = getimagesizefromstring((string) Storage::disk('public')->get($path));

        $this->assertNotFalse($imageInfo, 'Le fichier enregistré n’est pas une image lisible.');
        $this->assertSame([$width, $height], [$imageInfo[0], $imageInfo[1]]);
        $this->assertSame($mimeType, $imageInfo['mime']);
    }

    /**
     * Crée un fichier PNG 1×1 valide (contrôles CRC corrects), décodable par GD.
     */
    private function validPngUpload(string $name): UploadedFile
    {
        $contents = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP4P9P4PwAHMQLLg39xVAAAAABJRU5ErkJggg==',
            true,
        );

        if ($contents === false) {
            throw new LogicException('Le contenu PNG de test est invalide.');
        }

        return UploadedFile::fake()->createWithContent($name, $contents);
    }
}
