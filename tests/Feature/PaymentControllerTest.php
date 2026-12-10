<?php

namespace Tests\Feature;

use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fournit les rôles qui peuvent encaisser une commande.
     *
     * @return array<string, array{string}>
     */
    public static function cashierRoles(): array
    {
        return [
            'caissier' => ['caissier'],
            'administrateur' => ['admin'],
        ];
    }

    /**
     * Fournit les rôles qui ne peuvent pas encaisser une commande.
     *
     * @return array<string, array{string}>
     */
    public static function unauthorizedRoles(): array
    {
        return [
            'serveur' => ['serveur'],
            'cuisinier' => ['cuisinier'],
        ];
    }

    /**
     * Fournit les statuts de commande qui ne permettent pas un encaissement.
     *
     * @return array<string, array{string}>
     */
    public static function unpayableStatuses(): array
    {
        return [
            'en attente' => ['en_attente'],
            'en préparation' => ['en_preparation'],
            'prête' => ['prete'],
            'annulée' => ['annulee'],
        ];
    }

    /**
     * Fournit les montants qui ne sont pas strictement positifs.
     *
     * @return array<string, array{string}>
     */
    public static function nonPositiveAmounts(): array
    {
        return [
            'zéro' => ['0.00'],
            'négatif' => ['-0.01'],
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
     * Retourne 401 pour un encaissement sans token et sans redirection HTML.
     */
    public function test_payment_creation_returns_json_401_without_a_token(): void
    {
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->post('/api/v1/orders/'.$order->id.'/payments', [
            'mode' => 'carte',
            'montant' => '10.00',
        ]);

        $response->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    /**
     * Autorise les rôles caissier et administrateur à enregistrer un paiement complet.
     */
    #[DataProvider('cashierRoles')]
    public function test_cashier_and_admin_can_record_a_full_payment(string $role): void
    {
        $cashier = User::factory()->create(['role' => $role]);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '10.00'],
        );

        $response->assertCreated()
            ->assertJsonPath('data.order_id', $order->id)
            ->assertJsonPath('data.montant', 10)
            ->assertJsonPath('data.mode', 'carte')
            ->assertJsonPath('data.caissier.id', $cashier->id)
            ->assertJsonMissingPath('data.rendu');
        $this->assertDatabaseHas('payments', [
            'id' => $response->json('data.id'),
            'order_id' => $order->id,
            'caissier_id' => $cashier->id,
            'montant' => '10.00',
            'mode' => 'carte',
        ]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'statut' => 'payee']);
    }

    /**
     * Refuse l'encaissement aux rôles serveur et cuisinier.
     */
    #[DataProvider('unauthorizedRoles')]
    public function test_server_and_cook_cannot_record_a_payment(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($user))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '10.00'],
        );

        $response->assertForbidden()->assertJsonPath('message', 'Accès interdit.');
        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * Garde une table occupée tant qu'une autre commande active y est associée.
     */
    public function test_full_payment_marks_order_paid_and_releases_table_after_last_active_order(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $table = RestaurantTable::factory()->create(['statut' => 'occupee']);
        $firstOrder = Order::factory()->create([
            'restaurant_table_id' => $table->id,
            'statut' => 'servie',
            'total' => '10.00',
        ]);
        $secondOrder = Order::factory()->create([
            'restaurant_table_id' => $table->id,
            'statut' => 'servie',
            'total' => '5.00',
        ]);
        $token = $this->tokenFor($cashier);

        $firstPayment = $this->withToken($token)->postJson(
            '/api/v1/orders/'.$firstOrder->id.'/payments',
            ['mode' => 'carte', 'montant' => '10.00'],
        );
        $firstPayment->assertCreated()
            ->assertJsonPath('data.order_id', $firstOrder->id);
        $this->assertDatabaseHas('orders', ['id' => $firstOrder->id, 'statut' => 'payee']);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'occupee']);

        $secondPayment = $this->withToken($token)->postJson(
            '/api/v1/orders/'.$secondOrder->id.'/payments',
            ['mode' => 'especes', 'montant' => '5.00'],
        );
        $secondPayment->assertCreated();
        $this->assertDatabaseHas('orders', ['id' => $secondOrder->id, 'statut' => 'payee']);
        $this->assertDatabaseHas('restaurant_tables', ['id' => $table->id, 'statut' => 'libre']);
    }

    /**
     * Accepte un paiement partiel en espèces puis solde la commande par carte.
     */
    public function test_partial_cash_and_card_payments_complete_the_order_and_return_change(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);
        $token = $this->tokenFor($cashier);

        $cashPayment = $this->withToken($token)->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'especes', 'montant' => '3.10', 'montant_recu' => '5.00'],
        );

        $cashPayment->assertCreated()
            ->assertJsonPath('data.montant', 3.1)
            ->assertJsonPath('data.rendu', 1.9);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'statut' => 'servie']);
        $this->assertNull(Payment::query()->findOrFail($cashPayment->json('data.id'))->getAttribute('rendu'));

        $cardPayment = $this->withToken($token)->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '6.90'],
        );

        $cardPayment->assertCreated()->assertJsonMissingPath('data.rendu');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'statut' => 'payee']);
        $this->assertDatabaseCount('payments', 2);
    }

    /**
     * Enregistre le montant reçu en espèces pour imprimer la monnaie rendue, et rien pour la carte.
     */
    public function test_cash_payment_stores_the_amount_received_for_the_receipt(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);
        $token = $this->tokenFor($cashier);

        $cashPaymentId = $this->withToken($token)->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'especes', 'montant' => '4.00', 'montant_recu' => '5.00'],
        )->assertCreated()->json('data.id');
        $cardPaymentId = $this->withToken($token)->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '6.00'],
        )->assertCreated()->json('data.id');

        $this->assertSame('5.00', Payment::query()->findOrFail($cashPaymentId)->montant_recu);
        $this->assertNull(Payment::query()->findOrFail($cardPaymentId)->montant_recu);
    }

    /**
     * Solde exactement un total de 0,30 avec trois paiements de 0,10.
     */
    public function test_three_ten_cent_payments_settle_a_thirty_cent_order_exactly(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '0.30']);
        $token = $this->tokenFor($cashier);

        foreach (range(1, 3) as $paymentNumber) {
            $response = $this->withToken($token)->postJson(
                '/api/v1/orders/'.$order->id.'/payments',
                ['mode' => 'carte', 'montant' => '0.10'],
            );

            $response->assertCreated();
            $this->assertDatabaseHas('orders', [
                'id' => $order->id,
                'statut' => $paymentNumber === 3 ? 'payee' : 'servie',
            ]);
        }

        $this->assertDatabaseCount('payments', 3);
    }

    /**
     * Refuse les paiements lorsque le statut de la commande n'est pas servie.
     */
    #[DataProvider('unpayableStatuses')]
    public function test_payment_returns_409_when_order_is_not_served(string $status): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => $status, 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '1.00'],
        );

        $response->assertStatus(409)
            ->assertJsonPath(
                'message',
                "Le paiement est impossible : la commande doit être servie, son statut actuel est « {$status} ».",
            );
        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * Refuse un nouvel encaissement lorsque la commande est déjà payée.
     */
    public function test_payment_returns_409_when_order_is_already_paid(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'payee', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '1.00'],
        );

        $response->assertStatus(409)
            ->assertJsonPath(
                'message',
                'Le paiement est impossible : la commande doit être servie, son statut actuel est « payee ».',
            );
        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * Refuse un paiement supérieur au reste dû sans créer de ligne.
     */
    public function test_payment_returns_422_when_amount_exceeds_remaining_balance(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);
        Payment::factory()->for($order)->create(['montant' => '6.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '4.01'],
        );

        $response->assertUnprocessable()
            ->assertJsonPath('errors.montant.0', 'Le montant dépasse le reste à payer de 4.00.');
        $this->assertDatabaseCount('payments', 1);
    }

    /**
     * Refuse tout montant nul ou négatif avec une erreur de validation.
     */
    #[DataProvider('nonPositiveAmounts')]
    public function test_payment_returns_422_for_zero_or_negative_amount(string $amount): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => $amount],
        );

        $response->assertUnprocessable()->assertJsonValidationErrors(['montant']);
        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * Refuse un mode de paiement qui ne fait pas partie des modes autorisés.
     */
    public function test_payment_returns_422_for_an_invalid_mode(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'cheque', 'montant' => '1.00'],
        );

        $response->assertUnprocessable()
            ->assertJsonPath('errors.mode.0', 'Le mode doit être espèces, carte ou paiement mobile.');
    }

    /**
     * Refuse un montant comportant plus de deux décimales.
     */
    public function test_payment_returns_422_for_more_than_two_decimal_places(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '1.001'],
        );

        $response->assertUnprocessable()
            ->assertJsonPath('errors.montant.0', 'Le montant ne peut pas comporter plus de deux décimales.');
    }

    /**
     * Refuse un montant supérieur au plafond d'un paiement.
     */
    public function test_payment_returns_422_for_an_amount_above_the_maximum(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '99999999.99']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '100000000.00'],
        );

        $response->assertUnprocessable()
            ->assertJsonPath('errors.montant.0', 'Le montant ne peut pas dépasser 99 999 999,99.');
    }

    /**
     * Refuse un montant reçu en espèces inférieur au paiement.
     */
    public function test_cash_payment_returns_422_when_received_amount_is_insufficient(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'especes', 'montant' => '1.00', 'montant_recu' => '0.99'],
        );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'errors.montant_recu.0',
                'Le montant reçu doit être supérieur ou égal au montant du paiement.',
            );
        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * Refuse le montant reçu si le mode n'est pas espèces.
     */
    public function test_payment_returns_422_when_received_amount_is_used_with_another_mode(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '1.00', 'montant_recu' => '5.00'],
        );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'errors.montant_recu.0',
                'Le montant reçu est autorisé uniquement pour un paiement en espèces.',
            );
        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * Filtre les paiements par mode, commande, caissier et dates, puis vérifie le tri.
     */
    public function test_payment_index_applies_filters_and_sorts_results(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $otherCashier = User::factory()->create(['role' => 'caissier']);
        $firstOrder = Order::factory()->create();
        $secondOrder = Order::factory()->create();

        $cashPayment = Payment::factory()->for($firstOrder)->for($cashier, 'caissier')->create([
            'montant' => '5.00',
            'mode' => 'especes',
            'paid_at' => '2025-02-01 10:00:00',
        ]);
        Payment::factory()->for($firstOrder)->for($cashier, 'caissier')->create([
            'montant' => '10.00',
            'mode' => 'carte',
            'paid_at' => '2025-02-02 10:00:00',
        ]);
        $newestPayment = Payment::factory()->for($secondOrder)->for($otherCashier, 'caissier')->create([
            'montant' => '15.00',
            'mode' => 'mobile_money',
            'paid_at' => '2025-02-03 10:00:00',
        ]);
        $token = $this->tokenFor($cashier);

        $modeResponse = $this->withToken($token)->getJson('/api/v1/payments?mode=especes');
        $orderResponse = $this->withToken($token)->getJson('/api/v1/payments?order_id='.$firstOrder->id);
        $cashierResponse = $this->withToken($token)->getJson('/api/v1/payments?caissier_id='.$otherCashier->id);
        $dateResponse = $this->withToken($token)->getJson('/api/v1/payments?date=2025-02-02');
        $rangeResponse = $this->withToken($token)->getJson(
            '/api/v1/payments?date_from=2025-02-01&date_to=2025-02-02',
        );
        $sortResponse = $this->withToken($token)->getJson('/api/v1/payments?sort=montant&direction=desc');

        $modeResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cashPayment->id);
        $orderResponse->assertOk()->assertJsonCount(2, 'data');
        $cashierResponse->assertOk()
            ->assertJsonPath('data.0.id', $newestPayment->id)
            ->assertJsonPath('data.0.caissier.id', $otherCashier->id);
        $dateResponse->assertOk()->assertJsonPath('data.0.mode', 'carte');
        $rangeResponse->assertOk()->assertJsonCount(2, 'data');
        $sortResponse->assertOk()->assertJsonPath('data.0.id', $newestPayment->id);
    }

    /**
     * Retourne les paiements demandés par identifiant avec la ressource et le caissier.
     */
    public function test_cashier_can_show_a_payment(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $payment = Payment::factory()->for($cashier, 'caissier')->create(['montant' => '12.30']);

        $response = $this->withToken($this->tokenFor($cashier))->getJson('/api/v1/payments/'.$payment->id);

        $response->assertOk()
            ->assertJsonPath('data.id', $payment->id)
            ->assertJsonPath('data.order_id', $payment->order_id)
            ->assertJsonPath('data.montant', 12.3)
            ->assertJsonPath('data.caissier.id', $cashier->id);
    }

    /**
     * Limite la pagination des paiements à 100 et conserve les pages Laravel.
     */
    public function test_payment_index_caps_per_page_at_100(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create();
        Payment::factory()
            ->count(105)
            ->for($order)
            ->for($cashier, 'caissier')
            ->create(['paid_at' => '2025-04-01 10:00:00']);
        $token = $this->tokenFor($cashier);

        $firstPage = $this->withToken($token)->getJson('/api/v1/payments?per_page=500');
        $secondPage = $this->withToken($token)->getJson('/api/v1/payments?per_page=5&page=2');

        $firstPage->assertOk()
            ->assertJsonCount(100, 'data')
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.total', 105);
        $secondPage->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.current_page', 2);
    }

    /**
     * Refuse un tri de paiement qui ne figure pas dans la liste blanche.
     */
    public function test_payment_index_rejects_an_unapproved_sort_column(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);

        $response = $this->withToken($this->tokenFor($cashier))->getJson('/api/v1/payments?sort=mode');

        $response->assertUnprocessable()
            ->assertJsonPath('errors.sort.0', 'Le tri demandé est invalide.');
    }

    /**
     * Groupe les totaux de la période par mode et inclut les modes sans paiement.
     */
    public function test_payment_summary_returns_exact_totals_by_mode_for_a_date_range(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create();
        Payment::factory()->for($order)->for($cashier, 'caissier')->create([
            'montant' => '0.10',
            'mode' => 'especes',
            'paid_at' => '2025-05-01 10:00:00',
        ]);
        Payment::factory()->for($order)->for($cashier, 'caissier')->create([
            'montant' => '0.20',
            'mode' => 'especes',
            'paid_at' => '2025-05-02 10:00:00',
        ]);
        Payment::factory()->for($order)->for($cashier, 'caissier')->create([
            'montant' => '0.50',
            'mode' => 'carte',
            'paid_at' => '2025-05-02 12:00:00',
        ]);
        Payment::factory()->for($order)->for($cashier, 'caissier')->create([
            'montant' => '0.25',
            'mode' => 'mobile_money',
            'paid_at' => '2025-05-04 10:00:00',
        ]);

        $response = $this->withToken($this->tokenFor($cashier))->getJson(
            '/api/v1/payments/summary?date_from=2025-05-01&date_to=2025-05-03',
        );

        $response->assertOk()
            ->assertJsonPath('data.date_from', '2025-05-01')
            ->assertJsonPath('data.date_to', '2025-05-03')
            ->assertJsonPath('data.total_encaisse', 0.8)
            ->assertJsonPath('data.nombre_paiements', 3)
            ->assertJsonPath('data.par_mode.especes.montant', 0.3)
            ->assertJsonPath('data.par_mode.especes.nombre_paiements', 2)
            ->assertJsonPath('data.par_mode.carte.montant', 0.5)
            ->assertJsonPath('data.par_mode.carte.nombre_paiements', 1)
            ->assertJsonPath('data.par_mode.mobile_money.montant', 0)
            ->assertJsonPath('data.par_mode.mobile_money.nombre_paiements', 0);
    }

    /**
     * Retourne zéro pour les trois modes lorsqu'une période ne contient aucun paiement.
     */
    public function test_payment_summary_returns_zero_for_every_mode_on_an_empty_day(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);

        $response = $this->withToken($this->tokenFor($cashier))->getJson(
            '/api/v1/payments/summary?date_from=2025-05-10&date_to=2025-05-10',
        );

        $response->assertOk()
            ->assertJsonPath('data.total_encaisse', 0)
            ->assertJsonPath('data.nombre_paiements', 0)
            ->assertJsonPath('data.par_mode.especes.montant', 0)
            ->assertJsonPath('data.par_mode.especes.nombre_paiements', 0)
            ->assertJsonPath('data.par_mode.carte.montant', 0)
            ->assertJsonPath('data.par_mode.carte.nombre_paiements', 0)
            ->assertJsonPath('data.par_mode.mobile_money.montant', 0)
            ->assertJsonPath('data.par_mode.mobile_money.nombre_paiements', 0);
    }

    /**
     * Utilise la date du jour par défaut pour le résumé des paiements.
     */
    public function test_payment_summary_defaults_to_today(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create();
        Payment::factory()->for($order)->for($cashier, 'caissier')->create([
            'montant' => '4.25',
            'mode' => 'carte',
            'paid_at' => now(),
        ]);
        $today = now()->toDateString();

        $response = $this->withToken($this->tokenFor($cashier))->getJson('/api/v1/payments/summary');

        $response->assertOk()
            ->assertJsonPath('data.date_from', $today)
            ->assertJsonPath('data.date_to', $today)
            ->assertJsonPath('data.total_encaisse', 4.25)
            ->assertJsonPath('data.nombre_paiements', 1);
    }

    /**
     * Expose le montant déjà payé et le reste à payer dans la ressource de commande.
     */
    public function test_order_resource_returns_paid_and_remaining_amounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);
        Payment::factory()->for($order)->for($cashier, 'caissier')->create([
            'montant' => '3.10',
            'mode' => 'especes',
        ]);

        $response = $this->withToken($this->tokenFor($admin))->getJson('/api/v1/orders/'.$order->id);

        $response->assertOk()
            ->assertJsonPath('data.montant_paye', 3.1)
            ->assertJsonPath('data.reste_a_payer', 6.9)
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.caissier.id', $cashier->id);
    }

    /**
     * Vérifie qu'aucune route de paiement ne permet de modifier ou supprimer un paiement.
     */
    public function test_payment_routes_do_not_allow_updates_or_deletions(): void
    {
        $paymentRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => in_array(
                $route->uri(),
                [
                    'api/v1/orders/{order}/payments',
                    'api/v1/payments',
                    'api/v1/payments/summary',
                    'api/v1/payments/{payment}',
                ],
                true,
            ));

        $this->assertCount(4, $paymentRoutes);

        foreach ($paymentRoutes as $route) {
            $this->assertSame([], array_intersect(['PUT', 'PATCH', 'DELETE'], $route->methods()));
        }
    }

    /**
     * Diffuse le passage de la commande de « servie » à « payée » quand le dernier paiement est enregistré.
     */
    public function test_full_payment_broadcasts_the_paid_status(): void
    {
        Event::fake([OrderStatusChanged::class]);
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie', 'total' => '10.00']);

        $response = $this->withToken($this->tokenFor($cashier))->postJson(
            '/api/v1/orders/'.$order->id.'/payments',
            ['mode' => 'carte', 'montant' => '10.00'],
        );

        $response->assertCreated();
        Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $event) use ($order): bool {
            $payload = $event->broadcastWith();

            return $payload['commande']['id'] === $order->id
                && $payload['commande']['statut'] === 'payee'
                && $payload['ancien_statut'] === 'servie';
        });
    }
}
