<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Insère les données de démonstration de l'application, sauf en production.
     *
     * En production, rien n'est créé : les comptes de démonstration ont un mot de passe
     * écrit dans ce fichier, lisible dans le dépôt public.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Données de démonstration refusées en production : aucun compte, plat ni table n’a été créé.');
            $this->command?->line('Créez le premier administrateur avec « php artisan admin:create ».');

            return;
        }

        $motDePasse = Hash::make('password123');

        foreach ([
            ['name' => 'Administrateur', 'email' => 'admin@resto.test', 'role' => 'admin'],
            ['name' => 'Serveur', 'email' => 'serveur@resto.test', 'role' => 'serveur'],
            ['name' => 'Cuisinier', 'email' => 'cuisinier@resto.test', 'role' => 'cuisinier'],
            ['name' => 'Caissier', 'email' => 'caissier@resto.test', 'role' => 'caissier'],
        ] as $utilisateur) {
            User::factory()->create([
                ...$utilisateur,
                'password' => $motDePasse,
                'actif' => true,
            ]);
        }

        $categories = collect([
            'Entrées',
            'Plats principaux',
            'Desserts',
            'Boissons',
        ])->mapWithKeys(fn (string $nom): array => [
            $nom => Category::factory()->create(['nom' => $nom])->id,
        ]);

        foreach ([
            ['Entrées', 'Salade fraîcheur', 'Salade verte, tomates et vinaigrette maison.', 8.50],
            ['Entrées', 'Nems au poulet', 'Quatre nems croustillants servis avec leur sauce.', 9.00],
            ['Entrées', 'Soupe à l’oignon', 'Soupe gratinée au fromage et croûtons.', 7.50],
            ['Entrées', 'Bruschetta tomate basilic', 'Pain grillé, tomates fraîches et basilic.', 8.00],
            ['Plats principaux', 'Poulet rôti', 'Poulet rôti accompagné de pommes de terre.', 18.50],
            ['Plats principaux', 'Steak frites', 'Steak grillé, frites maison et salade.', 21.00],
            ['Plats principaux', 'Pavé de saumon', 'Saumon rôti, riz parfumé et légumes.', 22.50],
            ['Plats principaux', 'Risotto aux champignons', 'Riz crémeux, champignons et parmesan.', 17.00],
            ['Plats principaux', 'Burger maison', 'Bœuf, cheddar, salade et pain brioché.', 16.50],
            ['Plats principaux', 'Pâtes carbonara', 'Pâtes fraîches, crème, lardons et parmesan.', 15.00],
            ['Desserts', 'Tarte aux pommes', 'Tarte maison servie tiède.', 7.00],
            ['Desserts', 'Fondant au chocolat', 'Cœur coulant au chocolat noir.', 8.00],
            ['Desserts', 'Crème brûlée', 'Crème vanillée et fine couche caramélisée.', 7.50],
            ['Boissons', 'Jus d’orange pressé', 'Jus d’oranges fraîchement pressées.', 5.00],
            ['Boissons', 'Eau minérale', 'Bouteille d’eau minérale de 50 cl.', 3.50],
        ] as [$categorie, $nom, $description, $prix]) {
            MenuItem::factory()->create([
                'category_id' => $categories[$categorie],
                'nom' => $nom,
                'description' => $description,
                'prix' => $prix,
                'disponible' => true,
            ]);
        }

        foreach ([
            [1, 2],
            [2, 2],
            [3, 4],
            [4, 4],
            [5, 4],
            [6, 6],
            [7, 6],
            [8, 8],
        ] as [$numero, $capacite]) {
            RestaurantTable::factory()->create([
                'numero' => $numero,
                'capacite' => $capacite,
                'statut' => 'libre',
            ]);
        }
    }
}
