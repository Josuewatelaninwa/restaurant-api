<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\RestaurantTable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AnonymizeOldReservationsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-11 03:00:00'));
    }

    /**
     * Efface le nom et le téléphone des réservations de plus de 12 mois et garde tout le reste.
     */
    public function test_reservations_older_than_12_months_are_anonymized(): void
    {
        $table = RestaurantTable::factory()->create();
        $oldReservation = Reservation::factory()->honored($table)->create([
            'nom_client' => 'Awa Mukendi',
            'telephone' => '+243 990 000 111',
            'date_heure' => '2025-12-10 19:30:00',
            'nombre_personnes' => 4,
        ]);
        $recentReservation = Reservation::factory()->create([
            'nom_client' => 'Jean Kabila',
            'telephone' => '+243 990 000 222',
            'date_heure' => '2025-12-11 19:30:00',
        ]);

        $this->artisan('reservations:anonymize')
            ->expectsOutput('1 réservation(s) anonymisée(s).')
            ->assertSuccessful();

        $this->assertDatabaseHas('reservations', [
            'id' => $oldReservation->id,
            'nom_client' => 'Client anonymisé',
            'telephone' => 'Anonymisé',
            'statut' => 'honoree',
            'restaurant_table_id' => $table->id,
            'nombre_personnes' => 4,
        ]);
        $this->assertSame('2025-12-10 19:30:00', $oldReservation->refresh()->date_heure->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('reservations', [
            'id' => $recentReservation->id,
            'nom_client' => 'Jean Kabila',
            'telephone' => '+243 990 000 222',
        ]);
    }

    /**
     * Ne réécrit pas une réservation déjà anonymisée quand la commande est relancée.
     */
    public function test_running_the_command_again_changes_nothing(): void
    {
        Reservation::factory()->create(['date_heure' => '2024-06-01 12:00:00']);
        $this->artisan('reservations:anonymize')->assertSuccessful();

        $this->artisan('reservations:anonymize')
            ->expectsOutput('Aucune réservation à anonymiser.')
            ->assertSuccessful();
    }

    /**
     * Lance l'anonymisation chaque nuit à 3 h, sans chevauchement, via le planificateur.
     */
    public function test_anonymization_is_scheduled_every_night(): void
    {
        $scheduledEvents = array_filter(
            app(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'reservations:anonymize'),
        );

        $this->assertCount(1, $scheduledEvents);
        $scheduledEvent = array_values($scheduledEvents)[0];
        $this->assertSame('0 3 * * *', $scheduledEvent->expression);
        $this->assertTrue($scheduledEvent->withoutOverlapping);
    }
}
