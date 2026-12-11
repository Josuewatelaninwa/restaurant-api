<?php

namespace Tests\Feature;

use App\Events\ReservationCreated;
use App\Events\ReservationStatusChanged;
use App\Models\Reservation;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReservationControllerTest extends TestCase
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
     * Retourne un token Sanctum utilisable par les requêtes de test.
     */
    private function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /**
     * Retourne le token d'un membre du personnel ayant le rôle donné.
     */
    private function tokenForRole(string $role): string
    {
        return $this->tokenFor(User::factory()->create(['role' => $role]));
    }

    /**
     * Retourne une réservation valide saisie par le personnel, complétée par les valeurs données.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function reservationPayload(array $overrides = []): array
    {
        return [
            'nom_client' => 'Awa Mukendi',
            'telephone' => '+243 990 000 111',
            'date_heure' => '2026-12-20 19:30',
            'nombre_personnes' => 4,
            'note' => 'Anniversaire',
            ...$overrides,
        ];
    }

    /**
     * Fournit les rôles qui gèrent les réservations.
     *
     * @return array<string, array{string}>
     */
    public static function rolesManagingReservations(): array
    {
        return [
            'serveur' => ['serveur'],
            'administrateur' => ['admin'],
        ];
    }

    /**
     * Fournit les rôles qui n'ont pas accès aux réservations.
     *
     * @return array<string, array{string}>
     */
    public static function rolesWithoutReservations(): array
    {
        return [
            'cuisinier' => ['cuisinier'],
            'caissier' => ['caissier'],
        ];
    }

    /**
     * Fournit les statuts qui bloquent une table sur leur créneau.
     *
     * @return array<string, array{string}>
     */
    public static function statusesHoldingTheTable(): array
    {
        return [
            'confirmée' => ['confirmee'],
            'honorée' => ['honoree'],
        ];
    }

    /**
     * Fournit les changements de statut autorisés : statut de départ, action et statut obtenu.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function allowedTransitions(): array
    {
        return [
            'annuler une demande' => ['demandee', 'cancel', 'annulee'],
            'annuler une réservation confirmée' => ['confirmee', 'cancel', 'annulee'],
            'honorer une réservation confirmée' => ['confirmee', 'honor', 'honoree'],
        ];
    }

    /**
     * Fournit les changements de statut interdits : statut de départ, action et message attendu.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function forbiddenTransitions(): array
    {
        return [
            'honorer une demande' => ['demandee', 'honor', 'Une réservation demandée ne peut pas devenir honorée.'],
            'confirmer une réservation annulée' => ['annulee', 'confirm', 'Une réservation annulée ne peut pas devenir confirmée.'],
            'annuler une réservation annulée' => ['annulee', 'cancel', 'Une réservation annulée ne peut pas devenir annulée.'],
            'annuler une réservation honorée' => ['honoree', 'cancel', 'Une réservation honorée ne peut pas devenir annulée.'],
            'confirmer deux fois' => ['confirmee', 'confirm', 'Une réservation confirmée ne peut pas devenir confirmée.'],
        ];
    }

    /**
     * Retourne 401 sans token, sans redirection HTML.
     */
    public function test_reservation_index_returns_json_401_without_a_token(): void
    {
        $response = $this->getJson('/api/v1/reservations');

        $response->assertUnauthorized();
    }

    /**
     * Ouvre la liste des réservations aux serveurs et aux administrateurs.
     */
    #[DataProvider('rolesManagingReservations')]
    public function test_waiters_and_admins_can_list_reservations(string $role): void
    {
        Reservation::factory()->create();

        $response = $this->withToken($this->tokenForRole($role))->getJson('/api/v1/reservations');

        $response->assertOk()->assertJsonCount(1, 'data');
    }

    /**
     * Refuse avec 403 la liste, la création et la confirmation aux cuisiniers et caissiers.
     */
    #[DataProvider('rolesWithoutReservations')]
    public function test_cooks_and_cashiers_cannot_manage_reservations_and_receive_403(string $role): void
    {
        $token = $this->tokenForRole($role);
        $reservation = Reservation::factory()->create();
        $table = RestaurantTable::factory()->create();

        $this->withToken($token)->getJson('/api/v1/reservations')->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/reservations', $this->reservationPayload())->assertForbidden();
        $this->withToken($token)
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/confirm', ['restaurant_table_id' => $table->id])
            ->assertForbidden();
        $this->assertDatabaseCount('reservations', 1);
    }

    /**
     * Filtre par jour à l'heure du restaurant et par statut, de la plus proche à la plus lointaine.
     */
    public function test_index_filters_by_restaurant_day_and_status_in_chronological_order(): void
    {
        $lateEvening = Reservation::factory()->confirmed()->create(['date_heure' => '2026-12-20 23:30:00']);
        $evening = Reservation::factory()->confirmed()->create(['date_heure' => '2026-12-20 21:00:00']);
        $earlyEvening = Reservation::factory()->confirmed()->create(['date_heure' => '2026-12-20 19:00:00']);
        Reservation::factory()->create(['date_heure' => '2026-12-20 20:00:00']);
        Reservation::factory()->confirmed()->create(['date_heure' => '2026-12-21 00:30:00']);

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->getJson('/api/v1/reservations?date=2026-12-20&statut=confirmee');

        $response->assertOk();
        $this->assertSame(
            [$earlyEvening->id, $evening->id, $lateEvening->id],
            array_column($response->json('data'), 'id'),
        );
    }

    /**
     * Refuse un statut inconnu dans le filtre.
     */
    public function test_index_rejects_an_unknown_status_filter(): void
    {
        $response = $this->withToken($this->tokenForRole('serveur'))
            ->getJson('/api/v1/reservations?statut=confirmee,inconnu');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['statut' => 'Une ou plusieurs valeurs du filtre de statut sont invalides.']);
    }

    /**
     * Retourne exactement les champs du contrat, avec les heures du restaurant et leur décalage.
     */
    public function test_show_returns_the_reservation_contract_in_restaurant_time(): void
    {
        $table = RestaurantTable::factory()->create(['numero' => 4]);
        $reservation = Reservation::factory()->confirmed($table)->create([
            'nom_client' => 'Awa Mukendi',
            'telephone' => '+243 990 000 111',
            'date_heure' => '2026-12-20 19:30:00',
            'nombre_personnes' => 4,
            'note' => 'Anniversaire',
        ]);

        $response = $this->withToken($this->tokenForRole('serveur'))->getJson('/api/v1/reservations/'.$reservation->id);

        $response->assertOk()
            ->assertExactJsonStructure([
                'data' => [
                    'id',
                    'nom_client',
                    'telephone',
                    'date_heure',
                    'fin_prevue',
                    'nombre_personnes',
                    'note',
                    'statut',
                    'origine',
                    'table' => ['id', 'numero'],
                    'created_at',
                ],
            ])
            ->assertJsonPath('data.nom_client', 'Awa Mukendi')
            ->assertJsonPath('data.telephone', '+243 990 000 111')
            ->assertJsonPath('data.date_heure', '2026-12-20T19:30:00+02:00')
            ->assertJsonPath('data.fin_prevue', '2026-12-20T21:30:00+02:00')
            ->assertJsonPath('data.nombre_personnes', 4)
            ->assertJsonPath('data.statut', 'confirmee')
            ->assertJsonPath('data.origine', 'qr')
            ->assertJsonPath('data.table', ['id' => $table->id, 'numero' => 4]);
    }

    /**
     * Enregistre une réservation du personnel sans table comme une demande, et la diffuse au personnel.
     */
    public function test_staff_reservation_without_a_table_awaits_confirmation_and_is_broadcast(): void
    {
        Event::fake([ReservationCreated::class]);

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->postJson('/api/v1/reservations', $this->reservationPayload());

        $response->assertCreated()
            ->assertJsonPath('data.statut', 'demandee')
            ->assertJsonPath('data.origine', 'personnel')
            ->assertJsonPath('data.table', null)
            ->assertJsonPath('data.date_heure', '2026-12-20T19:30:00+02:00');
        Event::assertDispatched(ReservationCreated::class, function (ReservationCreated $event): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastOn()[0]->name === 'private-reservations'
                && $event->broadcastAs() === 'reservation.creee'
                && $payload['reservation']['nom_client'] === 'Awa Mukendi'
                && $payload['reservation']['statut'] === 'demandee';
        });
    }

    /**
     * Confirme d'emblée une réservation du personnel quand une table libre est donnée.
     */
    public function test_staff_reservation_with_a_free_table_is_confirmed_immediately(): void
    {
        $table = RestaurantTable::factory()->create(['numero' => 6]);

        $response = $this->withToken($this->tokenForRole('admin'))
            ->postJson('/api/v1/reservations', $this->reservationPayload(['restaurant_table_id' => $table->id]));

        $response->assertCreated()
            ->assertJsonPath('data.statut', 'confirmee')
            ->assertJsonPath('data.table.numero', 6);
    }

    /**
     * Refuse avec 409 une réservation du personnel sur une table déjà réservée à un créneau qui chevauche.
     */
    public function test_staff_reservation_on_an_already_reserved_table_returns_409(): void
    {
        $table = RestaurantTable::factory()->create(['numero' => 4]);
        Reservation::factory()->confirmed($table)->create(['date_heure' => '2026-12-20 19:00:00']);

        $response = $this->withToken($this->tokenForRole('serveur'))->postJson('/api/v1/reservations', $this->reservationPayload([
            'date_heure' => '2026-12-20 20:00',
            'restaurant_table_id' => $table->id,
        ]));

        $response->assertConflict()
            ->assertJsonPath('message', 'La table n° 4 est déjà réservée sur un créneau qui chevauche celui-ci.');
        $this->assertDatabaseCount('reservations', 1);
    }

    /**
     * Refuse une date déjà passée.
     */
    public function test_reservation_in_the_past_is_rejected(): void
    {
        $response = $this->withToken($this->tokenForRole('serveur'))
            ->postJson('/api/v1/reservations', $this->reservationPayload(['date_heure' => '2026-12-10 11:00']));

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['date_heure' => 'La réservation doit être prévue dans le futur.']);
        $this->assertDatabaseCount('reservations', 0);
    }

    /**
     * Refuse une réservation prévue plus de 60 jours à l'avance.
     */
    public function test_reservation_more_than_60_days_ahead_is_rejected(): void
    {
        $response = $this->withToken($this->tokenForRole('serveur'))
            ->postJson('/api/v1/reservations', $this->reservationPayload(['date_heure' => '2027-02-09 10:00']));

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['date_heure' => 'Une réservation ne peut pas être prévue plus de 60 jours à l’avance.']);
    }

    /**
     * Accepte une réservation le soir du dernier jour autorisé.
     */
    public function test_reservation_on_the_last_allowed_day_is_accepted(): void
    {
        $response = $this->withToken($this->tokenForRole('serveur'))
            ->postJson('/api/v1/reservations', $this->reservationPayload(['date_heure' => '2027-02-08 22:00']));

        $response->assertCreated();
    }

    /**
     * Convertit une heure envoyée en UTC à l'heure du restaurant (Africa/Lubumbashi, UTC+2).
     */
    public function test_utc_date_time_is_stored_and_returned_in_restaurant_time(): void
    {
        $response = $this->withToken($this->tokenForRole('serveur'))
            ->postJson('/api/v1/reservations', $this->reservationPayload(['date_heure' => '2026-12-20T17:30:00Z']));

        $response->assertCreated()->assertJsonPath('data.date_heure', '2026-12-20T19:30:00+02:00');
        $this->assertDatabaseHas('reservations', ['date_heure' => '2026-12-20 19:30:00']);
    }

    /**
     * Refuse une date illisible ou impossible.
     */
    public function test_unreadable_date_time_is_rejected(): void
    {
        $token = $this->tokenForRole('serveur');

        foreach (['demain soir', '2027-02-31 19:00', '2026-12-20 25:00'] as $dateTime) {
            $this->withToken($token)
                ->postJson('/api/v1/reservations', $this->reservationPayload(['date_heure' => $dateTime]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors([
                    'date_heure' => 'La date et l’heure de la réservation sont invalides (format attendu : AAAA-MM-JJ HH:MM).',
                ]);
        }

        $this->assertDatabaseCount('reservations', 0);
    }

    /**
     * Refuse un nombre de personnes hors de 1 à 20.
     */
    public function test_people_count_outside_1_to_20_is_rejected(): void
    {
        $token = $this->tokenForRole('serveur');

        $this->withToken($token)
            ->postJson('/api/v1/reservations', $this->reservationPayload(['nombre_personnes' => 0]))
            ->assertJsonValidationErrors(['nombre_personnes' => 'La réservation doit concerner au moins 1 personne.']);
        $this->withToken($token)
            ->postJson('/api/v1/reservations', $this->reservationPayload(['nombre_personnes' => 21]))
            ->assertJsonValidationErrors(['nombre_personnes' => 'Une réservation ne peut pas dépasser 20 personnes.']);
    }

    /**
     * Confirme une demande en lui attribuant une table.
     */
    public function test_confirming_a_request_assigns_the_table(): void
    {
        $table = RestaurantTable::factory()->create(['numero' => 3]);
        $reservation = Reservation::factory()->create();

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/confirm', ['restaurant_table_id' => $table->id]);

        $response->assertOk()
            ->assertJsonPath('data.statut', 'confirmee')
            ->assertJsonPath('data.table.numero', 3);
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'statut' => 'confirmee',
            'restaurant_table_id' => $table->id,
        ]);
    }

    /**
     * Exige la table à attribuer.
     */
    public function test_confirming_without_a_table_is_rejected(): void
    {
        $reservation = Reservation::factory()->create();

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/confirm', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['restaurant_table_id' => 'Choisissez la table attribuée à la réservation.']);
    }

    /**
     * Refuse avec 409 une table déjà prise par une réservation confirmée ou honorée sur un créneau qui chevauche.
     */
    #[DataProvider('statusesHoldingTheTable')]
    public function test_confirming_with_an_overlapping_table_returns_409(string $status): void
    {
        $table = RestaurantTable::factory()->create(['numero' => 4]);
        Reservation::factory()->for($table)->create(['statut' => $status, 'date_heure' => '2026-12-20 19:30:00']);
        $reservation = Reservation::factory()->create(['date_heure' => '2026-12-20 20:30:00']);

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/confirm', ['restaurant_table_id' => $table->id]);

        $response->assertConflict()
            ->assertJsonPath('message', 'La table n° 4 est déjà réservée sur un créneau qui chevauche celui-ci.');
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'statut' => 'demandee',
            'restaurant_table_id' => null,
        ]);
    }

    /**
     * Ne compte pas une réservation annulée : sa table est de nouveau libre sur le créneau.
     */
    public function test_cancelled_reservation_does_not_block_its_table(): void
    {
        $table = RestaurantTable::factory()->create();
        Reservation::factory()->for($table)->cancelled()->create(['date_heure' => '2026-12-20 19:30:00']);
        $reservation = Reservation::factory()->create(['date_heure' => '2026-12-20 19:30:00']);

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/confirm', ['restaurant_table_id' => $table->id]);

        $response->assertOk()->assertJsonPath('data.statut', 'confirmee');
    }

    /**
     * Accepte deux réservations qui se suivent : la seconde commence à la fin des 2 heures de la première.
     */
    public function test_back_to_back_reservations_on_the_same_table_are_allowed(): void
    {
        $table = RestaurantTable::factory()->create();
        Reservation::factory()->confirmed($table)->create(['date_heure' => '2026-12-20 19:00:00']);
        $reservation = Reservation::factory()->create(['date_heure' => '2026-12-20 21:00:00']);

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/confirm', ['restaurant_table_id' => $table->id]);

        $response->assertOk()->assertJsonPath('data.statut', 'confirmee');
    }

    /**
     * Applique la durée réglée dans config/restaurant.php pour détecter les chevauchements.
     */
    public function test_reservation_duration_comes_from_the_configuration(): void
    {
        config(['restaurant.reservation_duration_minutes' => 60]);
        $table = RestaurantTable::factory()->create();
        Reservation::factory()->confirmed($table)->create(['date_heure' => '2026-12-20 19:00:00']);
        $reservation = Reservation::factory()->create(['date_heure' => '2026-12-20 20:00:00']);

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/confirm', ['restaurant_table_id' => $table->id]);

        $response->assertOk()->assertJsonPath('data.fin_prevue', '2026-12-20T21:00:00+02:00');
    }

    /**
     * Applique les changements de statut autorisés.
     */
    #[DataProvider('allowedTransitions')]
    public function test_allowed_status_changes_are_applied(string $status, string $action, string $expectedStatus): void
    {
        $reservation = Reservation::factory()->create([
            'statut' => $status,
            'restaurant_table_id' => $status === 'confirmee' ? RestaurantTable::factory() : null,
        ]);

        $response = $this->withToken($this->tokenForRole('serveur'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/'.$action);

        $response->assertOk()->assertJsonPath('data.statut', $expectedStatus);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'statut' => $expectedStatus]);
    }

    /**
     * Refuse avec 409 les changements de statut interdits, sans modifier la réservation.
     */
    #[DataProvider('forbiddenTransitions')]
    public function test_forbidden_status_changes_return_409(string $status, string $action, string $expectedMessage): void
    {
        $table = RestaurantTable::factory()->create();
        $reservation = Reservation::factory()->create(['statut' => $status]);

        $response = $this->withToken($this->tokenForRole('admin'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/'.$action, ['restaurant_table_id' => $table->id]);

        $response->assertConflict()->assertJsonPath('message', $expectedMessage);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'statut' => $status]);
    }

    /**
     * Changements de statut diffusés en temps réel : statut de départ, action, statut d'arrivée.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function broadcastStatusChanges(): array
    {
        return [
            'confirmer une demande' => ['demandee', 'confirm', 'confirmee'],
            'annuler une réservation confirmée' => ['confirmee', 'cancel', 'annulee'],
            'honorer une réservation confirmée' => ['confirmee', 'honor', 'honoree'],
        ];
    }

    /**
     * Diffuse au personnel la réservation confirmée, annulée ou honorée, avec son ancien statut.
     */
    #[DataProvider('broadcastStatusChanges')]
    public function test_status_change_is_broadcast_with_the_previous_status(
        string $status,
        string $action,
        string $expectedStatus,
    ): void {
        Event::fake([ReservationStatusChanged::class]);
        $table = RestaurantTable::factory()->create();
        $reservation = Reservation::factory()->create([
            'nom_client' => 'Awa Mukendi',
            'statut' => $status,
            'restaurant_table_id' => $status === 'confirmee' ? $table->id : null,
        ]);

        $this->withToken($this->tokenForRole('serveur'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/'.$action, ['restaurant_table_id' => $table->id])
            ->assertOk();

        Event::assertDispatchedTimes(ReservationStatusChanged::class, 1);
        Event::assertDispatched(
            ReservationStatusChanged::class,
            function (ReservationStatusChanged $event) use ($reservation, $status, $expectedStatus, $table): bool {
                $payload = $event->broadcastWith();

                return $event->broadcastOn()[0]->name === 'private-reservations'
                    && $event->broadcastAs() === 'reservation.statut-modifie'
                    && $payload['reservation']['id'] === $reservation->id
                    && $payload['reservation']['statut'] === $expectedStatus
                    && $payload['reservation']['table']['id'] === $table->id
                    && $payload['ancien_statut'] === $status;
            },
        );
    }

    /**
     * Ne diffuse rien quand le changement de statut est refusé.
     */
    public function test_refused_status_change_is_not_broadcast(): void
    {
        Event::fake([ReservationStatusChanged::class]);
        $reservation = Reservation::factory()->create(['statut' => 'annulee']);

        $this->withToken($this->tokenForRole('admin'))
            ->patchJson('/api/v1/reservations/'.$reservation->id.'/cancel')
            ->assertConflict();

        Event::assertNotDispatched(ReservationStatusChanged::class);
    }
}
