<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomePageTest extends TestCase
{
    /**
     * Affiche le restaurant et son logo à l'adresse « / », à la place de la page de Laravel.
     */
    public function test_home_page_presents_the_restaurant(): void
    {
        config(['restaurant.name' => 'Furaha Restaurant', 'restaurant.address' => 'Goma, Nord-Kivu']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Furaha Restaurant')
            ->assertSee('Goma, Nord-Kivu')
            ->assertSee('brand/furaha-logo-compact-couleur-fond-clair.svg')
            ->assertSee('brand/furaha-logo-compact-couleur-fond-sombre.svg')
            ->assertSee('Scannez le QR code posé sur votre table')
            ->assertDontSee('Laravel');
    }

    /**
     * Échappe le nom du restaurant lu dans la configuration.
     */
    public function test_home_page_escapes_the_restaurant_name(): void
    {
        config(['restaurant.name' => '<script>alert(1)</script>']);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
