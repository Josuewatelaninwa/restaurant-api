<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdministratorCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD_QUESTION = 'Mot de passe (8 caractères au moins, avec une lettre et un chiffre)';

    /**
     * Crée un administrateur actif avec un mot de passe haché.
     */
    public function test_command_creates_an_active_administrator(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Nom', 'Awa Mutombo')
            ->expectsQuestion('E-mail', 'awa@furaha.test')
            ->expectsQuestion(self::PASSWORD_QUESTION, 'Furaha2026')
            ->expectsQuestion('Confirmez le mot de passe', 'Furaha2026')
            ->expectsOutput('Administrateur créé : awa@furaha.test.')
            ->assertSuccessful();

        $administrator = User::query()->where('email', 'awa@furaha.test')->sole();
        $this->assertSame('admin', $administrator->role);
        $this->assertTrue($administrator->actif);
        $this->assertTrue(Hash::check('Furaha2026', $administrator->password));
    }

    /**
     * Refuse un mot de passe trop faible ou un e-mail déjà pris, sans rien créer.
     */
    public function test_command_refuses_invalid_answers_and_creates_nothing(): void
    {
        User::factory()->create(['email' => 'pris@furaha.test']);

        $this->artisan('admin:create')
            ->expectsQuestion('Nom', 'Awa Mutombo')
            ->expectsQuestion('E-mail', 'pris@furaha.test')
            ->expectsQuestion(self::PASSWORD_QUESTION, 'furaha')
            ->expectsQuestion('Confirmez le mot de passe', 'furaha')
            ->expectsOutput('Cette adresse e-mail est déjà utilisée.')
            ->expectsOutput('Le mot de passe doit contenir au moins 8 caractères.')
            ->expectsOutput('Le mot de passe doit contenir au moins un chiffre.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('users', ['role' => 'admin']);
    }
}
