<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\OrderCreated;
use App\Events\OrderDeleted;
use App\Events\OrderStatusChanged;
use App\Events\OrderUpdated;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fournit les rôles autorisés à consulter les commandes.
     *
     * @return array<string, array{string}>
     */
    public static function connectedRoles(): array
    {
        return [
            'administrateur' => ['admin'],
            'serveur' => ['serveur'],
            'cuisinier' => ['cuisinier'],
            'caissier' => ['caissier'],
        ];
    }

    /**
     * Fournit chaque transition valide, son rôle et son horodatage éventuel.
     *
     * @return array<string, array{string, string, string, string|null}>
     */
    public static function allowedStatusTransitions(): array
    {
        return [
            'le cuisinier démarre la préparation' => ['en_attente', 'en_preparation', 'cuisinier', 'preparation_started_at'],
            'administrateur démarre la préparation' => ['en_attente', 'en_preparation', 'admin', 'preparation_started_at'],
            'le cuisinier termine la préparation' => ['en_preparation', 'prete', 'cuisinier', 'ready_at'],
            'administrateur termine la préparation' => ['en_preparation', 'prete', 'admin', 'ready_at'],
            'le serveur marque la commande servie' => ['prete', 'servie', 'serveur', 'served_at'],
            'administrateur marque la commande servie' => ['prete', 'servie', 'admin', 'served_at'],
            'le serveur annule sa commande en attente' => ['en_attente', 'annulee', 'serveur', null],
            'administrateur annule une commande en attente' => ['en_attente', 'annulee', 'admin', null],
            'administrateur annule une commande en préparation' => ['en_preparation', 'annulee', 'admin', null],
            'administrateur annule une commande prête' => ['prete', 'annulee', 'admin', null],
            'administrateur annule une commande servie' => ['servie', 'annulee', 'admin', null],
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
     * Retourne 401 sans token et sans redirection HTML pour la liste.
     */
    public function test_order_index_returns_json_401_without_a_token(): void
    {
        $response = $this->get('/api/v1/orders');

        $response->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    /**
     * Autorise chaque rôle connecté à consulter la liste des commandes.
     */
    #[DataProvider('connectedRoles')]
    public function test_order_index_returns_200_for_each_connected_role(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        Order::factory()->for($user)->create();

        $response = $this->withToken($this->tokenFor($user))->getJson('/api/v1/orders');

        $response->assertOk()->assertJsonCount(1, 'data');
    }

    /**
     * Crée une commande sur place au prix en base et occupe sa table.
     */
    public function test_server_can_create_a_dine_in_order_using_database_prices(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $table = RestaurantTable::factory()->create(['statut' => 'libre']);
        $menuItem = MenuItem::factory()->create([
            'prix' => '12.34',
            'disponible' => true,
        ]);

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/orders', [
            'type' => 'sur_place',
            'restaurant_table_id' => $table->id,
            'items' => [[
                'menu_item_id' => $menuItem->id,
                'quantite' => 2,
                'prix_unitaire' => '0.01',
            ]],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.statut', 'en_attente')
            ->assertJsonPath('data.total', 24.68)
            ->assertJsonPath('data.table.id', $table->id)
            ->assertJsonPath('data.items.0.prix_unitaire', 12.34)
            ->assertJsonPath('data.items.0.sous_total', 24.68);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('data.id'),
            'user_id' => $server->id,
            'total' => '24.68',
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $response->json('data.id'),
            'menu_item_id' => $menuItem->id,
            'prix_unitaire' => '12.34',
            'quantite' => 2,
        ]);
        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
            'statut' => 'occupee',
        ]);
    }

    /**
     * Crée une commande à emporter avec le nom du client et sans table.
     */
    public function test_server_can_create_a_takeaway_order_with_a_customer_name(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $menuItem = MenuItem::factory()->create(['prix' => '8.50']);

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/orders', [
            'type' => 'emporter',
            'nom_client' => 'Camille Martin',
            'items' => [[
                'menu_item_id' => $menuItem->id,
                'quantite' => 1,
            ]],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.nom_client', 'Camille Martin')
            ->assertJsonPath('data.table', null)
            ->assertJsonPath('data.total', 8.5);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('data.id'),
            'type' => 'emporter',
            'nom_client' => 'Camille Martin',
        ]);
    }

    /**
     * Refuse une commande si un plat sélectionné est indisponible.
     */
    public function test_order_creation_returns_422_for_an_unavailable_menu_item(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $menuItem = MenuItem::factory()->create([
            'nom' => 'Soupe du jour',
            'disponible' => false,
        ]);

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/orders', [
            'type' => 'emporter',
            'nom_client' => 'Client',
            'items' => [['menu_item_id' => $menuItem->id, 'quantite' => 1]],
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'Le plat « Soupe du jour » n’est pas disponible.');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    /**
     * Refuse un total supérieur à la capacité de la colonne des commandes.
     */
    public function test_order_creation_returns_422_when_total_exceeds_database_capacity(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $menuItem = MenuItem::factory()->create(['prix' => '99999999.99']);

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/orders', [
            'type' => 'emporter',
            'nom_client' => 'Client',
            'items' => [['menu_item_id' => $menuItem->id, 'quantite' => 2]],
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'Le total de la commande dépasse le montant maximal autorisé.');
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Refuse une commande sur place sans table et une commande sans article.
     */
    public function test_order_creation_returns_422_when_table_or_items_are_missing(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/orders', [
            'type' => 'sur_place',
            'items' => [],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['restaurant_table_id', 'items'])
            ->assertJsonPath('errors.restaurant_table_id.0', 'La table est obligatoire pour une commande sur place.')
            ->assertJsonPath('errors.items.0', 'La commande doit contenir au moins un article.');

        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Refuse un plat répété dans les articles d'une même commande.
     */
    public function test_order_creation_returns_422_for_duplicate_menu_items(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $menuItem = MenuItem::factory()->create();

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/orders', [
            'type' => 'emporter',
            'nom_client' => 'Client',
            'items' => [
                ['menu_item_id' => $menuItem->id, 'quantite' => 1],
                ['menu_item_id' => $menuItem->id, 'quantite' => 2],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items.1.menu_item_id'])
            ->assertJsonFragment([
                'items.1.menu_item_id' => [
                    'Un même plat ne peut apparaître qu’une seule fois dans la commande.',
                ],
            ]);

        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Refuse la création d'une commande pour le rôle cuisinier.
     */
    public function test_cook_cannot_create_an_order_and_receives_403(): void
    {
        $cook = User::factory()->create(['role' => 'cuisinier']);

        $response = $this->withToken($this->tokenFor($cook))->postJson('/api/v1/orders', []);

        $response->assertForbidden()->assertJsonPath('message', 'Accès interdit.');
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Limite les commandes d'un serveur aux siennes sans contour par la recherche numérique.
     */
    public function test_server_only_sees_and_opens_own_orders(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $otherServer = User::factory()->create(['role' => 'serveur']);
        $ownOrder = Order::factory()->for($server)->create();
        $otherOrder = Order::factory()->for($otherServer)->create();
        $token = $this->tokenFor($server);

        $indexResponse = $this->withToken($token)->getJson('/api/v1/orders');
        $searchResponse = $this->withToken($token)->getJson('/api/v1/orders?search='.$otherOrder->id);
        $showResponse = $this->withToken($token)->getJson('/api/v1/orders/'.$otherOrder->id);

        $indexResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownOrder->id);
        $searchResponse->assertOk()->assertJsonCount(0, 'data');
        $showResponse->assertForbidden()
            ->assertJsonPath('message', 'Vous ne pouvez consulter que vos propres commandes.');
    }

    /**
     * Applique chaque transition autorisée et vérifie l'horodatage associé.
     */
    #[DataProvider('allowedStatusTransitions')]
    public function test_order_status_transition_succeeds_for_the_allowed_role(
        string $currentStatus,
        string $nextStatus,
        string $role,
        ?string $timestamp,
    ): void {
        $actor = User::factory()->create(['role' => $role]);
        $owner = $role === 'serveur'
            ? $actor
            : User::factory()->create(['role' => 'serveur']);
        $order = Order::factory()->for($owner)->create(['statut' => $currentStatus]);

        $response = $this->withToken($this->tokenFor($actor))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => $nextStatus],
        );

        $response->assertOk()->assertJsonPath('data.statut', $nextStatus);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'statut' => $nextStatus,
        ]);

        if ($timestamp !== null) {
            $response->assertJsonPath('data.'.$timestamp, fn ($value): bool => $value !== null);
        }
    }

    /**
     * Refuse une transition interdite avec le statut actuel dans l'erreur.
     */
    public function test_invalid_order_status_transition_returns_422_with_current_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->create(['statut' => OrderStatus::EnAttente]);

        $response = $this->withToken($this->tokenFor($admin))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'servie'],
        );

        $response->assertUnprocessable()
            ->assertJsonPath('errors.statut.0', 'Transition impossible depuis le statut « en_attente » vers « servie ».');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'statut' => 'en_attente']);
    }

    /**
     * Refuse une transition valide lorsque le rôle connecté n'y est pas autorisé.
     */
    public function test_server_cannot_start_preparation_and_receives_403(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $order = Order::factory()->for($server)->create(['statut' => 'en_attente']);

        $response = $this->withToken($this->tokenFor($server))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'en_preparation'],
        );

        $response->assertForbidden()
            ->assertJsonPath('message', 'Votre rôle ne permet pas cette transition de statut.');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'statut' => 'en_attente']);
    }

    /**
     * Refuse le statut payée, réservé à la route de paiement.
     */
    public function test_order_status_route_rejects_the_paid_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->create(['statut' => 'en_attente']);

        $response = $this->withToken($this->tokenFor($admin))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'payee'],
        );

        $response->assertUnprocessable()
            ->assertJsonPath('errors.statut.0', 'Transition impossible depuis le statut « en_attente » vers « payee ».');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'statut' => 'en_attente']);
    }

    /**
     * Interdit à un serveur d'annuler la commande en attente d'un autre serveur.
     */
    public function test_server_cannot_cancel_another_servers_pending_order(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $otherServer = User::factory()->create(['role' => 'serveur']);
        $order = Order::factory()->for($otherServer)->create(['statut' => 'en_attente']);

        $response = $this->withToken($this->tokenFor($server))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'annulee'],
        );

        $response->assertForbidden()
            ->assertJsonPath('message', 'Vous ne pouvez annuler que vos propres commandes.');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'statut' => 'en_attente']);
    }

    /**
     * Remplace les articles d'une commande en attente et recalcule le prix depuis la base.
     */
    public function test_server_can_replace_pending_order_items_using_database_prices(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $oldMenuItem = MenuItem::factory()->create(['prix' => '4.00']);
        $newMenuItem = MenuItem::factory()->create(['prix' => '13.50']);
        $order = Order::factory()->for($server)->create(['statut' => 'en_attente', 'total' => '4.00']);
        OrderItem::factory()->for($order, 'order')->for($oldMenuItem, 'menuItem')->create([
            'quantite' => 1,
            'prix_unitaire' => '4.00',
        ]);

        $response = $this->withToken($this->tokenFor($server))->putJson('/api/v1/orders/'.$order->id, [
            'items' => [[
                'menu_item_id' => $newMenuItem->id,
                'quantite' => 2,
                'prix_unitaire' => '0.01',
            ]],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.total', 27)
            ->assertJsonPath('data.items.0.menu_item_id', $newMenuItem->id)
            ->assertJsonPath('data.items.0.prix_unitaire', 13.5);

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'total' => '27.00']);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'menu_item_id' => $newMenuItem->id,
            'prix_unitaire' => '13.50',
            'quantite' => 2,
        ]);
    }

    /**
     * Refuse la modification des articles dès que la commande n'est plus en attente.
     */
    public function test_order_item_update_returns_409_when_order_is_not_pending(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $menuItem = MenuItem::factory()->create();
        $order = Order::factory()->for($server)->create(['statut' => 'en_preparation']);
        OrderItem::factory()->for($order, 'order')->for($menuItem, 'menuItem')->create();

        $response = $this->withToken($this->tokenFor($server))->putJson('/api/v1/orders/'.$order->id, [
            'items' => [['menu_item_id' => $menuItem->id, 'quantite' => 2]],
        ]);

        $response->assertStatus(409)
            ->assertJsonPath('message', 'Les articles ne peuvent être modifiés que lorsque la commande est en attente.');
        $this->assertDatabaseCount('order_items', 1);
    }

    /**
     * Ne libère la table après annulation que lorsqu'il ne reste aucune commande active.
     */
    public function test_cancelling_orders_releases_table_only_after_the_last_active_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create(['statut' => 'occupee']);
        $firstOrder = Order::factory()->create([
            'restaurant_table_id' => $table->id,
            'statut' => 'en_attente',
        ]);
        $secondOrder = Order::factory()->create([
            'restaurant_table_id' => $table->id,
            'statut' => 'en_preparation',
        ]);
        $token = $this->tokenFor($admin);

        $firstResponse = $this->withToken($token)->patchJson(
            '/api/v1/orders/'.$firstOrder->id.'/status',
            ['statut' => 'annulee'],
        );
        $firstResponse->assertOk();
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'occupee']);

        $secondResponse = $this->withToken($token)->patchJson(
            '/api/v1/orders/'.$secondOrder->id.'/status',
            ['statut' => 'annulee'],
        );
        $secondResponse->assertOk();
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'libre']);
    }

    /**
     * Filtre les commandes par statut, type, table, serveur, recherche et dates.
     */
    public function test_order_index_applies_filters_search_sort_and_date_ranges(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $server = User::factory()->create(['role' => 'serveur']);
        $otherServer = User::factory()->create(['role' => 'serveur']);
        $table = RestaurantTable::factory()->create();
        $otherTable = RestaurantTable::factory()->create();

        $alice = Order::factory()->for($server)->create([
            'type' => 'emporter',
            'nom_client' => 'Alice Martin',
            'statut' => 'en_attente',
            'total' => '25.00',
            'created_at' => '2025-03-10 10:00:00',
        ]);
        $tableOrder = Order::factory()->for($server)->create([
            'type' => 'sur_place',
            'restaurant_table_id' => $table->id,
            'nom_client' => 'Benoit Durand',
            'statut' => 'en_preparation',
            'total' => '10.00',
            'created_at' => '2025-03-11 10:00:00',
        ]);
        Order::factory()->for($otherServer)->create([
            'type' => 'sur_place',
            'restaurant_table_id' => $otherTable->id,
            'nom_client' => 'Alice Petit',
            'statut' => 'prete',
            'total' => '30.00',
            'created_at' => '2025-03-12 10:00:00',
        ]);
        $token = $this->tokenFor($admin);

        $multiStatusResponse = $this->withToken($token)->getJson(
            '/api/v1/orders?statut=en_attente,en_preparation',
        );
        $typeResponse = $this->withToken($token)->getJson('/api/v1/orders?type=sur_place');
        $tableResponse = $this->withToken($token)->getJson('/api/v1/orders?restaurant_table_id='.$table->id);
        $serverResponse = $this->withToken($token)->getJson('/api/v1/orders?user_id='.$server->id);
        $nameSearchResponse = $this->withToken($token)->getJson('/api/v1/orders?search=Alice');
        $numberSearchResponse = $this->withToken($token)->getJson('/api/v1/orders?search='.$alice->id);
        $dateResponse = $this->withToken($token)->getJson('/api/v1/orders?date=2025-03-11');
        $rangeResponse = $this->withToken($token)->getJson(
            '/api/v1/orders?date_from=2025-03-10&date_to=2025-03-11',
        );
        $sortResponse = $this->withToken($token)->getJson('/api/v1/orders?sort=total&direction=asc');

        $multiStatusResponse->assertOk()->assertJsonCount(2, 'data');
        $typeResponse->assertOk()->assertJsonCount(2, 'data');
        $tableResponse->assertOk()->assertJsonPath('data.0.id', $tableOrder->id);
        $serverResponse->assertOk()->assertJsonCount(2, 'data');
        $nameSearchResponse->assertOk()->assertJsonCount(2, 'data');
        $numberSearchResponse->assertOk()->assertJsonPath('data.0.id', $alice->id);
        $dateResponse->assertOk()->assertJsonPath('data.0.id', $tableOrder->id);
        $rangeResponse->assertOk()->assertJsonCount(2, 'data');
        $sortResponse->assertOk()->assertJsonPath('data.0.id', $tableOrder->id);
    }

    /**
     * Compte toute la journée demandée, de 00:00:00 à 23:59:59, sans déborder sur les jours voisins.
     */
    public function test_order_date_filters_cover_whole_days(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $dayBefore = Order::factory()->create(['created_at' => '2025-03-10 23:59:59']);
        $firstSecond = Order::factory()->create(['created_at' => '2025-03-11 00:00:00']);
        $lastSecond = Order::factory()->create(['created_at' => '2025-03-11 23:59:59']);
        $dayAfter = Order::factory()->create(['created_at' => '2025-03-12 00:00:00']);
        $token = $this->tokenFor($admin);

        $dayResponse = $this->withToken($token)->getJson('/api/v1/orders?date=2025-03-11');
        $fromResponse = $this->withToken($token)->getJson('/api/v1/orders?date_from=2025-03-11');
        $toResponse = $this->withToken($token)->getJson('/api/v1/orders?date_to=2025-03-11');

        $this->assertEqualsCanonicalizing(
            [$firstSecond->id, $lastSecond->id],
            $dayResponse->assertOk()->json('data.*.id'),
        );
        $this->assertEqualsCanonicalizing(
            [$firstSecond->id, $lastSecond->id, $dayAfter->id],
            $fromResponse->assertOk()->json('data.*.id'),
        );
        $this->assertEqualsCanonicalizing(
            [$dayBefore->id, $firstSecond->id, $lastSecond->id],
            $toResponse->assertOk()->json('data.*.id'),
        );
    }

    /**
     * Retourne une erreur de validation française si le tri demandé n'est pas autorisé.
     */
    public function test_order_index_rejects_an_unapproved_sort_column(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson('/api/v1/orders?sort=nom_client');

        $response->assertUnprocessable()
            ->assertJsonPath('errors.sort.0', 'Le tri demandé est invalide.');
    }

    /**
     * Trie la file de cuisine du plus ancien au plus récent par défaut.
     */
    public function test_kitchen_queue_uses_oldest_first_for_pending_and_preparing_orders(): void
    {
        $cook = User::factory()->create(['role' => 'cuisinier']);
        $oldest = Order::factory()->create([
            'statut' => 'en_preparation',
            'created_at' => '2025-03-01 10:00:00',
        ]);
        $newest = Order::factory()->create([
            'statut' => 'en_attente',
            'created_at' => '2025-03-02 10:00:00',
        ]);
        Order::factory()->create([
            'statut' => 'prete',
            'created_at' => '2025-02-28 10:00:00',
        ]);

        $response = $this->withToken($this->tokenFor($cook))->getJson(
            '/api/v1/orders?statut=en_attente,en_preparation',
        );

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $oldest->id)
            ->assertJsonPath('data.1.id', $newest->id);

        $mixedStatusesResponse = $this->withToken($this->tokenFor($cook))->getJson(
            '/api/v1/orders?statut=en_preparation,prete',
        );

        $mixedStatusesResponse->assertOk()
            ->assertJsonPath('data.0.id', $oldest->id);
    }

    /**
     * Limite la pagination à 100 résultats et conserve la pagination Laravel.
     */
    public function test_order_index_caps_per_page_at_100_and_supports_next_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Order::factory()->count(105)->for($admin)->create();
        $token = $this->tokenFor($admin);

        $firstPage = $this->withToken($token)->getJson('/api/v1/orders?per_page=500');
        $secondPage = $this->withToken($token)->getJson('/api/v1/orders?per_page=5&page=2');

        $firstPage->assertOk()
            ->assertJsonCount(100, 'data')
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.total', 105);
        $secondPage->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.current_page', 2);
    }

    /**
     * Autorise la suppression admin d'une commande annulée sans paiement.
     */
    public function test_admin_can_delete_a_cancelled_order_without_payment(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->create(['statut' => 'annulee']);

        $response = $this->withToken($this->tokenFor($admin))->deleteJson('/api/v1/orders/'.$order->id);

        $response->assertOk()->assertJsonPath('message', 'Commande supprimée.');
        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
    }

    /**
     * Refuse la suppression d'une commande active avec un conflit 409.
     */
    public function test_admin_cannot_delete_an_active_order_and_receives_409(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->create(['statut' => 'en_preparation']);

        $response = $this->withToken($this->tokenFor($admin))->deleteJson('/api/v1/orders/'.$order->id);

        $response->assertStatus(409)
            ->assertJsonPath('message', 'Seules les commandes en attente ou annulées sans paiement peuvent être supprimées.');
        $this->assertModelExists($order);
    }

    /**
     * Refuse la suppression d'une commande annulée qui possède un paiement.
     */
    public function test_admin_cannot_delete_an_order_with_a_payment(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->create(['statut' => 'annulee']);
        Payment::factory()->for($order)->create();

        $response = $this->withToken($this->tokenFor($admin))->deleteJson('/api/v1/orders/'.$order->id);

        $response->assertStatus(409);
        $this->assertModelExists($order);
    }

    /**
     * Refuse à un serveur la suppression d'une commande avec une réponse 403.
     */
    public function test_server_cannot_delete_an_order_and_receives_403(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $order = Order::factory()->for($server)->create(['statut' => 'annulee']);

        $response = $this->withToken($this->tokenFor($server))->deleteJson('/api/v1/orders/'.$order->id);

        $response->assertForbidden()->assertJsonPath('message', 'Accès interdit.');
        $this->assertModelExists($order);
    }

    /**
     * Confirme dès sa création une commande prise par un serveur, avec l'origine « serveur ».
     */
    public function test_server_order_is_confirmed_as_soon_as_it_is_created(): void
    {
        $this->freezeSecond();
        $server = User::factory()->create(['role' => 'serveur']);
        $menuItem = MenuItem::factory()->create(['prix' => '8.50']);

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/orders', [
            'type' => 'emporter',
            'nom_client' => 'Camille Martin',
            'items' => [[
                'menu_item_id' => $menuItem->id,
                'quantite' => 1,
            ]],
        ]);

        $response->assertCreated()->assertJsonPath('data.origine', 'serveur');
        $this->assertDatabaseHas('orders', [
            'id' => $response->json('data.id'),
            'origine' => 'serveur',
            'validated_at' => now()->toDateTimeString(),
        ]);
    }

    /**
     * Montre à un serveur ses commandes et toutes les commandes passées par QR code qui attendent une validation.
     */
    public function test_server_sees_and_opens_qr_orders_awaiting_validation(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $ownOrder = Order::factory()->for($server)->create();
        Order::factory()->create();
        $qrOrder = Order::factory()->awaitingValidation()->create();
        $token = $this->tokenFor($server);

        $indexResponse = $this->withToken($token)->getJson('/api/v1/orders?direction=asc');
        $showResponse = $this->withToken($token)->getJson('/api/v1/orders/'.$qrOrder->id);

        $indexResponse->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $ownOrder->id)
            ->assertJsonPath('data.1.id', $qrOrder->id);
        $showResponse->assertOk()
            ->assertJsonPath('data.statut', 'a_valider')
            ->assertJsonPath('data.origine', 'qr')
            ->assertJsonPath('data.serveur', null);
    }

    /**
     * Attribue la commande QR au serveur qui la valide et l'envoie en cuisine.
     */
    public function test_server_validation_assigns_the_qr_order_and_sends_it_to_the_kitchen(): void
    {
        $this->freezeSecond();
        $server = User::factory()->create(['role' => 'serveur']);
        $order = Order::factory()->awaitingValidation()->create();

        $response = $this->withToken($this->tokenFor($server))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'en_attente'],
        );

        $response->assertOk()
            ->assertJsonPath('data.statut', 'en_attente')
            ->assertJsonPath('data.serveur.id', $server->id);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'statut' => 'en_attente',
            'user_id' => $server->id,
            'validated_at' => now()->toDateTimeString(),
        ]);
    }

    /**
     * Refuse avec 422 la validation d'une commande QR déjà validée, sans changer son serveur.
     */
    public function test_validating_an_already_validated_qr_order_returns_422(): void
    {
        $firstServer = User::factory()->create(['role' => 'serveur']);
        $secondServer = User::factory()->create(['role' => 'serveur']);
        $order = Order::factory()->for($firstServer)->create([
            'origine' => 'qr',
            'statut' => 'en_attente',
        ]);

        $response = $this->withToken($this->tokenFor($secondServer))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'en_attente'],
        );

        $response->assertUnprocessable()->assertJsonValidationErrors(['statut']);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => $firstServer->id]);
    }

    /**
     * Refuse une commande QR : elle est annulée sans serveur et la table est libérée.
     */
    public function test_server_refusal_cancels_the_qr_order_and_releases_the_table(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $table = RestaurantTable::factory()->create(['statut' => 'occupee']);
        $order = Order::factory()->awaitingValidation()->create(['restaurant_table_id' => $table->id]);

        $response = $this->withToken($this->tokenFor($server))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'annulee'],
        );

        $response->assertOk()->assertJsonPath('data.statut', 'annulee');
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'statut' => 'annulee',
            'user_id' => null,
            'validated_at' => null,
        ]);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'libre']);
    }

    /**
     * Interdit au cuisinier de valider une commande passée par QR code.
     */
    public function test_cook_cannot_validate_a_qr_order_and_receives_403(): void
    {
        $cook = User::factory()->create(['role' => 'cuisinier']);
        $order = Order::factory()->awaitingValidation()->create();

        $response = $this->withToken($this->tokenFor($cook))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'en_attente'],
        );

        $response->assertForbidden()
            ->assertJsonPath('message', 'Votre rôle ne permet pas cette transition de statut.');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'statut' => 'a_valider']);
    }

    /**
     * Diffuse « commande.creee » sur le canal des commandes, avec la commande complète.
     */
    public function test_new_order_is_broadcast_on_the_orders_channel(): void
    {
        Event::fake([OrderCreated::class]);
        $server = User::factory()->create(['role' => 'serveur']);
        $menuItem = MenuItem::factory()->create(['prix' => '8.50']);

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/orders', [
            'type' => 'emporter',
            'nom_client' => 'Camille Martin',
            'items' => [[
                'menu_item_id' => $menuItem->id,
                'quantite' => 2,
            ]],
        ]);

        $response->assertCreated();
        Event::assertDispatched(OrderCreated::class, function (OrderCreated $event) use ($response, $server): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'commande.creee'
                && $event->broadcastOn()[0]->name === 'private-commandes'
                && $payload['commande']['id'] === $response->json('data.id')
                && $payload['commande']['statut'] === 'en_attente'
                && $payload['commande']['serveur']['id'] === $server->id
                && $payload['commande']['items'][0]['quantite'] === 2;
        });
    }

    /**
     * Diffuse « commande.statut-modifie » avec le nouveau statut et le statut précédent.
     */
    public function test_status_change_is_broadcast_with_the_previous_status(): void
    {
        Event::fake([OrderStatusChanged::class]);
        $cook = User::factory()->create(['role' => 'cuisinier']);
        $order = Order::factory()->create(['statut' => 'en_attente']);

        $response = $this->withToken($this->tokenFor($cook))->patchJson(
            '/api/v1/orders/'.$order->id.'/status',
            ['statut' => 'en_preparation'],
        );

        $response->assertOk();
        Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $event) use ($order): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'commande.statut-modifie'
                && $event->broadcastOn()[0]->name === 'private-commandes'
                && $payload['commande']['id'] === $order->id
                && $payload['commande']['statut'] === 'en_preparation'
                && $payload['ancien_statut'] === 'en_attente';
        });
    }

    /**
     * Diffuse « commande.modifiee » quand les articles d'une commande en attente sont remplacés.
     */
    public function test_item_replacement_is_broadcast_on_the_orders_channel(): void
    {
        Event::fake([OrderUpdated::class]);
        $server = User::factory()->create(['role' => 'serveur']);
        $newMenuItem = MenuItem::factory()->create(['prix' => '13.50']);
        $order = Order::factory()->for($server)->create(['statut' => 'en_attente']);

        $response = $this->withToken($this->tokenFor($server))->putJson('/api/v1/orders/'.$order->id, [
            'items' => [[
                'menu_item_id' => $newMenuItem->id,
                'quantite' => 3,
            ]],
        ]);

        $response->assertOk();
        Event::assertDispatched(OrderUpdated::class, function (OrderUpdated $event) use ($order, $newMenuItem): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'commande.modifiee'
                && $payload['commande']['id'] === $order->id
                && $payload['commande']['items'][0]['menu_item_id'] === $newMenuItem->id
                && $payload['commande']['items'][0]['quantite'] === 3;
        });
    }

    /**
     * Diffuse « commande.supprimee » avec les identifiants de la commande supprimée.
     */
    public function test_deleted_order_is_broadcast_with_its_identifiers(): void
    {
        Event::fake([OrderDeleted::class]);
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->create(['statut' => 'annulee']);

        $response = $this->withToken($this->tokenFor($admin))->deleteJson('/api/v1/orders/'.$order->id);

        $response->assertOk();
        Event::assertDispatched(OrderDeleted::class, fn (OrderDeleted $event): bool => $event->broadcastAs() === 'commande.supprimee'
            && $event->broadcastOn()[0]->name === 'private-commandes'
            && $event->broadcastWith() === [
                'commande_id' => $order->id,
                'table_id' => null,
                'statut' => 'annulee',
            ]);
    }
}
