<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiErrorMessagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Enregistre une route de test qui échoue de façon imprévue, sans écrire dans le journal.
     */
    private function registerFailingRoute(string $internalMessage): string
    {
        config(['logging.default' => 'null']);
        Route::middleware('api')->get('/api/v1/test-erreur-imprevue', fn () => throw new RuntimeException($internalMessage));

        return '/api/v1/test-erreur-imprevue';
    }

    /**
     * Répond en français à une adresse de l'API qui n'existe pas.
     */
    public function test_unknown_api_address_returns_a_french_404(): void
    {
        $this->getJson('/api/v1/adresse-inconnue')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Ressource introuvable.']);
    }

    /**
     * Répond en français à un enregistrement introuvable, sans dévoiler le nom du modèle.
     */
    public function test_missing_record_returns_a_french_404_without_the_model_name(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);

        $this->withToken($administrator->createToken('test')->plainTextToken)
            ->getJson('/api/v1/users/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Ressource introuvable.']);
    }

    /**
     * Répond en français à une méthode HTTP non prévue pour l'adresse.
     */
    public function test_wrong_http_method_returns_a_french_405(): void
    {
        $this->putJson('/api/v1/login')
            ->assertMethodNotAllowed()
            ->assertExactJson(['message' => 'Méthode non autorisée pour cette adresse.']);
    }

    /**
     * Répond en français au-delà de la limite de débit, avec le temps d'attente.
     */
    public function test_too_many_attempts_return_a_french_429_with_the_waiting_time(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'incorrect'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After', '60')
            ->assertExactJson(['message' => 'Trop de tentatives. Réessayez dans 60 secondes.']);
    }

    /**
     * Cache le détail d'une erreur imprévue en production et répond en français.
     */
    public function test_unexpected_error_returns_a_french_500_without_details_in_production(): void
    {
        config(['app.debug' => false]);
        $url = $this->registerFailingRoute('Détail interne secret');

        $this->getJson($url)
            ->assertInternalServerError()
            ->assertExactJson(['message' => 'Erreur interne du serveur. Réessayez plus tard.']);
    }

    /**
     * Garde le détail d'une erreur imprévue en mode debug, pour le développement.
     */
    public function test_unexpected_error_keeps_its_details_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        $url = $this->registerFailingRoute('Détail interne');

        $this->getJson($url)
            ->assertInternalServerError()
            ->assertJsonPath('message', 'Détail interne');
    }

    /**
     * Ne change pas les messages déjà en français des autres erreurs.
     */
    public function test_other_api_errors_keep_their_own_messages(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);

        $this->withToken($server->createToken('test')->plainTextToken)
            ->getJson('/api/v1/users')
            ->assertForbidden()
            ->assertExactJson(['message' => 'Accès interdit.']);
        $this->postJson('/api/v1/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'L’adresse e-mail est obligatoire.');
    }
}
