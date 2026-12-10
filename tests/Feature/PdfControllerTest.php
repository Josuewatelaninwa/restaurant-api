<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\PdfReportService;
use ArrayObject;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Illuminate\View\View as BladeView;
use LogicException;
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
     * Fournit chaque PDF produit par l'application, avec l'adresse qui le télécharge.
     *
     * @return array<string, array{string}>
     */
    public static function restaurantDocuments(): array
    {
        return [
            'ticket de caisse' => ['receipt'],
            'facture' => ['invoice'],
            'rapport journalier' => ['daily'],
            'rapport de caisse' => ['cash'],
            'feuille des QR codes' => ['qr-codes'],
        ];
    }

    /**
     * Fournit des tentatives de modification d'une facture déjà émise.
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function issuedInvoiceChanges(): array
    {
        return [
            'numéro' => [['numero' => 'FAC-2026-999999']],
            'date d’émission' => [['issued_at' => '2027-01-01 00:00:00']],
            'copie figée' => [['contenu' => ['version' => 1]]],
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
     * Crée une commande payée avec ses lignes ; le total est calculé à partir des lignes.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{string, int, string}>  $lines  nom du plat, quantité, prix unitaire
     */
    private function paidOrderWithLines(array $attributes = [], array $lines = [['Poulet braisé', 2, '12.00']]): Order
    {
        $totalInCents = 0;

        foreach ($lines as [, $quantity, $unitPrice]) {
            $totalInCents += (int) round((float) $unitPrice * 100) * $quantity;
        }

        $order = Order::factory()->create(array_merge([
            'statut' => 'payee',
            'total' => number_format($totalInCents / 100, 2, '.', ''),
        ], $attributes));

        foreach ($lines as [$name, $quantity, $unitPrice]) {
            OrderItem::factory()
                ->for($order)
                ->for(MenuItem::factory()->state(['nom' => $name]), 'menuItem')
                ->create(['quantite' => $quantity, 'prix_unitaire' => $unitPrice]);
        }

        return $order;
    }

    /**
     * Mémorise les données transmises à une vue PDF à chacun de ses rendus.
     *
     * @return ArrayObject<string, mixed>
     */
    private function captureViewData(string $view): ArrayObject
    {
        $captured = new ArrayObject;

        View::composer($view, function (BladeView $renderedView) use ($captured): void {
            $captured->exchangeArray($renderedView->getData());
        });

        return $captured;
    }

    /**
     * Lit le titre enregistré dans les métadonnées du PDF (écrit en UTF-16 par Dompdf).
     */
    private function pdfTitle(string $pdf): string
    {
        $this->assertSame(1, preg_match('/\/Title \((.*?)\)\n/s', $pdf, $matches), 'Le PDF n’a pas de titre.');
        $title = strtr($matches[1], ['\\)' => ')', '\\(' => '(', '\\\\' => '\\', '\\r' => "\r"]);

        return mb_convert_encoding(substr($title, 2), 'UTF-8', 'UTF-16BE');
    }

    /**
     * Compte les pages du PDF.
     */
    private function pdfPageCount(string $pdf): int
    {
        return (int) preg_match_all('/\/Type \/Page\s/', $pdf);
    }

    /**
     * Retourne la largeur et la hauteur des pages du PDF, en points.
     *
     * @return array{float, float}
     */
    private function pdfPageSize(string $pdf): array
    {
        $this->assertSame(1, preg_match('/\/MediaBox \[0\.000 0\.000 ([\d.]+) ([\d.]+)\]/', $pdf, $matches));

        return [(float) $matches[1], (float) $matches[2]];
    }

    /**
     * Indique si toutes les couleurs d'une image intégrée sont des gris (logo noir et blanc).
     */
    private function isGrayscaleImage(string $dataUri): bool
    {
        $image = imagecreatefromstring((string) base64_decode(substr($dataUri, strlen('data:image/png;base64,')), true));
        $this->assertNotFalse($image, 'Le logo intégré n’est pas une image lisible.');

        for ($x = 0; $x < imagesx($image); $x += 4) {
            for ($y = 0; $y < imagesy($image); $y += 4) {
                $color = imagecolorsforindex($image, imagecolorat($image, $x, $y));

                if (max($color['red'], $color['green'], $color['blue']) - min($color['red'], $color['green'], $color['blue']) > 12) {
                    return false;
                }
            }
        }

        return true;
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
                'sous_total' => '20.00',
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

    /**
     * Vérifie que chaque PDF est un vrai PDF qui porte le nom du restaurant et intègre le logo préparé.
     */
    #[DataProvider('restaurantDocuments')]
    public function test_every_pdf_starts_with_pdf_signature_and_carries_restaurant_name_and_logo(string $document): void
    {
        $this->configureRestaurant();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $order = $this->paidOrderWithLines();
        RestaurantTable::factory()->create(['numero' => 3]);
        $url = match ($document) {
            'receipt' => '/api/v1/orders/'.$order->id.'/receipt',
            'invoice' => '/api/v1/orders/'.$order->id.'/invoice',
            'daily' => '/api/v1/reports/daily?date=2026-12-01',
            'cash' => '/api/v1/reports/cash?date_from=2026-12-01&date_to=2026-12-01',
            'qr-codes' => '/api/v1/tables/qr-codes',
        };

        $pdf = (string) $this->withToken($this->tokenFor($admin))->get($url)->assertOk()->getContent();

        $this->assertSame('%PDF', substr($pdf, 0, 4));
        $this->assertStringContainsString('Chez Test', $this->pdfTitle($pdf));
        $this->assertMatchesRegularExpression('/\/Subtype \/Image\s+\/Width '.PdfReportService::LOGO_WIDTH.'\b/', $pdf);
    }

    /**
     * Charge le logo depuis resources/brand, sans URL distante : couleur pour la facture, noir pour le ticket.
     */
    public function test_pdf_logos_are_embedded_from_local_brand_files(): void
    {
        $this->configureRestaurant();
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines();
        $receiptData = $this->captureViewData('pdf.receipt');
        $invoiceData = $this->captureViewData('pdf.invoice');
        $token = $this->tokenFor($cashier);

        $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/receipt')->assertOk();
        $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();

        $receiptLogo = $receiptData['restaurant']['logo'];
        $invoiceLogo = $invoiceData['restaurant']['logo'];
        $this->assertStringStartsWith('data:image/png;base64,', $receiptLogo);
        $this->assertStringStartsWith('data:image/png;base64,', $invoiceLogo);
        $this->assertTrue($this->isGrayscaleImage($receiptLogo), 'Le ticket doit utiliser le logo noir.');
        $this->assertFalse($this->isGrayscaleImage($invoiceLogo), 'La facture doit utiliser le logo en couleurs.');
        $this->assertFalse(config('dompdf.options.enable_remote'));

        $receiptHtml = view('pdf.receipt', $receiptData->getArrayCopy())->render();
        $this->assertStringContainsString('src="data:image/png;base64,', $receiptHtml);
        $this->assertStringNotContainsString('src="http', $receiptHtml);
    }

    /**
     * Produit un ticket de 80 mm sur une seule page, dont la hauteur grandit avec le nombre de lignes.
     */
    public function test_receipt_is_an_80_mm_ticket_whose_height_follows_its_content(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $shortOrder = $this->paidOrderWithLines();
        $longOrder = $this->paidOrderWithLines([], array_map(
            fn (int $line): array => ['Plat numéro '.$line, 1, '5.00'],
            range(1, 25),
        ));
        $token = $this->tokenFor($cashier);

        $shortTicket = (string) $this->withToken($token)
            ->get('/api/v1/orders/'.$shortOrder->id.'/receipt')->assertOk()->getContent();
        $longTicket = (string) $this->withToken($token)
            ->get('/api/v1/orders/'.$longOrder->id.'/receipt')->assertOk()->getContent();
        [$shortWidth, $shortHeight] = $this->pdfPageSize($shortTicket);
        [$longWidth, $longHeight] = $this->pdfPageSize($longTicket);

        $this->assertSame(1, $this->pdfPageCount($shortTicket));
        $this->assertSame(1, $this->pdfPageCount($longTicket));
        $this->assertEqualsWithDelta(PdfReportService::TICKET_WIDTH, $shortWidth, 0.01);
        $this->assertEqualsWithDelta(PdfReportService::TICKET_WIDTH, $longWidth, 0.01);
        $this->assertLessThan(841.89, $shortHeight, 'Un ticket court doit être plus court qu’une page A4.');
        $this->assertGreaterThan($shortHeight + 300, $longHeight);
    }

    /**
     * Affiche sur le ticket une commande QR à emporter, ses lignes, ses totaux et la monnaie rendue.
     */
    public function test_receipt_ticket_shows_takeaway_qr_order_lines_totals_and_change(): void
    {
        $this->configureRestaurant();
        $cashier = User::factory()->create(['role' => 'caissier', 'name' => 'Caissier Test']);
        $order = $this->paidOrderWithLines(
            ['type' => 'emporter', 'origine' => 'qr', 'nom_client' => 'Awa'],
            [['Poulet braisé', 2, '12.00'], ['Jus de gingembre', 1, '2.50']],
        );
        Payment::factory()->for($order)->create([
            'caissier_id' => $cashier->id,
            'mode' => 'especes',
            'montant' => '26.50',
            'montant_recu' => '30.00',
        ]);
        $receiptData = $this->captureViewData('pdf.receipt');

        $this->withToken($this->tokenFor($cashier))->get('/api/v1/orders/'.$order->id.'/receipt')->assertOk();

        $html = view('pdf.receipt', $receiptData->getArrayCopy())->render();
        $this->assertStringContainsString('TICKET #'.$order->id, $html);
        $this->assertStringContainsString('À emporter', $html);
        $this->assertStringContainsString('Awa', $html);
        $this->assertStringContainsString('Commande QR', $html);
        $this->assertStringNotContainsString('Serveur', $html);
        $this->assertStringContainsString('2 x Poulet braisé', $html);
        $this->assertStringContainsString('24,00', $html);
        $this->assertStringContainsString('à 12,00 l’unité', $html);
        $this->assertStringContainsString('1 x Jus de gingembre', $html);
        $this->assertStringContainsString('Sous-total', $html);
        $this->assertStringContainsString('26,50 EUR', $html);
        $this->assertStringContainsString('Espèces', $html);
        $this->assertStringContainsString('Montant reçu', $html);
        $this->assertStringContainsString('30,00', $html);
        $this->assertStringContainsString('Monnaie rendue', $html);
        $this->assertStringContainsString('3,50', $html);
        $this->assertStringContainsString('Merci de votre visite<br>— Le plaisir de bien servir', $html);
    }

    /**
     * Affiche la table et le serveur d'une commande sur place, sans monnaie rendue pour un paiement par carte.
     */
    public function test_receipt_ticket_shows_table_and_server_for_a_dine_in_card_payment(): void
    {
        $this->configureRestaurant();
        $server = User::factory()->create(['role' => 'serveur', 'name' => 'Serveur Jean']);
        $table = RestaurantTable::factory()->create(['numero' => 7]);
        $order = $this->paidOrderWithLines(['type' => 'sur_place', 'restaurant_table_id' => $table->id, 'user_id' => $server->id]);
        Payment::factory()->for($order)->create(['mode' => 'carte', 'montant' => '24.00']);
        $receiptData = $this->captureViewData('pdf.receipt');

        $this->withToken($this->tokenFor($server))->get('/api/v1/orders/'.$order->id.'/receipt')->assertOk();

        $html = view('pdf.receipt', $receiptData->getArrayCopy())->render();
        $this->assertMatchesRegularExpression('/<td>Table<\/td>\s*<td class="amount">7<\/td>/', $html);
        $this->assertStringContainsString('Serveur Jean', $html);
        $this->assertStringNotContainsString('À emporter', $html);
        $this->assertStringNotContainsString('Commande QR', $html);
        $this->assertStringNotContainsString('Monnaie rendue', $html);
    }

    /**
     * Attribue le numéro de facture à la première génération puis le conserve, avec sa date d'émission.
     */
    public function test_invoice_keeps_the_same_number_from_one_generation_to_the_next(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines();
        $token = $this->tokenFor($cashier);

        $firstResponse = $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice');
        $this->travel(3)->days();
        $secondResponse = $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice');

        $this->assertPdfDownload($firstResponse, 'facture-FAC-2026-000001.pdf');
        $this->assertPdfDownload($secondResponse, 'facture-FAC-2026-000001.pdf');
        $this->assertStringContainsString('FAC-2026-000001', $this->pdfTitle((string) $secondResponse->getContent()));
        $this->assertDatabaseCount('invoices', 1);
        $invoice = Invoice::query()->sole();
        $this->assertSame($order->id, $invoice->order_id);
        $this->assertSame('2026-12-01 16:00', $invoice->issued_at->format('Y-m-d H:i'));
    }

    /**
     * Numérote les factures à la suite pour chaque année, sans jamais réutiliser un numéro.
     */
    public function test_invoice_numbers_are_sequential_per_year_and_never_reused(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $cashier = User::factory()->create(['role' => 'caissier']);
        $token = $this->tokenFor($cashier);
        [$firstOrder, $secondOrder, $thirdOrder, $nextYearOrder] = [
            $this->paidOrderWithLines(),
            $this->paidOrderWithLines(),
            $this->paidOrderWithLines(),
            $this->paidOrderWithLines(),
        ];

        $this->withToken($token)->get('/api/v1/orders/'.$firstOrder->id.'/invoice')->assertOk();
        $this->withToken($token)->get('/api/v1/orders/'.$secondOrder->id.'/invoice')->assertOk();
        DB::table('invoices')->where('order_id', $secondOrder->id)->delete();
        $this->withToken($token)->get('/api/v1/orders/'.$thirdOrder->id.'/invoice')->assertOk();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 09:00:00', 'UTC'));
        $this->withToken($token)->get('/api/v1/orders/'.$nextYearOrder->id.'/invoice')->assertOk();

        $this->assertSame(
            [
                $firstOrder->id => 'FAC-2026-000001',
                $thirdOrder->id => 'FAC-2026-000003',
                $nextYearOrder->id => 'FAC-2027-000001',
            ],
            Invoice::query()->orderBy('id')->pluck('numero', 'order_id')->all(),
        );
    }

    /**
     * Refuse la facture d'une commande non payée, sans consommer de numéro.
     */
    public function test_invoice_returns_409_when_order_is_not_paid(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = Order::factory()->create(['statut' => 'servie']);

        $this->withToken($this->tokenFor($cashier))
            ->getJson('/api/v1/orders/'.$order->id.'/invoice')
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'La facture est disponible uniquement pour une commande payée (statut actuel : servie).',
            );

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_counters', 0);
    }

    /**
     * Autorise caissier et administrateur à télécharger la facture de n'importe quelle commande payée.
     */
    #[DataProvider('receiptRoles')]
    public function test_cashier_and_admin_can_download_an_invoice(string $role): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $user = User::factory()->create(['role' => $role]);
        $order = $this->paidOrderWithLines();

        $response = $this->withToken($this->tokenFor($user))->get('/api/v1/orders/'.$order->id.'/invoice');

        $this->assertPdfDownload($response, 'facture-FAC-2026-000001.pdf');
    }

    /**
     * Autorise un serveur à télécharger la facture de sa propre commande payée.
     */
    public function test_server_can_download_the_invoice_of_own_order(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $server = User::factory()->create(['role' => 'serveur']);
        $order = $this->paidOrderWithLines(['user_id' => $server->id]);

        $response = $this->withToken($this->tokenFor($server))->get('/api/v1/orders/'.$order->id.'/invoice');

        $this->assertPdfDownload($response, 'facture-FAC-2026-000001.pdf');
    }

    /**
     * Refuse à un serveur la facture d'une commande d'un autre serveur, sans créer de facture.
     */
    public function test_server_returns_403_for_another_servers_invoice(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $order = $this->paidOrderWithLines();

        $this->withToken($this->tokenFor($server))
            ->getJson('/api/v1/orders/'.$order->id.'/invoice')
            ->assertForbidden()
            ->assertJsonPath('message', 'Vous ne pouvez consulter que les factures de vos propres commandes.');

        $this->assertDatabaseCount('invoices', 0);
    }

    /**
     * Refuse la facture au cuisinier et à un visiteur sans token.
     */
    public function test_invoice_returns_403_for_a_cook_and_401_without_a_token(): void
    {
        $cook = User::factory()->create(['role' => 'cuisinier']);
        $order = $this->paidOrderWithLines();

        $this->withToken($this->tokenFor($cook))
            ->getJson('/api/v1/orders/'.$order->id.'/invoice')
            ->assertForbidden()
            ->assertJsonPath('message', 'Accès interdit.');

        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => ''])
            ->getJson('/api/v1/orders/'.$order->id.'/invoice')
            ->assertUnauthorized();
    }

    /**
     * Affiche sur la facture son numéro, le client, le détail, le total, le paiement et les mentions.
     */
    public function test_invoice_shows_number_customer_lines_total_payment_and_footer_mentions(): void
    {
        $this->configureRestaurant();
        config(['restaurant.invoice_legal_mentions' => 'RCCM : CD/LSH/TEST — NIF : A123']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines(['type' => 'emporter', 'nom_client' => null]);
        Payment::factory()->for($order)->create(['caissier_id' => $cashier->id, 'mode' => 'carte', 'montant' => '24.00']);
        $invoiceData = $this->captureViewData('pdf.invoice');

        $this->withToken($this->tokenFor($cashier))->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();

        $html = view('pdf.invoice', $invoiceData->getArrayCopy())->render();
        $this->assertStringContainsString('FACTURE N° <span>FAC-2026-000001</span>', $html);
        $this->assertStringContainsString('Chez Test', $html);
        $this->assertStringContainsString('1 rue du Test', $html);
        $this->assertStringContainsString('Client de passage', $html);
        $this->assertStringContainsString('Poulet braisé', $html);
        $this->assertStringContainsString('12,00 EUR', $html);
        $this->assertStringContainsString('24,00 EUR', $html);
        $this->assertStringContainsString('Carte', $html);
        $this->assertStringContainsString('Facture acquittée le 01/12/2026 16:00', $html);
        $this->assertStringContainsString('RCCM : CD/LSH/TEST — NIF : A123', $html);
    }

    /**
     * Garde le rapport journalier sur une seule page, même avec dix plats dans le classement.
     */
    public function test_daily_report_fits_on_one_page_with_ten_dishes(): void
    {
        $this->configureRestaurant();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $order = $this->paidOrderWithLines([], array_map(
            fn (int $line): array => ['Plat du jour numéro '.$line, $line, '1000.00'],
            range(1, 10),
        ));
        Payment::factory()->for($order)->create(['mode' => 'carte', 'montant' => $order->total]);
        $dailyData = $this->captureViewData('pdf.daily-report');

        $pdf = (string) $this->withToken($this->tokenFor($admin))
            ->get('/api/v1/reports/daily?date=2026-12-01')
            ->assertOk()
            ->getContent();

        $this->assertCount(10, $dailyData['top_items']);
        $this->assertSame(1, $this->pdfPageCount($pdf));
    }

    /**
     * Affiche dans l'en-tête des rapports leur titre, leur période et leur date d'édition, sur fond blanc.
     */
    public function test_reports_header_shows_title_period_and_edition_date(): void
    {
        $this->configureRestaurant();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $dailyData = $this->captureViewData('pdf.daily-report');
        $cashData = $this->captureViewData('pdf.cash-report');
        $token = $this->tokenFor($admin);

        $this->withToken($token)->get('/api/v1/reports/daily?date=2026-12-01')->assertOk();
        $this->withToken($token)->get('/api/v1/reports/cash?date_from=2026-11-30&date_to=2026-12-01')->assertOk();

        $dailyHtml = view('pdf.daily-report', $dailyData->getArrayCopy())->render();
        $this->assertStringContainsString('Rapport journalier', $dailyHtml);
        $this->assertStringContainsString('Journée du 01/12/2026', $dailyHtml);
        $this->assertStringContainsString('Édité le 01/12/2026 16:00', $dailyHtml);
        $this->assertStringContainsString('background-color: #ffffff', $dailyHtml);

        $cashHtml = view('pdf.cash-report', $cashData->getArrayCopy())->render();
        $this->assertStringContainsString('Rapport de caisse', $cashHtml);
        $this->assertStringContainsString('Du 30/11/2026 00:00 au 01/12/2026 23:59', $cashHtml);
        $this->assertStringContainsString('Édité le 01/12/2026 16:00', $cashHtml);
    }

    /**
     * Garde une facture émise identique quand un plat, le client, le serveur ou le restaurant changent ensuite.
     */
    public function test_issued_invoice_does_not_change_when_a_dish_or_the_restaurant_changes(): void
    {
        $this->configureRestaurant();
        config(['restaurant.invoice_legal_mentions' => 'RCCM : ANCIEN']);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines(['nom_client' => 'Awa'], [['Poulet braisé', 2, '12.00']]);
        Payment::factory()->for($order)->create(['caissier_id' => $cashier->id, 'mode' => 'carte', 'montant' => '24.00']);
        $serverName = $order->user->name;
        $invoiceData = $this->captureViewData('pdf.invoice');
        $token = $this->tokenFor($cashier);

        $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();
        $firstInvoiceData = $invoiceData->getArrayCopy();

        MenuItem::query()->update(['nom' => 'Poulet rôti', 'prix' => '99.00']);
        $order->user->update(['name' => 'Serveur renommé']);
        $order->update(['nom_client' => 'Client modifié']);
        config([
            'restaurant.name' => 'Nouveau Nom',
            'restaurant.address' => 'Nouvelle adresse',
            'restaurant.phone' => '0999999999',
            'restaurant.currency' => 'USD',
            'restaurant.invoice_legal_mentions' => 'RCCM : NOUVEAU',
        ]);
        $this->travel(40)->days();

        $secondResponse = $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice');

        $this->assertPdfDownload($secondResponse, 'facture-FAC-2026-000001.pdf');
        $this->assertEquals($firstInvoiceData, $invoiceData->getArrayCopy());
        $this->assertStringContainsString('Chez Test', $this->pdfTitle((string) $secondResponse->getContent()));
        $this->assertStringNotContainsString('Nouveau Nom', $this->pdfTitle((string) $secondResponse->getContent()));

        $html = view('pdf.invoice', $invoiceData->getArrayCopy())->render();
        foreach (['Chez Test', '1 rue du Test', 'Poulet braisé', '12,00 EUR', '24,00 EUR', 'Awa', $serverName, 'RCCM : ANCIEN', '01/12/2026'] as $frozenText) {
            $this->assertStringContainsString($frozenText, $html);
        }
        foreach (['Nouveau Nom', 'Nouvelle adresse', 'Poulet rôti', 'USD', 'Client modifié', 'Serveur renommé', 'RCCM : NOUVEAU'] as $laterText) {
            $this->assertStringNotContainsString($laterText, $html);
        }
    }

    /**
     * Enregistre en base, à la première génération, la copie de tout ce que la facture affiche.
     */
    public function test_invoice_content_is_frozen_in_the_database_at_first_generation(): void
    {
        $this->configureRestaurant();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 14:00:00', 'UTC'));
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines(['type' => 'emporter', 'nom_client' => 'Awa'], [['Poulet braisé', 2, '12.00']]);
        Payment::factory()->for($order)->create(['caissier_id' => $cashier->id, 'mode' => 'carte', 'montant' => '24.00']);

        $this->withToken($this->tokenFor($cashier))->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();

        $content = Invoice::query()->sole()->contenu;
        $this->assertSame(
            ['numero' => 'FAC-2026-000001', 'issued_at' => '01/12/2026', 'paid_at' => '01/12/2026 16:00'],
            $content['invoice'],
        );
        $this->assertSame(['name' => 'Chez Test', 'address' => '1 rue du Test', 'phone' => '0102030405'], $content['restaurant']);
        $this->assertSame('Awa', $content['order']['nom_client']);
        $this->assertSame('emporter', $content['order']['type']);
        $this->assertSame(
            [['nom' => 'Poulet braisé', 'quantite' => 2, 'prix_unitaire' => '12.00', 'sous_total' => '24.00']],
            $content['order']['items'],
        );
        $this->assertSame('24.00', $content['order']['sous_total']);
        $this->assertSame('24.00', $content['order']['total']);
        $this->assertSame([['mode_label' => 'Carte', 'montant' => '24.00', 'paid_at' => '01/12/2026 16:00']], $content['payments']);
        $this->assertSame('EUR', $content['currency']);
    }

    /**
     * Refuse toute modification d'une facture émise, même directement par le modèle.
     *
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('issuedInvoiceChanges')]
    public function test_issued_invoice_cannot_be_modified(array $changes): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines();
        $this->withToken($this->tokenFor($cashier))->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();
        $invoice = Invoice::query()->sole();
        $originalAttributes = $invoice->getAttributes();

        try {
            $invoice->update($changes);
            $this->fail('La facture émise a pu être modifiée.');
        } catch (LogicException $exception) {
            $this->assertSame('La facture '.$invoice->numero.' est émise : elle ne peut plus être modifiée.', $exception->getMessage());
        }

        $this->assertSame($originalAttributes, $invoice->fresh()?->getAttributes());
    }

    /**
     * Refuse la suppression d'une facture émise, même directement par le modèle.
     */
    public function test_issued_invoice_cannot_be_deleted(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines();
        $this->withToken($this->tokenFor($cashier))->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();
        $invoice = Invoice::query()->sole();

        try {
            $invoice->delete();
            $this->fail('La facture émise a pu être supprimée.');
        } catch (LogicException $exception) {
            $this->assertSame('La facture '.$invoice->numero.' est émise : elle ne peut pas être supprimée.', $exception->getMessage());
        }

        $this->assertModelExists($invoice);
    }

    /**
     * Ne donne à l'administrateur aucun moyen, par l'API, de modifier ou supprimer une facture ou sa commande.
     */
    public function test_admin_cannot_modify_or_delete_an_invoice_through_the_api(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = $this->paidOrderWithLines();
        $token = $this->tokenFor($admin);
        $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();
        $originalAttributes = Invoice::query()->sole()->getAttributes();

        $this->withToken($token)->putJson('/api/v1/orders/'.$order->id.'/invoice', ['numero' => 'FAC-2026-999999'])
            ->assertStatus(405);
        $this->withToken($token)->patchJson('/api/v1/orders/'.$order->id.'/invoice', ['numero' => 'FAC-2026-999999'])
            ->assertStatus(405);
        $this->withToken($token)->deleteJson('/api/v1/orders/'.$order->id.'/invoice')->assertStatus(405);
        $this->withToken($token)->deleteJson('/api/v1/orders/'.$order->id)->assertStatus(409);

        $this->assertSame($originalAttributes, Invoice::query()->sole()->getAttributes());
    }

    /**
     * Fige une seule fois une facture émise avant la copie figée, en gardant son numéro et sa date.
     */
    public function test_invoice_issued_before_freezing_receives_its_frozen_copy_once(): void
    {
        $this->configureRestaurant();
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines([], [['Poulet braisé', 1, '12.00']]);
        $invoice = Invoice::factory()->for($order)->create([
            'numero' => 'FAC-2026-000042',
            'issued_at' => '2026-11-30 10:00:00',
        ]);
        $invoiceData = $this->captureViewData('pdf.invoice');
        $token = $this->tokenFor($cashier);

        $this->assertNull($invoice->contenu);
        $this->assertPdfDownload(
            $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice'),
            'facture-FAC-2026-000042.pdf',
        );
        MenuItem::query()->update(['nom' => 'Poulet rôti']);
        $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();

        $content = $invoice->refresh()->contenu;
        $this->assertSame('FAC-2026-000042', $content['invoice']['numero']);
        $this->assertSame('30/11/2026', $content['invoice']['issued_at']);
        $this->assertSame('Poulet braisé', $invoiceData['order']['items'][0]['nom']);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_counters', 0);
    }

    /**
     * Laisse le ticket de caisse calculé à la volée : il affiche le nom actuel d'un plat renommé.
     */
    public function test_receipt_ticket_stays_computed_live_after_an_invoice_is_issued(): void
    {
        $cashier = User::factory()->create(['role' => 'caissier']);
        $order = $this->paidOrderWithLines([], [['Poulet braisé', 1, '12.00']]);
        $receiptData = $this->captureViewData('pdf.receipt');
        $token = $this->tokenFor($cashier);
        $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/invoice')->assertOk();

        MenuItem::query()->update(['nom' => 'Poulet rôti']);
        $this->withToken($token)->get('/api/v1/orders/'.$order->id.'/receipt')->assertOk();

        $this->assertSame('Poulet rôti', $receiptData['order']['items'][0]['nom']);
    }
}
