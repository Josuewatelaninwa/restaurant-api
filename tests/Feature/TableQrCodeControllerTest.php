<?php

namespace Tests\Feature;

use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableQrCodeControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Retourne un token Sanctum utilisable par les requêtes de test.
     */
    private function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /**
     * Télécharge pour l'administrateur la feuille PDF des QR codes, prête à imprimer.
     */
    public function test_admin_downloads_the_printable_qr_code_sheet(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        RestaurantTable::factory()->count(3)->create();

        $response = $this->withToken($this->tokenFor($admin))->get('/api/v1/tables/qr-codes');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeaderContains('Content-Disposition', 'qr-codes-tables.pdf');
        $this->assertSame('%PDF', substr((string) $response->getContent(), 0, 4));
    }

    /**
     * Retourne l'image SVG du QR code d'une table.
     */
    public function test_admin_gets_the_svg_qr_code_of_a_table(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create();

        $response = $this->withToken($this->tokenFor($admin))->get('/api/v1/tables/'.$table->id.'/qr-code');

        $response->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', (string) $response->getContent());
    }

    /**
     * Remplace le QR code d'une table : l'ancien jeton disparaît et la nouvelle adresse est renvoyée.
     */
    public function test_regenerating_a_qr_code_replaces_the_previous_token(): void
    {
        config(['app.url' => 'https://resto.test']);
        $admin = User::factory()->create(['role' => 'admin']);
        $table = RestaurantTable::factory()->create();
        $previousToken = $table->qr_token;

        $response = $this->withToken($this->tokenFor($admin))
            ->postJson('/api/v1/tables/'.$table->id.'/qr-code/regenerate');

        $newToken = $table->refresh()->qr_token;
        $response->assertOk()->assertJsonPath('data.qr_url', 'https://resto.test/t/'.$newToken);
        $this->assertNotSame($previousToken, $newToken);
        $this->assertDatabaseMissing('restaurant_tables', ['qr_token' => $previousToken]);
    }

    /**
     * Interdit à un serveur de remplacer le QR code d'une table.
     */
    public function test_server_cannot_regenerate_a_qr_code_and_receives_403(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);
        $table = RestaurantTable::factory()->create();
        $previousToken = $table->qr_token;

        $response = $this->withToken($this->tokenFor($server))
            ->postJson('/api/v1/tables/'.$table->id.'/qr-code/regenerate');

        $response->assertForbidden()->assertJsonPath('message', 'Accès interdit.');
        $this->assertSame($previousToken, $table->refresh()->qr_token);
    }

    /**
     * Interdit à un serveur de télécharger la feuille des QR codes.
     */
    public function test_server_cannot_download_the_qr_code_sheet_and_receives_403(): void
    {
        $server = User::factory()->create(['role' => 'serveur']);

        $response = $this->withToken($this->tokenFor($server))->getJson('/api/v1/tables/qr-codes');

        $response->assertForbidden();
    }
}
