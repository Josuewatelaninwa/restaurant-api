<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PdfControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fournit les rôles autorisés à télécharger un reçu hors serveur propriétaire.
     *
     * @return array<string, array{string}>
     */
    public static function receiptRoles(): array
    {
        return [
            'caissier' => ['caissier'],
            'administrateur' => ['admin'],
        ];
    }

    /**
     * Fournit les rôles autorisés à télécharger le rapport de caisse.
     *
     * @return array<string, array{string}>
     */
    public static function cashReportRoles(): array
    {
        return [
            'caissier' => ['caissier'],
            'administrateur' => ['admin'],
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
     * Vérifie le type de réponse, la signature PDF et le téléchargement nommé.
     */
    private function assertPdfDownload(TestResponse $response, string $filename): void
    {
        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeaderContains('Content-Disposition', 'attachment')
            ->assertHeaderContains('Content-Disposition', $filename);

        $this->assertSame('%PDF', substr((string) $response->getContent(), 0, 4));
    }

    /**
     * Prépare des valeurs de restaurant déterministes pour le rendu Blade.
     */
    private function configureRestaurant(): void
    {
        config([
            'restaurant.name' => 'Chez Test',
            'restaurant.address' => '1 rue du Test',
            'restaurant.phone' => '0102030405',
            'restaurant.currency' => 'EUR',
            'restaurant.payment_modes' => [
                'especes' => 'Espèces',
                'carte' => 'Carte',
                'mobile_money' => 'Mobile money',
            ],
        ]);
    }

    /**
     * Autorise caissier et administrateur à télécharger un reçu PDF.
     */
    #[DataProvider('receiptRoles')]
    public function test_cashier_and_admin_can_download_a_paid_order_receipt(string $role): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $user = User::factory()->create(['role' => $role]);
        $order = Order::factory()->create(['statut' => 'payee']);

        $response = $this->withToken($this->tokenFor($user))->getJson(
            '/api/v1/orders/'.$order->id.'/receipt',
        );

        $this->assertPdfDownload($response, 'recu-'.$order->id.'.pdf');
    }

    /**
     * Autorise un serveur à télécharger le reçu de sa propre commande payée.
     */
    public function test_server_can_download_own_paid_order_receipt(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $order = Order::factory()->for($server)->create(['statut' => 'payee']);

        $response = $this->withToken($this->tokenFor($server))->getJson(
            '/api/v1/orders/'.$order->id.'/receipt',
        );

        $this->assertPdfDownload($response, 'recu-'.$order->id.'.pdf');
    }

    /**
     * Refuse à un serveur le reçu d'une commande appartenant à un autre serveur.
     */
    public function test_server_returns_403_for_another_servers_receipt(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $otherServer = User::factory()->create(['role' => 'serveur']);
        $order = Order::factory()->for($otherServer)->create(['statut' => 'payee']);

        $response = $this->withToken($this->tokenFor($server))->getJson(
            '/api/v1/orders/'.$order->id.'/receipt',
        );

        $response->assertForbidden()
            ->assertJsonPath('message', 'Vous ne pouvez consulter que les reçus de vos propres commandes.');
    }

    /**
     * Refuse au cuisinier l'accès au reçu d'une commande.
     */
    public function test_cook_returns_403_when_downloading_a_receipt(): void
    {
        $cook = User::factory()->create(['role' => 'cuisinier']);
        $order = Order::factory()->create(['statut' => 'payee']);

        $response = $this->withToken($this->tokenFor($cook))->getJson(
            '/api/v1/orders/'.$order->id.'/receipt',
        );

        $response->assertForbidden()
            ->assertJsonPath('message', 'Accès interdit.');
    }

    /**
     * Retourne 401 en JSON pour un reçu demandé sans authentification.
     */
    public function test_receipt_returns_401_without_a_token(): void
    {
        $order = Order::factory()->create(['statut' => 'payee']);

        $response = $this->getJson('/api/v1/orders/'.$order->id.'/receipt');

        $response->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    /**
     * Retourne 409 avec le statut courant si la commande n'est pas payée.
     */
    public function test_receipt_returns_409_when_order_is_not_paid(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie']);

        $response = $this->withToken($this->tokenFor($cashier))->getJson(
            '/api/v1/orders/'.$order->id.'/receipt',
        );

        $response->assertStatus(409)
            ->assertJsonPath(
                'message',
                'Le reçu est disponible uniquement pour une commande payée (statut actuel : servie).',
            );
    }

    /**
     * Refuse le reçu à un compte caissier désactivé.
     */
    public function test_inactive_cashier_returns_403_when_downloading_a_receipt(): void
    {
        $cashier = User::factory()->create([
            'role' => 'caissier',
            'actif' => false,
        ]);
        $order = Order::factory()->create(['statut' => 'payee']);

        $response = $this->withToken($this->tokenFor($cashier))->getJson(
            '/api/v1/orders/'.$order->id.'/receipt',
        );

        $response->assertForbidden()
            ->assertJsonPath('message', 'Accès interdit.');
    }

    /**
     * Autorise l'administrateur à télécharger le rapport journalier.
     */
    public function test_admin_can_download_daily_report(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson(
            '/api/v1/reports/daily?date=2026-12-01',
        );

        $this->assertPdfDownload($response, 'rapport-journalier-2026-12-01.pdf');
    }

    /**
     * Refuse le rapport journalier à un caissier.
     */
    public function test_cashier_returns_403_for_daily_report(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);

        $response = $this->withToken($this->tokenFor($cashier))->getJson('/api/v1/reports/daily');

        $response->assertForbidden()
            ->assertJsonPath('message', 'Accès interdit.');
    }

    /**
     * Autorise caissier et administrateur à télécharger le rapport de caisse.
     */
    #[DataProvider('cashReportRoles')]
    public function test_cashier_and_admin_can_download_cash_report(string $role): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $user = User::factory()->create(['role' => $role]);

        $response = $this->withToken($this->tokenFor($user))->getJson(
            '/api/v1/reports/cash?date_from=2026-12-01&date_to=2026-12-01',
        );

        $this->assertPdfDownload(
            $response,
            'rapport-caisse-2026-12-01-2026-12-01.pdf',
        );
    }

    /**
     * Refuse le rapport de caisse à un serveur.
     */
    public function test_server_returns_403_for_cash_report(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);

        $response = $this->withToken($this->tokenFor($server))->getJson('/api/v1/reports/cash');

        $response->assertForbidden()
            ->assertJsonPath('message', 'Accès interdit.');
    }

    /**
     * Retourne des erreurs JSON pour les dates invalides, inversées ou trop longues.
     */
    public function test_report_requests_return_422_for_invalid_dates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $token = $this->tokenFor($admin);

        $invalidFormat = $this->withToken($token)->getJson('/api/v1/reports/daily?date=01-12-2026');
        $invalidFormat->assertUnprocessable()
            ->assertJsonPath('errors.date.0', 'La date doit respecter le format AAAA-MM-JJ.');

        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $futureDate = $this->withToken($token)->getJson('/api/v1/reports/daily?date=2026-12-02');
        $futureDate->assertUnprocessable()
            ->assertJsonPath('errors.date.0', 'La date du rapport ne peut pas être dans le futur.');

        $reversedPeriod = $this->withToken($token)->getJson(
            '/api/v1/reports/cash?date_from=2026-12-02&date_to=2026-12-01',
        );
        $reversedPeriod->assertUnprocessable()
            ->assertJsonPath(
                'errors.date_to.0',
                'La date de fin doit être postérieure ou égale à la date de début.',
            );

        $longPeriod = $this->withToken($token)->getJson(
            '/api/v1/reports/cash?date_from=2026-01-01&date_to=2026-04-04',
        );
        $longPeriod->assertUnprocessable()
            ->assertJsonPath('errors.date_to.0', 'La période ne peut pas dépasser 93 jours.');
    }

    /**
     * Génère le rapport journalier lorsque la journée ne comporte aucune vente.
     */
    public function test_daily_report_generates_a_pdf_without_sales(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->getJson('/api/v1/reports/daily');

        $this->assertPdfDownload($response, 'rapport-journalier-2026-12-01.pdf');
    }

    /**
     * Rend le reçu avec des données contrôlées et échappe le nom du client.
     */
    public function test_receipt_view_formats_amounts_and_escapes_customer_html(): void
    {
        $this->configureRestaurant();

        $html = view('pdf.receipt', [
            'restaurant' => [
                'name' => 'Chez Test',
                'address' => '1 rue du Test',
                'phone' => '0102030405',
            ],
            'order' => [
                'numero' => 42,
                'created_at' => '01/12/2026 10:15',
                'type' => 'emporter',
                'numero_table' => null,
                'nom_client' => '<b>test</b>',
                'serveur' => 'Serveur Test',
                'items' => [[
                    'nom' => 'Plat Test',
                    'quantite' => 2,
                    'prix_unitaire' => '10.00',
                    'sous_total' => '20.00',
                ]],
                'total' => '32.50',
            ],
            'payments' => [[
                'mode_label' => 'Espèces',
                'montant' => '32.50',
                'paid_at' => '01/12/2026 10:20',
            ]],
        ])->render();

        $this->assertStringContainsString('Chez Test', $html);
        $this->assertStringContainsString('#42', $html);
        $this->assertStringContainsString('32,50 EUR', $html);
        $this->assertStringContainsString('&lt;b&gt;test&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>test</b>', $html);
    }

    /**
     * Rend le rapport journalier avec les indicateurs et montants contrôlés.
     */
    public function test_daily_report_view_formats_amounts_and_restaurant_name(): void
    {
        $this->configureRestaurant();

        $html = view('pdf.daily-report', [
            'restaurant' => [
                'name' => 'Chez Test',
                'address' => '1 rue du Test',
                'phone' => '0102030405',
            ],
            'date' => '01/12/2026 00:00',
            'summary' => [
                'chiffre_affaires' => 32.5,
                'nombre_commandes' => 2,
                'panier_moyen' => 16.25,
                'taux_annulation' => 0,
                'commandes_par_statut' => ['payee' => 2],
                'commandes_par_type' => ['emporter' => 2],
            ],
            'payments_by_mode' => [[
                'mode_label' => 'Carte',
                'montant' => '32.50',
            ]],
            'top_items' => [[
                'nom' => 'Plat Test',
                'quantite_totale' => 2,
                'chiffre_affaires' => 32.5,
            ]],
            'kitchen' => [
                'temps_moyen_attente_minutes' => 5.0,
                'nombre_commandes_attente' => 2,
                'temps_moyen_preparation_minutes' => 10.0,
                'nombre_commandes_preparation' => 2,
                'temps_moyen_service_minutes' => 4.5,
                'nombre_commandes_service' => 1,
            ],
        ])->render();

        $this->assertStringContainsString('Chez Test', $html);
        $this->assertStringContainsString('32,50 EUR', $html);
        $this->assertStringContainsString('01/12/2026 00:00', $html);
    }

    /**
     * Rend le rapport de caisse avec le numéro de commande et les montants formatés.
     */
    public function test_cash_report_view_formats_amounts_and_order_number(): void
    {
        $this->configureRestaurant();

        $html = view('pdf.cash-report', [
            'restaurant' => [
                'name' => 'Chez Test',
                'address' => '1 rue du Test',
                'phone' => '0102030405',
            ],
            'date_from' => '01/12/2026 00:00',
            'date_to' => '01/12/2026 23:59',
            'payment_count' => 1,
            'payments' => [[
                'numero_commande' => 42,
                'caissier' => 'Caissier Test',
                'mode_label' => 'Espèces',
                'montant' => '32.50',
                'paid_at' => '01/12/2026 10:20',
            ]],
            'mode_totals' => [[
                'mode_label' => 'Espèces',
                'montant' => '32.50',
            ]],
            'total' => '32.50',
        ])->render();

        $this->assertStringContainsString('Chez Test', $html);
        $this->assertStringContainsString('#42', $html);
        $this->assertStringContainsString('32,50 EUR', $html);
    }

    /**
     * Affiche une table pour une commande sur place dans le reçu PDF.
     */
    public function test_receipt_displays_table_number_for_dine_in_order(): void
    {
        $this->configureRestaurant();
        $server = User::factory()->create(['role' => 'serveur']);
        $table = RestaurantTable::factory()->create(['numero' => 7]);
        $order = Order::factory()->for($server)->create([
            'type' => 'sur_place',
            'restaurant_table_id' => $table->id,
            'statut' => 'payee',
        ]);
        $cashier = User::factory()->create(['role' => 'caissier']);
        Payment::factory()->for($order)->create([
            'caissier_id' => $cashier->id,
            'mode' => 'carte',
            'montant' => '12.00',
        ]);

        $response = $this->withToken($this->tokenFor($cashier))->getJson(
            '/api/v1/orders/'.$order->id.'/receipt',
        );

        $this->assertPdfDownload($response, 'recu-'.$order->id.'.pdf');
    }
}
