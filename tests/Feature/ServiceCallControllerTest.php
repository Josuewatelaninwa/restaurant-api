<?php

namespace Tests\Feature;

use App\Events\ServiceCallHandled;
use App\Models\RestaurantTable;
use App\Models\ServiceCall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ServiceCallControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fournit les rôles qui reçoivent les appels des clients.
     *
     * @return array<string, array{string}>
     */
    public static function rolesReceivingCalls(): array
    {
        return [
            'serveur' => ['serveur'],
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
     * Retourne 401 sans token pour la liste des appels.
     */
    public function test_service_call_index_returns_401_without_a_token(): void
    {
        $response = $this->getJson('/api/v1/service-calls');

        $response->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    /**
     * Liste les appels en attente, du plus ancien au plus récent, sans les appels déjà traités.
     */
    #[DataProvider('rolesReceivingCalls')]
    public function test_pending_calls_are_listed_oldest_first(string $role): void
    {
        $staffMember = User::factory()->create(['role' => $role]);
        $table = RestaurantTable::factory()->create(['numero' => 4]);
        $this->travelTo('2026-12-03 12:00:00');
        $oldestCall = ServiceCall::factory()->for($table)->create(['type' => 'addition']);
        $this->travelTo('2026-12-03 12:05:00');
        $newestCall = ServiceCall::factory()->for($table)->create();
        ServiceCall::factory()->handledBy(User::factory()->create())->create();

        $response = $this->withToken($this->tokenFor($staffMember))->getJson('/api/v1/service-calls');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $oldestCall->id)
            ->assertJsonPath('data.0.type', 'addition')
            ->assertJsonPath('data.0.table.numero', 4)
            ->assertJsonPath('data.1.id', $newestCall->id);
    }

    /**
     * Liste les appels déjà traités avec le membre du personnel qui les a pris en charge.
     */
    public function test_handled_calls_are_listed_with_the_statut_filter(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $server = User::factory()->create(['role' => 'serveur', 'name' => 'Koffi']);
        $handledCall = ServiceCall::factory()->handledBy($server)->create();
        ServiceCall::factory()->create();

        $response = $this->withToken($this->tokenFor($admin))->getJson('/api/v1/service-calls?statut=traite');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $handledCall->id)
            ->assertJsonPath('data.0.traite_par.nom', 'Koffi');
    }

    /**
     * Interdit au cuisinier de consulter les appels des clients.
     */
    public function test_cook_cannot_list_service_calls_and_receives_403(): void
    {
        $cook = User::factory()->create(['role' => 'cuisinier']);

        $response = $this->withToken($this->tokenFor($cook))->getJson('/api/v1/service-calls');

        $response->assertForbidden()->assertJsonPath('message', 'Accès interdit.');
    }

    /**
     * Prend en charge un appel en attente et enregistre qui l'a traité, et quand.
     */
    public function test_staff_member_can_handle_a_pending_call(): void
    {
        $this->freezeSecond();
        $server = User::factory()->create(['role' => 'serveur']);
        $serviceCall = ServiceCall::factory()->create();

        $response = $this->withToken($this->tokenFor($server))
            ->patchJson('/api/v1/service-calls/'.$serviceCall->id.'/handle');

        $response->assertOk()
            ->assertJsonPath('data.statut', 'traite')
            ->assertJsonPath('data.traite_par.id', $server->id);
        $this->assertDatabaseHas('service_calls', [
            'id' => $serviceCall->id,
            'statut' => 'traite',
            'traite_par_id' => $server->id,
            'traite_at' => now()->toDateTimeString(),
        ]);
    }

    /**
     * Refuse avec 409 un appel déjà pris en charge, sans changer qui l'a traité.
     */
    public function test_handling_an_already_handled_call_returns_409(): void
    {
        $firstServer = User::factory()->create(['role' => 'serveur']);
        $secondServer = User::factory()->create(['role' => 'serveur']);
        $serviceCall = ServiceCall::factory()->handledBy($firstServer)->create();

        $response = $this->withToken($this->tokenFor($secondServer))
            ->patchJson('/api/v1/service-calls/'.$serviceCall->id.'/handle');

        $response->assertConflict()->assertJsonPath('message', 'Cet appel a déjà été pris en charge.');
        $this->assertDatabaseHas('service_calls', ['id' => $serviceCall->id, 'traite_par_id' => $firstServer->id]);
    }

    /**
     * Interdit au cuisinier de prendre en charge un appel.
     */
    public function test_cook_cannot_handle_a_call_and_receives_403(): void
    {
        $cook = User::factory()->create(['role' => 'cuisinier']);
        $serviceCall = ServiceCall::factory()->create();

        $response = $this->withToken($this->tokenFor($cook))
            ->patchJson('/api/v1/service-calls/'.$serviceCall->id.'/handle');

        $response->assertForbidden();
        $this->assertDatabaseHas('service_calls', ['id' => $serviceCall->id, 'statut' => 'en_attente']);
    }

    /**
     * Diffuse « appel.traite » avec le membre du personnel qui a pris l'appel en charge.
     */
    public function test_handled_call_is_broadcast_on_the_calls_channel(): void
    {
        Event::fake([ServiceCallHandled::class]);
        $server = User::factory()->create(['role' => 'serveur']);
        $serviceCall = ServiceCall::factory()->create();

        $response = $this->withToken($this->tokenFor($server))
            ->patchJson('/api/v1/service-calls/'.$serviceCall->id.'/handle');

        $response->assertOk();
        Event::assertDispatched(ServiceCallHandled::class, function (ServiceCallHandled $event) use ($serviceCall, $server): bool {
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'appel.traite'
                && $event->broadcastOn()[0]->name === 'private-appels'
                && $payload['appel']['id'] === $serviceCall->id
                && $payload['appel']['statut'] === 'traite'
                && $payload['appel']['traite_par']['id'] === $server->id;
        });
    }
}
