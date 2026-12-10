<?php

namespace Tests\Feature;

use App\Events\ReservationCreated;
use App\Models\RestaurantTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TableReservationControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fixe l'heure du restaurant au 10 décembre 2026 à midi.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-10 12:00:00', 'Africa/Lubumbashi'));
    }

    /**
     * Retourne l'adresse de la page ouverte par le QR code de la table.
     */
    private function pageUrl(RestaurantTable $table): string
    {
        return '/t/'.$table->qr_token;
    }

    /**
     * Retourne une demande de réservation valide, complétée par les valeurs données.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function reservationForm(array $overrides = []): array
    {
        return [
            'nom_client' => 'Awa',
            'telephone' => '+243 990 000 111',
            'date' => '2026-12-20',
            'heure' => '19:30',
            'nombre_personnes' => 4,
            'note' => 'Près de la fenêtre',
            ...$overrides,
        ];
    }

    /**
     * Propose le formulaire de réservation, avec des dates limitées d'aujourd'hui au 60e jour.
     */
    public function test_menu_page_offers_the_reservation_form(): void
    {
        $table = RestaurantTable::factory()->create();

        $response = $this->get($this->pageUrl($table));

        $response->assertOk()
            ->assertSee('Réserver une table')
            ->assertSee('aria-label="Ajouter une personne"', false)
            ->assertSee('aria-label="Retirer une personne"', false)
            ->assertSee('min="2026-12-10"', false)
            ->assertSee('max="2027-02-08"', false);
    }

    /**
     * Enregistre la demande à l'heure du restaurant, sans table, et la diffuse au personnel.
     */
    public function test_reservation_request_from_the_qr_page_is_saved_and_broadcast(): void
    {
        Event::fake([ReservationCreated::class]);
        $table = RestaurantTable::factory()->create();

        $response = $this->from($this->pageUrl($table))
            ->post($this->pageUrl($table).'/reservations', $this->reservationForm());

        $response->assertRedirect($this->pageUrl($table))
            ->assertSessionHas('status', 'Demande envoyée, le restaurant vous confirmera');
        $this->assertDatabaseHas('reservations', [
            'nom_client' => 'Awa',
            'telephone' => '+243 990 000 111',
            'date_heure' => '2026-12-20 19:30:00',
            'nombre_personnes' => 4,
            'note' => 'Près de la fenêtre',
            'restaurant_table_id' => null,
            'statut' => 'demandee',
            'origine' => 'qr',
        ]);
        Event::assertDispatched(ReservationCreated::class, function (ReservationCreated $event): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastOn()[0]->name === 'private-reservations'
                && $event->broadcastAs() === 'reservation.creee'
                && $payload['reservation']['origine'] === 'qr'
                && $payload['reservation']['statut'] === 'demandee'
                && $payload['reservation']['date_heure'] === '2026-12-20T19:30:00+02:00';
        });
    }

    /**
     * Refuse une date déjà passée et renvoie le client sur le formulaire.
     */
    public function test_reservation_in_the_past_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();

        $response = $this->from($this->pageUrl($table))->post(
            $this->pageUrl($table).'/reservations',
            $this->reservationForm(['date' => '2026-12-10', 'heure' => '11:00']),
        );

        $response->assertRedirect($this->pageUrl($table).'#reservation')
            ->assertSessionHasErrorsIn('reservation', ['date_heure' => 'La réservation doit être prévue dans le futur.']);
        $this->assertDatabaseCount('reservations', 0);
    }

    /**
     * Refuse une date plus de 60 jours à l'avance.
     */
    public function test_reservation_more_than_60_days_ahead_is_rejected(): void
    {
        $table = RestaurantTable::factory()->create();

        $response = $this->post(
            $this->pageUrl($table).'/reservations',
            $this->reservationForm(['date' => '2027-02-09']),
        );

        $response->assertSessionHasErrorsIn('reservation', [
            'date_heure' => 'Une réservation ne peut pas être prévue plus de 60 jours à l’avance.',
        ]);
        $this->assertDatabaseCount('reservations', 0);
    }

    /**
     * Exige un téléphone et 1 à 20 personnes.
     */
    public function test_reservation_requires_a_phone_and_1_to_20_people(): void
    {
        $table = RestaurantTable::factory()->create();

        $response = $this->post(
            $this->pageUrl($table).'/reservations',
            $this->reservationForm(['telephone' => '', 'nombre_personnes' => 21]),
        );

        $response->assertSessionHasErrorsIn('reservation', [
            'telephone' => 'Indiquez un numéro de téléphone pour que le restaurant puisse confirmer.',
            'nombre_personnes' => 'Une réservation ne peut pas dépasser 20 personnes.',
        ]);
        $this->assertDatabaseCount('reservations', 0);
    }

    /**
     * Rouvre le formulaire de réservation avec ses erreurs, sans les mêler à celles de la commande.
     */
    public function test_reservation_errors_reopen_the_reservation_form(): void
    {
        $table = RestaurantTable::factory()->create();
        $this->post($this->pageUrl($table).'/reservations', $this->reservationForm(['telephone' => '']));

        $response = $this->get($this->pageUrl($table));

        $response->assertOk()->assertSee('Indiquez un numéro de téléphone pour que le restaurant puisse confirmer.');
        $this->assertMatchesRegularExpression('/<details\s+open\s*>/', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), 'alerte alerte-erreur'));
    }

    /**
     * Partage la limite de dix envois par minute des commandes et des appels de la table.
     */
    public function test_reservation_requests_share_the_qr_throttle(): void
    {
        $table = RestaurantTable::factory()->create();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->post($this->pageUrl($table).'/appels', ['type' => 'serveur'])->assertRedirect();
        }

        $response = $this->post($this->pageUrl($table).'/reservations', $this->reservationForm());

        $response->assertTooManyRequests();
        $this->assertDatabaseCount('reservations', 0);
    }
}
