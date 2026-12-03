<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fournit les adresses de la page de documentation et du document OpenAPI.
     *
     * @return array<string, array{string}>
     */
    public static function documentationUrls(): array
    {
        return [
            'page de documentation' => ['/docs/api'],
            'document OpenAPI' => ['/docs/api.json'],
        ];
    }

    /**
     * Autorise l'accès à la documentation comme le ferait la porte viewApiDocs en production.
     */
    private function allowDocumentationAccess(): void
    {
        Gate::define('viewApiDocs', fn (?User $user = null): bool => true);
    }

    /**
     * Refuse l'accès à la documentation hors de l'environnement local tant qu'aucune porte ne l'autorise.
     */
    #[DataProvider('documentationUrls')]
    public function test_documentation_returns_403_outside_the_local_environment(string $url): void
    {
        $response = $this->get($url);

        $response->assertForbidden();
    }

    /**
     * Décrit les routes versionnées, le token Bearer exigé et la connexion publique.
     */
    public function test_documentation_describes_versioned_routes_and_bearer_authentication(): void
    {
        $this->allowDocumentationAccess();

        $response = $this->getJson('/docs/api.json');

        $response->assertOk()
            ->assertJsonPath('info.title', 'API Restaurant')
            ->assertJsonPath('components.securitySchemes.http.scheme', 'bearer')
            ->assertJsonPath('security', [['http' => []]])
            ->assertJsonPath('paths./login.post.security', [])
            ->assertJsonMissingPath('paths./users.get.security')
            ->assertJsonPath('paths./users.get.tags', ['Utilisateurs']);
        $this->assertStringEndsWith('/api/v1', $response->json('servers.0.url'));
        $this->assertArrayNotHasKey('/admin/ping', $response->json('paths'));
    }

    /**
     * Affiche la page de documentation lorsque l'accès est autorisé.
     */
    public function test_documentation_page_renders_when_access_is_allowed(): void
    {
        $this->allowDocumentationAccess();

        $response = $this->get('/docs/api');

        $response->assertOk()->assertSee('API Restaurant');
    }
}
