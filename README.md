# Furaha Restaurant — API

Backend de l'application **Furaha Restaurant** : l'API utilisée par l'app mobile Flutter du personnel, la page web publique ouverte par le QR code de chaque table, le temps réel et les documents PDF (tickets, factures, rapports).

| Élément | Technologie |
| --- | --- |
| API | Laravel 13, PHP 8.3, Sanctum (tokens), routes sous `/api/v1` |
| Base de données | MySQL ou MariaDB |
| Temps réel | Laravel Reverb (WebSocket) et la file d'attente |
| PDF | Dompdf |
| Documentation de l'API | Scramble, sur `/docs/api` (environnement local uniquement) |

## Prérequis

- PHP 8.3 avec les extensions `bcmath`, `ctype`, `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml` et `zip`.
- Composer 2.
- MySQL 8 ou MariaDB 10.6 et plus (XAMPP convient sur Windows).

Sous XAMPP, `gd` doit être activée dans `php.ini` : retirer le `;` devant `extension=gd`, puis redémarrer Apache.

## Installation

```bash
git clone https://github.com/Josuewatelaninwa/restaurant-api.git
cd restaurant-api
composer install
cp .env.example .env
php artisan key:generate
```

Créer ensuite une base vide, par exemple `restaurant_db`, en `utf8mb4`.

## Configuration du fichier .env

Les clés les plus importantes :

| Clé | Rôle |
| --- | --- |
| `APP_URL` | adresse du serveur vue par les téléphones, par exemple `http://192.168.1.10:8000`. Elle sert aussi à construire les adresses des photos et des QR codes : jamais `localhost` si des téléphones se connectent. |
| `DB_*` | connexion à la base MySQL |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | identifiants du serveur temps réel. N'importe quelles valeurs aléatoires, par exemple `php -r "echo bin2hex(random_bytes(16));"`. La clé publique est aussi à mettre dans la configuration de l'app Flutter. |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | adresse du serveur Reverb, vue par Laravel et par l'app |
| `RESTAURANT_*` | nom, adresse, téléphone, devise, mentions légales des factures, règles des réservations |
| `SANCTUM_TOKEN_EXPIRATION` | durée de validité d'une connexion de l'app, en minutes (720 = 12 heures) |
| `TRUSTED_PROXIES` | vide sur le PC ; en production, adresse du proxy placé devant l'application |

`RESTAURANT_INVOICE_LEGAL_MENTIONS` (RCCM, Id. Nat., NIF) doit être renseignée avant la première facture : chaque facture émise est figée et ne changera plus.

## Base de données

```bash
php artisan migrate
php artisan storage:link
```

Pour le développement seulement, des données de démonstration (comptes, menu, tables) :

```bash
php artisan db:seed
```

## Lancer l'application en local

Trois terminaux sont nécessaires, chacun ouvert dans le dossier du projet :

```bash
# 1. L'API et la page QR, accessibles depuis les téléphones du même Wi-Fi
php artisan serve --host=0.0.0.0 --port=8000

# 2. Le serveur temps réel
php artisan reverb:start

# 3. La file d'attente : sans elle, aucun écran ne se met à jour en temps réel
php artisan queue:work
```

Sous Windows, le port 8000 (et 8080 pour Reverb) doit être autorisé dans le pare-feu pour le réseau privé.

## Comptes de démonstration

Créés par `php artisan db:seed`, **réservés au développement**. Ils partagent un même mot de passe, défini dans `database/seeders/DatabaseSeeder.php` et donc lisible dans ce dépôt public.

| E-mail | Rôle |
| --- | --- |
| `admin@resto.test` | admin |
| `serveur@resto.test` | serveur |
| `cuisinier@resto.test` | cuisinier |
| `caissier@resto.test` | caissier |

En production, le seeder refuse de s'exécuter. Le premier administrateur se crée avec :

```bash
php artisan admin:create
```

## Tests

Les tests utilisent une base SQLite en mémoire : ils ne touchent jamais à la base MySQL.

```bash
php artisan test
vendor/bin/pint
```

GitHub Actions lance les tests, la vérification de mise en forme et `composer audit` à chaque pull request et à chaque push sur `main`.

## Mise en production

Voir [docs/DEPLOIEMENT.md](docs/DEPLOIEMENT.md) : serveur Ubuntu, HTTPS, processus permanents, tâche planifiée et sauvegardes.

## Organisation du code

| Dossier | Contenu |
| --- | --- |
| `app/Http/Controllers` | réception des requêtes de l'API et de la page QR |
| `app/Http/Requests` | validations, avec messages en français |
| `app/Http/Resources` | mise en forme des réponses JSON |
| `app/Services` | règles métier : commandes, paiements, factures, PDF, statistiques, images |
| `app/Events` | événements temps réel diffusés par Reverb |
| `resources/views/pdf`, `resources/views/qr` | documents PDF et page QR des clients |
| `tests/Feature` | tests de chaque route |
