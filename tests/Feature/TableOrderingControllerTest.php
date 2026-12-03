<?php

namespace Tests\Feature;

use App\Events\OrderCreated;
use App\Events\ServiceCallRequested;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\ServiceCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TableOrderingControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Retourne l'adresse de la page ouverte par le QR code de la table.
     */
    private function pageUrl(RestaurantTable $table): string
    {
        return '/t/'.$table->qr_token;
    }

    /**
     * Affiche le numéro de la table et uniquement les plats disponibles, avec leur prix.
     */
    public function test_menu_page_shows_the_table_and_only_available_items(): void
    {
        config(['restaurant.currency' => 'XAF']);
        $table = RestaurantTable::factory()->create(['numero' => 7]);
        $category = Category::factory()->create(['nom' => 'Plats chauds']);
        MenuItem::factory()->for($category)->create(['nom' => 'Poulet braisé', 'prix' => '12.50']);
        MenuItem::factory()->for($category)->create(['nom' => 'Plat épuisé', 'disponible' => false]);

        $response = $this->get($this->pageUrl($table));

        $response->assertOk()
            ->assertSee('Table 7')
            ->assertSee('Plats chauds')
            ->assertSee('Poulet braisé')
            ->assertSee('12,50 XAF')
            ->assertDontSee('Plat épuisé');
    }

    /**
     * Retourne 404 pour un QR code inconnu ou remplacé.
     */
    public function test_menu_page_returns_404_for_an_unknown_qr_token(): void
    {
        $response = $this->get('/t/jeton-inconnu');

        $response->assertNotFound();
    }

    /**
     * Affiche au client les commandes en cours de sa table avec leur statut, mais pas celles déjà payées.
     */
    public function test_menu_page_lists_the_active_orders_of_the_table_with_their_status(): void
    {
        $table = RestaurantTable::factory()->create(['statut' => 'occupee']);
        $paidOrder = Order::factory()->create(['restaurant_table_id' => $table->id, 'statut' => 'payee']);
        $pendingOrder = Order::factory()->awaitingValidation()->create(['restaurant_table_id' => $table->id]);

        $response = $this->get($this->pageUrl($table));

        $response->assertOk()
            ->assertSee('Commande n° '.$pendingOrder->id)
            ->assertSee('En attente de confirmation par un serveur')
            ->assertDontSee('Commande n° '.$paidOrder->id);
    }

    /**
     * Enregistre la commande du client au prix de la base, sans serveur, en attente de validation.
     */
    public function test_customer_order_is_saved_awaiting_waiter_validation(): void
    {
        $table = RestaurantTable::factory()->create(['statut' => 'libre']);
        $chicken = MenuItem::factory()->create(['prix' => '12.50']);
        $juice = MenuItem::factory()->create(['prix' => '2.25']);

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$chicken->id => 2, $juice->id => 1],
            'nom_client' => 'Awa',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHas('status', 'Votre commande a été envoyée. Un serveur va la confirmer avant de la transmettre en cuisine.');
        $order = Order::query()->sole();
        $this->assertSame('a_valider', $order->statut->value);
        $this->assertSame('qr', $order->origine);
        $this->assertNull($order->user_id);
        $this->assertNull($order->validated_at);
        $this->assertSame($table->id, $order->restaurant_table_id);
        $this->assertSame('Awa', $order->nom_client);
        $this->assertSame('27.25', $order->total);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'menu_item_id' => $chicken->id, 'quantite' => 2]);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'menu_item_id' => $juice->id, 'quantite' => 1]);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'occupee']);
    }

    /**
     * Refuse une commande sans aucun plat choisi, avec un message en français.
     */
    public function test_customer_order_without_any_item_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();
        $menuItem = MenuItem::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 0],
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['quantites' => 'Choisissez au moins un plat avant d’envoyer votre commande.']);
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Refuse un plat devenu indisponible entre l'affichage de la page et l'envoi de la commande.
     */
    public function test_customer_order_with_an_unavailable_item_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();
        $menuItem = MenuItem::factory()->create(['nom' => 'Poisson grillé', 'disponible' => false]);

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 1],
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['items' => 'Le plat « Poisson grillé » n’est pas disponible.']);
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Refuse plus de 20 exemplaires d'un même plat.
     */
    public function test_customer_order_with_more_than_20_of_the_same_item_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();
        $menuItem = MenuItem::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 21],
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['quantites.'.$menuItem->id => 'Vous pouvez commander au maximum 20 fois le même plat.']);
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Limite à trois les commandes d'une table qui attendent la confirmation d'un serveur.
     */
    public function test_a_table_cannot_have_more_than_three_orders_awaiting_validation(): void
    {
        $table = RestaurantTable::factory()->create(['statut' => 'occupee']);
        Order::factory()->awaitingValidation()->count(3)->create(['restaurant_table_id' => $table->id]);
        $menuItem = MenuItem::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 1],
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['quantites' => 'Vous avez déjà 3 commandes en attente de confirmation. Un serveur va passer les confirmer.']);
        $this->assertDatabaseCount('orders', 3);
    }

    /**
     * Transmet une demande d'addition au personnel.
     */
    public function test_bill_request_creates_a_pending_bill_call(): void
    {
        $table = RestaurantTable::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/appels', [
            'type' => 'addition',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHas('status', 'Votre demande d’addition a été transmise.');
        $this->assertDatabaseHas('service_calls', [
            'restaurant_table_id' => $table->id,
            'type' => 'addition',
            'statut' => 'en_attente',
        ]);
    }

    /**
     * N'enregistre pas un second appel de serveur tant que le premier n'a pas été pris en charge.
     */
    public function test_waiter_call_is_not_duplicated_while_one_is_pending(): void
    {
        $table = RestaurantTable::factory()->create();
        ServiceCall::factory()->for($table)->create(['type' => 'serveur']);

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/appels', [
            'type' => 'serveur',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHas('status', 'Un serveur a été prévenu et arrive.');
        $this->assertDatabaseCount('service_calls', 1);
    }

    /**
     * Refuse un type d'appel inconnu avec un message en français.
     */
    public function test_unknown_call_type_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/appels', [
            'type' => 'dessert',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['type' => 'Le type d’appel doit être « serveur » ou « addition ».']);
        $this->assertDatabaseCount('service_calls', 0);
    }

    /**
     * Limite à dix par minute les envois d'un même appareil depuis le QR code d'une table.
     */
    public function test_customer_requests_return_429_after_10_per_minute(): void
    {
        $table = RestaurantTable::factory()->create();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->post($this->pageUrl($table).'/appels', ['type' => 'serveur'])->assertRedirect();
        }

        $response = $this->post($this->pageUrl($table).'/appels', ['type' => 'serveur']);

        $response->assertTooManyRequests();
    }

    /**
     * Diffuse la commande du client au personnel, avec le statut « à valider ».
     */
    public function test_customer_order_is_broadcast_to_the_staff_awaiting_validation(): void
    {
        Event::fake([OrderCreated::class]);
        $table = RestaurantTable::factory()->create(['numero' => 9]);
        $menuItem = MenuItem::factory()->create();

        $this->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 1],
        ]);

        Event::assertDispatched(OrderCreated::class, function (OrderCreated $event): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastOn()[0]->name === 'private-commandes'
                && $payload['commande']['statut'] === 'a_valider'
                && $payload['commande']['origine'] === 'qr'
                && $payload['commande']['serveur'] === null
                && $payload['commande']['table']['numero'] === 9;
        });
    }

    /**
     * Diffuse « appel.cree » sur le canal des appels pour une nouvelle demande d'addition.
     */
    public function test_new_bill_request_is_broadcast_on_the_calls_channel(): void
    {
        Event::fake([ServiceCallRequested::class]);
        $table = RestaurantTable::factory()->create(['numero' => 5]);

        $this->post($this->pageUrl($table).'/appels', ['type' => 'addition']);

        Event::assertDispatched(ServiceCallRequested::class, function (ServiceCallRequested $event): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'appel.cree'
                && $event->broadcastOn()[0]->name === 'private-appels'
                && $payload['appel']['type'] === 'addition'
                && $payload['appel']['statut'] === 'en_attente'
                && $payload['appel']['table']['numero'] === 5;
        });
    }

    /**
     * Ne prévient pas le personnel une seconde fois tant que le premier appel attend.
     */
    public function test_duplicate_waiter_call_is_not_broadcast_again(): void
    {
        Event::fake([ServiceCallRequested::class]);
        $table = RestaurantTable::factory()->create();
        ServiceCall::factory()->for($table)->create(['type' => 'serveur']);

        $this->post($this->pageUrl($table).'/appels', ['type' => 'serveur']);

        Event::assertNotDispatched(ServiceCallRequested::class);
    }
}
