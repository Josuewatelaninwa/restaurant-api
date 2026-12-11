<?php

namespace Tests\Feature;

use App\Events\OrderCreated;
use App\Events\ServiceCallRequested;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\ServiceCall;
use App\Models\User;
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
            'nom_client' => 'Awa',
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
            'nom_client' => 'Awa',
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
            'nom_client' => 'Awa',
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

    /**
     * Affiche les logos Furaha clair et sombre, le champ du nom et des boutons + et − à la place du champ numérique.
     */
    public function test_menu_page_shows_the_furaha_logo_and_quantity_buttons(): void
    {
        $table = RestaurantTable::factory()->create();
        MenuItem::factory()->create(['nom' => 'Burger maison']);

        $response = $this->get($this->pageUrl($table));

        $response->assertOk()
            ->assertSee('brand/furaha-logo-compact-couleur-fond-clair.svg')
            ->assertSee('brand/furaha-logo-compact-couleur-fond-sombre.svg')
            ->assertSee('alt="Furaha Restaurant"', false)
            ->assertSee('Votre nom')
            ->assertSee('aria-label="Ajouter un Burger maison"', false)
            ->assertSee('aria-label="Retirer un Burger maison"', false)
            ->assertDontSee('type="number"', false)
            ->assertDontSee('#b4441c', false);
    }

    /**
     * Place « Appeler un serveur » et « Demander l'addition » juste sous le nom, avant le type de commande,
     * et garde le nom rattaché au formulaire de commande.
     */
    public function test_call_buttons_sit_right_under_the_customer_name(): void
    {
        $table = RestaurantTable::factory()->create();
        MenuItem::factory()->create(['nom' => 'Burger maison']);

        $response = $this->get($this->pageUrl($table));

        $response->assertOk()
            ->assertSeeInOrder(['Votre nom', 'Appeler un serveur', 'Demander l’addition', 'Type de commande', 'Burger maison'])
            ->assertSee('name="nom_client" form="formulaire-commande"', false)
            ->assertSee('id="formulaire-commande"', false);
    }

    /**
     * Garde les boutons d'appel quand le menu est vide, même sans champ de nom.
     */
    public function test_call_buttons_stay_available_when_the_menu_is_empty(): void
    {
        $table = RestaurantTable::factory()->create();

        $response = $this->get($this->pageUrl($table));

        $response->assertOk()
            ->assertSeeInOrder(['Appeler un serveur', 'Demander l’addition', 'Le menu n’est pas disponible pour le moment.'])
            ->assertDontSee('id="nom-client"', false);
    }

    /**
     * Enregistre une commande sur place par QR code : elle occupe la table et garde la table d'origine.
     */
    public function test_customer_on_site_order_occupies_the_table(): void
    {
        $table = RestaurantTable::factory()->create(['statut' => 'libre']);
        $menuItem = MenuItem::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 1],
            'nom_client' => 'Awa',
            'type' => 'sur_place',
        ]);

        $response->assertRedirect($this->pageUrl($table))->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame('sur_place', $order->type);
        $this->assertSame($table->id, $order->restaurant_table_id);
        $this->assertSame($table->id, $order->qr_table_id);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'occupee']);
    }

    /**
     * Enregistre une commande à emporter par QR code, à valider, avec le nom du client, sans occuper la table.
     */
    public function test_customer_takeaway_order_does_not_occupy_the_table(): void
    {
        $table = RestaurantTable::factory()->create(['statut' => 'libre']);
        $menuItem = MenuItem::factory()->create(['prix' => '4.00']);

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 2],
            'nom_client' => 'Awa',
            'type' => 'emporter',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHas('status', 'Votre commande a été envoyée. Un serveur va la confirmer avant de la transmettre en cuisine.');
        $order = Order::query()->sole();
        $this->assertSame('emporter', $order->type);
        $this->assertSame('qr', $order->origine);
        $this->assertSame('a_valider', $order->statut->value);
        $this->assertSame('Awa', $order->nom_client);
        $this->assertNull($order->user_id);
        $this->assertNull($order->restaurant_table_id);
        $this->assertSame($table->id, $order->qr_table_id);
        $this->assertSame('8.00', $order->total);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'libre']);
    }

    /**
     * Refuse un type de commande inconnu avec un message en français.
     */
    public function test_unknown_order_type_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();
        $menuItem = MenuItem::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 1],
            'nom_client' => 'Awa',
            'type' => 'livraison',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['type' => 'Le type de commande doit être « sur place » ou « à emporter ».']);
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Exige le nom du client, même si le champ ne contient que des espaces.
     */
    public function test_customer_order_without_a_name_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();
        $menuItem = MenuItem::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 1],
            'nom_client' => '   ',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['nom_client' => 'Indiquez votre nom pour que le serveur retrouve votre commande.']);
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Refuse une quantité négative.
     */
    public function test_customer_order_with_a_negative_quantity_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();
        $menuItem = MenuItem::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => -1],
            'nom_client' => 'Awa',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['quantites.'.$menuItem->id => 'Une quantité ne peut pas être négative.']);
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * Ignore les plats laissés à zéro : seules les quantités de 1 à 20 deviennent des lignes de commande.
     */
    public function test_items_left_at_zero_are_not_ordered(): void
    {
        $table = RestaurantTable::factory()->create();
        $chosenItem = MenuItem::factory()->create();
        $skippedItem = MenuItem::factory()->create();

        $this->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$chosenItem->id => 3, $skippedItem->id => 0],
            'nom_client' => 'Awa',
        ]);

        $order = Order::query()->sole();
        $this->assertSame([$chosenItem->id], $order->orderItems()->pluck('menu_item_id')->all());
    }

    /**
     * Compte les commandes à emporter passées depuis le QR code dans la limite des commandes à valider de la table.
     */
    public function test_takeaway_qr_orders_count_towards_the_table_limit(): void
    {
        $table = RestaurantTable::factory()->create();
        Order::factory()->awaitingValidation()->count(3)->create([
            'type' => 'emporter',
            'restaurant_table_id' => null,
            'qr_table_id' => $table->id,
        ]);
        $menuItem = MenuItem::factory()->create();

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 1],
            'nom_client' => 'Awa',
            'type' => 'emporter',
        ]);

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHasErrors(['quantites' => 'Vous avez déjà 3 commandes en attente de confirmation. Un serveur va passer les confirmer.']);
        $this->assertDatabaseCount('orders', 3);
    }

    /**
     * Montre au client les commandes à emporter passées depuis le QR code de sa table, pas celles d'une autre table.
     */
    public function test_menu_page_lists_takeaway_orders_placed_from_the_table(): void
    {
        $table = RestaurantTable::factory()->create();
        $takeawayOrder = Order::factory()->awaitingValidation()->create([
            'type' => 'emporter',
            'restaurant_table_id' => null,
            'qr_table_id' => $table->id,
            'nom_client' => 'Awa',
        ]);
        $otherTableOrder = Order::factory()->awaitingValidation()->create();

        $response = $this->get($this->pageUrl($table));

        $response->assertOk()
            ->assertSee('Commande n° '.$takeawayOrder->id)
            ->assertSee('À emporter · Awa')
            ->assertDontSee('Commande n° '.$otherTableOrder->id);
    }

    /**
     * Limite à dix par minute les commandes envoyées par un même appareil depuis le QR code d'une table.
     */
    public function test_customer_orders_return_429_after_10_per_minute(): void
    {
        $table = RestaurantTable::factory()->create();
        $menuItem = MenuItem::factory()->create();
        $payload = [
            'quantites' => [$menuItem->id => 1],
            'nom_client' => 'Awa',
            'type' => 'emporter',
        ];

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->post($this->pageUrl($table).'/commandes', $payload)->assertRedirect();
        }

        $response = $this->post($this->pageUrl($table).'/commandes', $payload);

        $response->assertTooManyRequests();
    }

    /**
     * Présente au serveur une commande QR à emporter comme une commande à emporter ordinaire, qu'il peut valider.
     */
    public function test_waiter_sees_and_validates_a_takeaway_qr_order(): void
    {
        $table = RestaurantTable::factory()->create(['statut' => 'libre']);
        $menuItem = MenuItem::factory()->create();
        $waiter = User::factory()->create(['role' => 'serveur']);
        $token = $waiter->createToken('test')->plainTextToken;
        $this->post($this->pageUrl($table).'/commandes', [
            'quantites' => [$menuItem->id => 1],
            'nom_client' => 'Awa',
            'type' => 'emporter',
        ]);
        $order = Order::query()->sole();

        $this->withToken($token)->getJson('/api/v1/orders?statut=a_valider')
            ->assertOk()
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.type', 'emporter')
            ->assertJsonPath('data.0.origine', 'qr')
            ->assertJsonPath('data.0.nom_client', 'Awa')
            ->assertJsonPath('data.0.table', null)
            ->assertJsonPath('data.0.serveur', null);

        $this->withToken($token)->patchJson('/api/v1/orders/'.$order->id.'/status', ['statut' => 'en_attente'])
            ->assertOk()
            ->assertJsonPath('data.statut', 'en_attente')
            ->assertJsonPath('data.serveur.id', $waiter->id);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'libre']);
    }

    /**
     * Sans JavaScript, le bouton + recharge la page avec le panier, le nom et le type conservés, sans rien enregistrer.
     */
    public function test_plus_button_without_javascript_keeps_the_cart_name_and_type(): void
    {
        config(['restaurant.currency' => 'XAF']);
        $table = RestaurantTable::factory()->create();
        $burger = MenuItem::factory()->create(['nom' => 'Burger maison', 'prix' => '12.50']);

        $response = $this->from($this->pageUrl($table))->post($this->pageUrl($table).'/panier', [
            'quantites' => [$burger->id => 1],
            'nom_client' => 'Awa',
            'type' => 'emporter',
            'ajuster' => $burger->id.':plus',
        ]);

        $response->assertRedirect($this->pageUrl($table).'#plat-'.$burger->id)
            ->assertSessionHasInput('quantites', [$burger->id => 2])
            ->assertSessionHasInput('nom_client', 'Awa')
            ->assertSessionHasInput('type', 'emporter');
        $this->assertDatabaseCount('orders', 0);

        $this->get($this->pageUrl($table))
            ->assertOk()
            ->assertSee('2 articles · 25,00 XAF')
            ->assertSee('value="Awa"', false);
    }

    /**
     * Sans JavaScript, les quantités restent entre 0 et 20 : + s'arrête à 20 et − retire le plat à 0.
     */
    public function test_cart_quantities_stay_between_0_and_20_without_javascript(): void
    {
        $table = RestaurantTable::factory()->create();
        $burger = MenuItem::factory()->create();
        $juice = MenuItem::factory()->create();
        $cart = [$burger->id => 20, $juice->id => 1];

        $this->post($this->pageUrl($table).'/panier', ['quantites' => $cart, 'ajuster' => $burger->id.':plus'])
            ->assertSessionHasInput('quantites', [$burger->id => 20, $juice->id => 1]);

        $this->post($this->pageUrl($table).'/panier', ['quantites' => $cart, 'ajuster' => $juice->id.':moins'])
            ->assertSessionHasInput('quantites', [$burger->id => 20]);
    }

    /**
     * Limite les mises à jour du panier à 60 par minute et par appareil, plus largement que les envois.
     */
    public function test_cart_updates_return_429_after_60_per_minute(): void
    {
        $table = RestaurantTable::factory()->create();

        for ($attempt = 1; $attempt <= 60; $attempt++) {
            $this->post($this->pageUrl($table).'/panier')->assertRedirect();
        }

        $this->post($this->pageUrl($table).'/panier')->assertTooManyRequests();
    }
}
