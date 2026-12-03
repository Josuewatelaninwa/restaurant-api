<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StatsControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fournit les rôles qui ne peuvent pas consulter les statistiques.
     *
     * @return array<string, array{string}>
     */
    public static function unauthorizedRoles(): array
    {
        return [
            'serveur' => ['serveur'],
            'cuisinier' => ['cuisinier'],
            'caissier' => ['caissier'],
        ];
    }

    /**
     * Fournit les limites de classement en dehors de l'intervalle autorisé.
     *
     * @return array<string, array{int}>
     */
    public static function invalidLimits(): array
    {
        return [
            'inférieure à un' => [0],
            'supérieure à cinquante' => [51],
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
     * Retourne 401 pour un accès aux statistiques sans token.
     */
    public function test_stats_return_401_without_a_token(): void
    {
        $response = $this->getJson('/api/v1/stats/summary');

        $response->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    /**
     * Refuse l'accès aux statistiques aux rôles non administrateurs.
     */
    #[DataProvider('unauthorizedRoles')]
    public function test_stats_return_403_for_non_admin_roles(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $response = $this->withToken($this->tokenFor($user))->getJson('/api/v1/stats/summary');

        $response->assertForbidden()
            ->assertJsonPath('message', 'Accès interdit.');
    }

    /**
     * Autorise l'administrateur à consulter le tableau de bord.
     */
    public function test_admin_can_view_the_stats_summary(): void
    {
        config(['app.timezone' => 'Europe/Paris']);
        $this->travelTo(CarbonImmutable::parse('2026-04-10 23:30:00', 'Europe/Paris'));
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson('/api/v1/stats/summary');

        $response->assertOk()
            ->assertJsonPath('data.date_from', '2026-04-10')
            ->assertJsonPath('data.date_to', '2026-04-10')
            ->assertJsonStructure(['data' => ['chiffre_affaires']]);
    }

    /**
     * Refuse une date de fin antérieure à la date de début avec un message français.
     */
    public function test_stats_return_422_when_date_to_precedes_date_from(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/summary?date_from=2026-04-11&date_to=2026-04-10',
        );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'errors.date_to.0',
                'La date de fin doit être postérieure ou égale à la date de début.',
            );
    }

    /**
     * Refuse une période contenant plus de 366 jours.
     */
    public function test_stats_return_422_when_period_exceeds_366_days(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/summary?date_from=2026-01-01&date_to=2027-01-02',
        );

        $response->assertUnprocessable()
            ->assertJsonPath('errors.date_to.0', 'La période ne peut pas dépasser 366 jours.');
    }

    /**
     * Refuse une date qui ne respecte pas le format ISO attendu.
     */
    public function test_stats_return_422_when_date_format_is_invalid(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/summary?date_from=10-04-2026',
        );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'errors.date_from.0',
                'La date de début doit respecter le format AAAA-MM-JJ.',
            );
    }

    /**
     * Refuse une limite de classement hors de l'intervalle autorisé.
     */
    #[DataProvider('invalidLimits')]
    public function test_top_items_returns_422_for_invalid_limits(int $limit): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/top-items?limit='.$limit,
        );

        $response->assertUnprocessable();
        $response->assertJsonPath(
            'errors.limit.0',
            $limit < 1
                ? 'La limite doit être au moins égale à 1.'
                : 'La limite ne peut pas dépasser 50.',
        );
    }

    /**
     * Calcule les indicateurs sur les paiements et commandes de la période.
     */
    public function test_summary_aggregates_period_revenue_orders_statuses_and_tables(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $firstPaidOrder = Order::factory()->create([
            'type' => 'sur_place',
            'statut' => 'payee',
            'total' => '10.00',
            'created_at' => '2026-04-10 09:00:00',
        ]);
        $secondPaidOrder = Order::factory()->create([
            'type' => 'emporter',
            'statut' => 'payee',
            'total' => '20.00',
            'created_at' => '2026-04-10 10:00:00',
        ]);
        $cancelledOrder = Order::factory()->create([
            'type' => 'emporter',
            'statut' => 'annulee',
            'created_at' => '2026-04-10 11:00:00',
        ]);
        Order::factory()->create([
            'type' => 'sur_place',
            'statut' => 'en_attente',
            'created_at' => '2026-04-10 11:30:00',
        ]);
        $outsidePeriodOrder = Order::factory()->create([
            'statut' => 'payee',
            'created_at' => '2026-04-09 10:00:00',
        ]);
        Payment::factory()->for($firstPaidOrder)->create([
            'montant' => '10.00',
            'paid_at' => '2026-04-10 09:30:00',
        ]);
        Payment::factory()->for($secondPaidOrder)->create([
            'montant' => '20.00',
            'paid_at' => '2026-04-10 10:30:00',
        ]);
        Payment::factory()->for($outsidePeriodOrder)->create([
            'montant' => '900.00',
            'paid_at' => '2026-04-09 10:30:00',
        ]);
        RestaurantTable::factory()->count(2)->create(['statut' => 'occupee']);
        RestaurantTable::factory()->create(['statut' => 'libre']);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/summary?date_from=2026-04-10&date_to=2026-04-10',
        );

        $response->assertOk()
            ->assertJsonPath('data.date_from', '2026-04-10')
            ->assertJsonPath('data.date_to', '2026-04-10')
            ->assertJsonPath('data.chiffre_affaires', 30)
            ->assertJsonPath('data.nombre_commandes', 3)
            ->assertJsonPath('data.panier_moyen', 15)
            ->assertJsonPath('data.commandes_par_statut.payee', 2)
            ->assertJsonPath('data.commandes_par_statut.annulee', 1)
            ->assertJsonPath('data.commandes_par_statut.en_attente', 1)
            ->assertJsonPath('data.commandes_par_statut.en_preparation', 0)
            ->assertJsonPath('data.commandes_par_statut.prete', 0)
            ->assertJsonPath('data.commandes_par_statut.servie', 0)
            ->assertJsonPath('data.commandes_par_type.sur_place', 2)
            ->assertJsonPath('data.commandes_par_type.emporter', 2)
            ->assertJsonPath('data.taux_annulation', 25)
            ->assertJsonPath('data.tables_occupees', 2)
            ->assertJsonPath('data.nombre_tables', 3);
    }

    /**
     * Calcule les variations positives, négatives ou nulles si la période précédente est vide.
     */
    public function test_summary_calculates_positive_variations(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->createPaidOrders('2026-04-09', 2, '50.00');
        $this->createPaidOrders('2026-04-10', 3, '50.00');

        $positiveResponse = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/summary?date_from=2026-04-10&date_to=2026-04-10',
        );

        $positiveResponse->assertOk()
            ->assertJsonPath('data.variation.chiffre_affaires', 50)
            ->assertJsonPath('data.variation.nombre_commandes', 50);
    }

    /**
     * Calcule une variation négative sur le chiffre d'affaires et les commandes.
     */
    public function test_summary_calculates_negative_variations(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->createPaidOrders('2026-04-09', 2, '50.00');
        $this->createPaidOrders('2026-04-10', 1, '50.00');

        $negativeResponse = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/summary?date_from=2026-04-10&date_to=2026-04-10',
        );

        $negativeResponse->assertOk()
            ->assertJsonPath('data.variation.chiffre_affaires', -50)
            ->assertJsonPath('data.variation.nombre_commandes', -50);
    }

    /**
     * Retourne null pour les variations si la période précédente ne contient aucune donnée.
     */
    public function test_summary_returns_null_variations_when_previous_period_is_zero(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->createPaidOrders('2026-04-10', 1, '10.00');

        $nullResponse = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/summary?date_from=2026-04-10&date_to=2026-04-10',
        );

        $nullResponse->assertOk()
            ->assertJsonPath('data.variation.chiffre_affaires', null)
            ->assertJsonPath('data.variation.nombre_commandes', null);
    }

    /**
     * Retourne les ventes des jours sans activité à zéro et respecte le fuseau local.
     */
    public function test_sales_by_day_returns_zero_days_and_uses_the_application_timezone(): void
    {
        config(['app.timezone' => 'Europe/Paris']);
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'Europe/Paris'));
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->create([
            'created_at' => CarbonImmutable::parse('2026-06-15 23:30:00', 'Europe/Paris'),
        ]);
        Payment::factory()->for($order)->create([
            'montant' => '12.34',
            'paid_at' => CarbonImmutable::parse('2026-06-15 23:30:00', 'Europe/Paris'),
        ]);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/sales-by-day?date_from=2026-06-15&date_to=2026-06-17',
        );

        $response->assertOk()
            ->assertJsonPath('data.date_from', '2026-06-15')
            ->assertJsonPath('data.date_to', '2026-06-17')
            ->assertJsonCount(3, 'data.ventes')
            ->assertJsonPath('data.ventes.0.date', '2026-06-15')
            ->assertJsonPath('data.ventes.0.chiffre_affaires', 12.34)
            ->assertJsonPath('data.ventes.0.nombre_commandes', 1)
            ->assertJsonPath('data.ventes.1.chiffre_affaires', 0)
            ->assertJsonPath('data.ventes.1.nombre_commandes', 0)
            ->assertJsonPath('data.ventes.2.chiffre_affaires', 0);
    }

    /**
     * Retourne les 24 heures et identifie l'heure de pointe des commandes créées.
     */
    public function test_sales_by_hour_returns_all_hours_and_the_peak_hour(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $firstOrder = Order::factory()->create(['created_at' => '2026-04-10 08:15:00']);
        Order::factory()->create(['created_at' => '2026-04-10 08:45:00', 'statut' => 'annulee']);
        Order::factory()->create(['created_at' => '2026-04-10 09:10:00']);
        Payment::factory()->for($firstOrder)->create([
            'montant' => '2.50',
            'paid_at' => '2026-04-10 13:15:00',
        ]);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/sales-by-hour?date_from=2026-04-10&date_to=2026-04-10',
        );

        $response->assertOk()
            ->assertJsonCount(24, 'data.ventes_par_heure')
            ->assertJsonPath('data.ventes_par_heure.8.nombre_commandes', 2)
            ->assertJsonPath('data.ventes_par_heure.9.nombre_commandes', 1)
            ->assertJsonPath('data.ventes_par_heure.13.chiffre_affaires', 2.5);
    }

    /**
     * Classe les plats par quantité, applique la limite et exclut les commandes annulées.
     */
    public function test_top_items_ranks_sold_quantities_and_excludes_cancelled_orders(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $burger = MenuItem::factory()->create(['nom' => 'Burger', 'prix' => '3.25']);
        $fries = MenuItem::factory()->create(['nom' => 'Frites', 'prix' => '2.00']);
        $activeOrder = Order::factory()->create(['created_at' => '2026-04-10 10:00:00']);
        $cancelledOrder = Order::factory()->create([
            'statut' => 'annulee',
            'created_at' => '2026-04-10 11:00:00',
        ]);
        OrderItem::factory()->create([
            'order_id' => $activeOrder->id,
            'menu_item_id' => $burger->id,
            'quantite' => 5,
            'prix_unitaire' => '3.25',
        ]);
        OrderItem::factory()->create([
            'order_id' => $activeOrder->id,
            'menu_item_id' => $fries->id,
            'quantite' => 4,
            'prix_unitaire' => '2.00',
        ]);
        OrderItem::factory()->create([
            'order_id' => $cancelledOrder->id,
            'menu_item_id' => $burger->id,
            'quantite' => 100,
            'prix_unitaire' => '3.25',
        ]);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/top-items?date_from=2026-04-10&date_to=2026-04-10&limit=1',
        );

        $response->assertOk()
            ->assertJsonPath('data.plats.0.menu_item_id', $burger->id)
            ->assertJsonPath('data.plats.0.nom', 'Burger')
            ->assertJsonPath('data.plats.0.quantite_totale', 5)
            ->assertJsonPath('data.plats.0.chiffre_affaires', 16.25)
            ->assertJsonCount(1, 'data.plats');
    }

    /**
     * Limite à dix le classement des plats lorsque limit n'est pas fourni.
     */
    public function test_top_items_defaults_to_ten_results(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);

        for ($index = 0; $index < 11; $index++) {
            $menuItem = MenuItem::factory()->create();
            $order = Order::factory()->create(['created_at' => '2026-04-10 10:00:00']);
            OrderItem::factory()->create([
                'order_id' => $order->id,
                'menu_item_id' => $menuItem->id,
                'quantite' => 1,
                'prix_unitaire' => '1.00',
            ]);
        }

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/top-items?date_from=2026-04-10&date_to=2026-04-10',
        );

        $response->assertOk()
            ->assertJsonCount(10, 'data.plats');
    }

    /**
     * Calcule les durées moyennes en minutes et ignore les horodatages incomplets.
     */
    public function test_kitchen_returns_exact_average_durations_and_ignores_missing_timestamps(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        Order::factory()->create([
            'created_at' => '2026-04-10 10:00:00',
            'preparation_started_at' => '2026-04-10 10:05:00',
            'ready_at' => '2026-04-10 10:15:00',
            'served_at' => '2026-04-10 10:20:00',
        ]);
        Order::factory()->create([
            'created_at' => '2026-04-10 11:00:00',
            'preparation_started_at' => '2026-04-10 11:10:00',
            'ready_at' => '2026-04-10 11:30:00',
            'served_at' => '2026-04-10 11:40:00',
        ]);
        Order::factory()->create([
            'created_at' => '2026-04-10 11:50:00',
            'preparation_started_at' => null,
            'ready_at' => null,
            'served_at' => null,
        ]);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/kitchen?date_from=2026-04-10&date_to=2026-04-10',
        );

        $response->assertOk()
            ->assertJsonPath('data.temps_moyen_attente_minutes', 7.5)
            ->assertJsonPath('data.nombre_commandes_attente', 2)
            ->assertJsonPath('data.temps_moyen_preparation_minutes', 15)
            ->assertJsonPath('data.nombre_commandes_preparation', 2)
            ->assertJsonPath('data.temps_moyen_service_minutes', 7.5)
            ->assertJsonPath('data.nombre_commandes_service', 2);
    }

    /**
     * Retourne null pour les moyennes de cuisine sans horodatages exploitables.
     */
    public function test_kitchen_returns_null_averages_without_timestamps(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson('/api/v1/stats/kitchen');

        $response->assertOk()
            ->assertJsonPath('data.temps_moyen_attente_minutes', null)
            ->assertJsonPath('data.nombre_commandes_attente', 0)
            ->assertJsonPath('data.temps_moyen_preparation_minutes', null)
            ->assertJsonPath('data.nombre_commandes_preparation', 0)
            ->assertJsonPath('data.temps_moyen_service_minutes', null)
            ->assertJsonPath('data.nombre_commandes_service', 0);
    }

    /**
     * Retourne les totaux serveur en distinguant les commandes annulées.
     */
    public function test_servers_returns_order_counts_and_amounts_sorted_by_amount_then_count(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $firstServer = User::factory()->create(['role' => 'serveur', 'name' => 'Serveur A']);
        $secondServer = User::factory()->create(['role' => 'serveur', 'name' => 'Serveur B']);
        $thirdServer = User::factory()->create(['role' => 'serveur', 'name' => 'Serveur C']);
        Order::factory()->for($firstServer)->create([
            'total' => '20.00',
            'created_at' => '2026-04-10 10:00:00',
        ]);
        Order::factory()->for($firstServer)->create([
            'total' => '12.50',
            'created_at' => '2026-04-10 10:30:00',
        ]);
        Order::factory()->for($firstServer)->create([
            'statut' => 'annulee',
            'total' => '900.00',
            'created_at' => '2026-04-10 11:00:00',
        ]);
        Order::factory()->for($secondServer)->create([
            'total' => '40.00',
            'created_at' => '2026-04-10 11:15:00',
        ]);
        Order::factory()->for($thirdServer)->create([
            'total' => '32.50',
            'created_at' => '2026-04-10 11:30:00',
        ]);

        Order::factory()->for($thirdServer)->create([
            'statut' => 'annulee',
            'total' => '500.00',
            'created_at' => '2026-04-10 11:45:00',
        ]);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/servers?date_from=2026-04-10&date_to=2026-04-10',
        );

        $response->assertOk()
            ->assertJsonPath('data.serveurs.0.serveur_id', $secondServer->id)
            ->assertJsonPath('data.serveurs.0.nom', 'Serveur B')
            ->assertJsonPath('data.serveurs.0.nombre_commandes', 1)
            ->assertJsonPath('data.serveurs.0.nombre_annulees', 0)
            ->assertJsonPath('data.serveurs.0.montant_total', 40)
            ->assertJsonPath('data.serveurs.1.serveur_id', $firstServer->id)
            ->assertJsonPath('data.serveurs.1.nom', 'Serveur A')
            ->assertJsonPath('data.serveurs.1.nombre_commandes', 2)
            ->assertJsonPath('data.serveurs.1.nombre_annulees', 1)
            ->assertJsonPath('data.serveurs.1.montant_total', 32.5)
            ->assertJsonPath('data.serveurs.2.serveur_id', $thirdServer->id)
            ->assertJsonPath('data.serveurs.2.nombre_commandes', 1)
            ->assertJsonPath('data.serveurs.2.nombre_annulees', 1)
            ->assertJsonPath('data.serveurs.2.montant_total', 32.5)
            ->assertJsonMissingPath('data.serveurs.0.total_commandes');
    }

    /**
     * Additionne trois paiements de dix centimes sans erreur de précision flottante.
     */
    public function test_summary_keeps_three_ten_cent_payments_exactly_at_thirty_cents(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-04-10 12:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->create([
            'statut' => 'payee',
            'total' => '0.30',
            'created_at' => '2026-04-10 10:00:00',
        ]);

        foreach (['10:01:00', '10:02:00', '10:03:00'] as $time) {
            Payment::factory()->for($order)->create([
                'montant' => '0.10',
                'paid_at' => '2026-04-10 '.$time,
            ]);
        }

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/stats/summary?date_from=2026-04-10&date_to=2026-04-10',
        );

        $response->assertOk()
            ->assertJsonPath('data.chiffre_affaires', 0.3)
            ->assertJsonPath('data.panier_moyen', 0.3);
    }

    /**
     * Crée des commandes payées pour les scénarios de variation.
     */
    private function createPaidOrders(string $date, int $count, string $amount): void
    {
        for ($index = 0; $index < $count; $index++) {
            $order = Order::factory()->create([
                'statut' => 'payee',
                'total' => $amount,
                'created_at' => $date.' 10:00:00',
            ]);
            Payment::factory()->for($order)->create([
                'montant' => $amount,
                'paid_at' => $date.' 10:30:00',
            ]);
        }
    }

    /**
     * Ignore les commandes passées par QR code tant qu'un serveur ne les a pas validées.
     */
    public function test_summary_ignores_qr_orders_that_were_never_validated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Order::factory()->create(['statut' => 'en_attente']);
        Order::factory()->awaitingValidation()->create();
        Order::factory()->awaitingValidation()->create(['statut' => 'annulee']);

        $response = $this->withToken($this->tokenFor($admin))->getJson('/api/v1/stats/summary');

        $response->assertOk()
            ->assertJsonPath('data.nombre_commandes', 1)
            ->assertJsonPath('data.commandes_par_statut.en_attente', 1)
            ->assertJsonPath('data.commandes_par_statut.annulee', 0)
            ->assertJsonMissingPath('data.commandes_par_statut.a_valider');
    }
}
