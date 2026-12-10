<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Reservation;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RestaurantTableControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fournit les rôles autorisés à consulter les tables.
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
     * Retourne un token Sanctum utilisable par les requêtes de test.
     */
    private function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /**
     * Retourne 401 sans token et sans redirection HTML pour la liste.
     */
    public function test_table_index_returns_json_401_without_a_token(): void
    {
        $response = $this->get('/api/v1/tables');

        $response->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    /**
     * Autorise chaque rôle connecté à consulter les tables.
     */
    #[DataProvider('connectedRoles')]
    public function test_table_index_returns_200_for_each_connected_role(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        RestaurantTable::factory()->create();

        $response = $this->withToken($this->tokenFor($user))->getJson('/api/v1/tables');

        $response->assertOk()->assertJsonCount(1, 'data');
    }

    /**
     * Retourne une table aux utilisateurs connectés via sa route de détail.
     */
    public function test_authenticated_user_can_show_a_table(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $table = RestaurantTable::factory()->create(['numero' => 12]);

        $response = $this->withToken($this->tokenFor($server))->getJson('/api/v1/tables/'.$table->id);

        $response->assertOk()
            ->assertJsonPath('data.id', $table->id)
            ->assertJsonPath('data.numero', 12);
    }

    /**
     * Crée une table pour un administrateur et retourne le statut HTTP 201.
     */
    public function test_admin_can_create_a_table_and_receives_201(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->postJson('/api/v1/tables', [
            'numero' => 15,
            'capacite' => 6,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.numero', 15)
            ->assertJsonPath('data.capacite', 6)
            ->assertJsonPath('data.statut', 'libre');

        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $response->json('data.id'),
            'numero' => 15,
            'capacite' => 6,
            'statut' => 'libre',
        ]);
    }

    /**
     * Refuse la création d'une table pour un utilisateur non administrateur.
     */
    public function test_server_cannot_create_a_table_and_receives_403(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);

        $response = $this->withToken($this->tokenFor($server))->postJson('/api/v1/tables', [
            'numero' => 16,
            'capacite' => 4,
        ]);

        $response->assertForbidden()->assertJsonPath('message', 'Accès interdit.');
        $this->assertDatabaseCount('restaurant_tables', 0);
    }

    /**
     * Refuse un numéro déjà utilisé et une capacité hors limites avec des erreurs françaises.
     */
    public function test_table_creation_validates_unique_number_and_capacity(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        RestaurantTable::factory()->create(['numero' => 7]);

        $response = $this->withToken($this->tokenFor($admin))->postJson('/api/v1/tables', [
            'numero' => 7,
            'capacite' => 51,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['numero', 'capacite'])
            ->assertJsonPath('errors.numero.0', 'Ce numéro de table est déjà utilisé.')
            ->assertJsonPath('errors.capacite.0', 'La capacité ne peut pas dépasser 50.');

        $this->assertDatabaseCount('restaurant_tables', 1);
    }

    /**
     * Modifie une table sans que son propre numéro déclenche l'unicité.
     */
    public function test_admin_can_update_a_table_without_changing_its_number(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create([
            'numero' => 8,
            'capacite' => 2,
            'statut' => 'libre',
        ]);

        $response = $this->withToken($this->tokenFor($admin))->patchJson('/api/v1/tables/'.$table->id, [
            'numero' => 8,
            'capacite' => 5,
            'statut' => 'occupee',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.numero', 8)
            ->assertJsonPath('data.capacite', 5)
            ->assertJsonPath('data.statut', 'occupee');
        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
            'numero' => 8,
            'capacite' => 5,
            'statut' => 'occupee',
        ]);
    }

    /**
     * Refuse la suppression d'une table liée à une commande avec un conflit 409.
     */
    public function test_admin_cannot_delete_a_table_linked_to_an_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create();
        Order::factory()->create(['restaurant_table_id' => $table->id]);

        $response = $this->withToken($this->tokenFor($admin))->deleteJson('/api/v1/tables/'.$table->id);

        $response->assertStatus(409)
            ->assertJsonPath(
                'message',
                'Cette table est liée à une ou plusieurs commandes et ne peut pas être supprimée.',
            );
        $this->assertModelExists($table);
    }

    /**
     * Supprime une table sans commande et retourne un message de succès.
     */
    public function test_admin_can_delete_a_table_without_orders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create();

        $response = $this->withToken($this->tokenFor($admin))->deleteJson('/api/v1/tables/'.$table->id);

        $response->assertOk()->assertJsonPath('message', 'Table supprimée.');
        $this->assertDatabaseMissing('restaurant_tables', ['id' => $table->id]);
    }

    /**
     * Refuse avec 409 la suppression d'une table attribuée à une réservation confirmée à venir.
     */
    public function test_admin_cannot_delete_a_table_with_an_upcoming_confirmed_reservation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create();
        Reservation::factory()->confirmed($table)->create(['date_heure' => now()->addDay()]);

        $response = $this->withToken($this->tokenFor($admin))->deleteJson('/api/v1/tables/'.$table->id);

        $response->assertConflict()->assertJsonPath(
            'message',
            'Cette table est attribuée à une ou plusieurs réservations confirmées à venir et ne peut pas être supprimée.',
        );
        $this->assertModelExists($table);
    }

    /**
     * Supprime une table dont les réservations sont passées ou annulées, en les détachant de la table.
     */
    public function test_past_or_cancelled_reservations_do_not_block_table_deletion(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create();
        $pastReservation = Reservation::factory()->honored($table)->create(['date_heure' => now()->subDays(2)]);
        Reservation::factory()->for($table)->cancelled()->create(['date_heure' => now()->addDay()]);

        $response = $this->withToken($this->tokenFor($admin))->deleteJson('/api/v1/tables/'.$table->id);

        $response->assertOk();
        $this->assertDatabaseHas('reservations', ['id' => $pastReservation->id, 'restaurant_table_id' => null]);
    }

    /**
     * Montre à l'administrateur l'adresse ouverte par le QR code de la table, construite depuis APP_URL.
     */
    public function test_admin_sees_the_qr_url_of_a_table(): void
    {
        config(['app.url' => 'https://resto.test']);
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create();

        $response = $this->withToken($this->tokenFor($admin))->getJson('/api/v1/tables/'.$table->id);

        $response->assertOk()->assertJsonPath('data.qr_url', 'https://resto.test/t/'.$table->qr_token);
    }

    /**
     * Cache l'adresse du QR code au reste du personnel.
     */
    public function test_server_does_not_see_the_qr_url_of_a_table(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $table = RestaurantTable::factory()->create();

        $response = $this->withToken($this->tokenFor($server))->getJson('/api/v1/tables/'.$table->id);

        $response->assertOk()->assertJsonMissingPath('data.qr_url');
    }

    /**
     * Attribue un jeton de QR code unique à une table créée par l'administrateur.
     */
    public function test_table_created_by_the_admin_receives_a_qr_token(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->withToken($this->tokenFor($admin))->postJson('/api/v1/tables', [
            'numero' => 42,
            'capacite' => 4,
        ]);

        $response->assertCreated();
        $this->assertSame(40, strlen((string) RestaurantTable::query()->where('numero', 42)->value('qr_token')));
    }
}
