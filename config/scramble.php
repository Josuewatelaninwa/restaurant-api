<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\OpenApiVersion;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;

return [
    /*
     * Which routes to document. String or array form; use Scramble::routes() for custom selection.
     *
     * 'api_path' => [
     *     'include' => 'api',
     *     'exclude' => ['api/internal'],
     * ],
     *
     * Without *, patterns match path segments (api matches api and api/users, not apiary).
     * With *, Str::is is used (e.g. api/v*).
     *
     * One static include → default server is /{include} and paths are stripped (/users).
     * Multiple includes or wildcards → server defaults to / and paths stay full (/api/users).
     * Override with `servers`, or use Scramble::registerApi() for separate bases.
     */
    'api_path' => [
        'include' => 'api/v1',
        // Route technique de vérification des rôles, et route d'autorisation des canaux
        // temps réel, décrite dans la section « Temps réel » de la page d'accueil.
        'exclude' => ['api/v1/admin', 'api/v1/broadcasting'],
    ],

    /*
     * Your API domain. By default, app domain is used. This is also a part of the default API routes
     * matcher, so when implementing your own, make sure you use this config if needed.
     */
    'api_domain' => null,

    /*
     * Fichier produit par `php artisan scramble:export`. Le dossier storage/app est ignoré par Git,
     * ce qui évite de committer par erreur une copie de la documentation qui deviendrait obsolète.
     */
    'export_path' => 'storage/app/api.json',

    /*
     * Cache configuration for the generated OpenAPI document.
     *
     * Use `scramble:cache` to warm the cache and `scramble:clear` to invalidate it.
     */
    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'file',
    ],

    /*
     * OpenAPI version of the resulting document.
     */
    'openapi_version' => OpenApiVersion::V3_1,

    'info' => [
        /*
         * API version.
         */
        'version' => env('API_VERSION', '1.0.0'),

        /*
         * Présentation affichée en page d'accueil de la documentation (`/docs/api`), au format Markdown.
         */
        'description' => <<<'MARKDOWN'
API REST du backend de gestion des commandes du restaurant, utilisée par l'application mobile Flutter.

## Authentification

1. Appelez `POST /login` avec `email` et `password`.
2. La réponse contient un `token` et sa date d'expiration `expires_at` (12 heures par défaut).
3. Envoyez ce token dans l'en-tête de chaque requête : `Authorization: Bearer <token>`.

Quand le token est expiré ou révoqué, l'API répond `401` : l'application doit alors redemander la connexion.

## Rôles

| Rôle | Peut notamment |
|---|---|
| `admin` | tout gérer : comptes du personnel, menu, tables, statistiques et rapports |
| `serveur` | prendre ses commandes, valider celles passées par QR code, les suivre et les marquer servies |
| `cuisinier` | faire avancer les commandes en cuisine et rendre un plat indisponible |
| `caissier` | encaisser les commandes servies, consulter les paiements et le rapport de caisse |

## QR codes des tables

Chaque table a un QR code qui ouvre une page web publique : le client y consulte le menu, commande, appelle un serveur ou demande l'addition.

- Une commande passée par QR code arrive avec le statut `a_valider`, sans serveur. Un serveur la valide avec `PATCH /orders/{order}/status` et `{"statut": "en_attente"}` : elle lui est attribuée et part en cuisine. Il la refuse avec `{"statut": "annulee"}`.
- Les appels de serveur et les demandes d'addition se consultent avec `GET /service-calls` et se prennent en charge avec `PATCH /service-calls/{service_call}/handle`.
- L'administrateur télécharge la feuille des QR codes à imprimer avec `GET /tables/qr-codes`.

## Temps réel (Reverb)

L'API diffuse les changements en direct avec Laravel Reverb, qui utilise le protocole Pusher : toute bibliothèque cliente Pusher fonctionne.

1. Connectez-vous au serveur WebSocket Reverb avec la clé publique `REVERB_APP_KEY`, sur l'hôte et le port du serveur Reverb.
2. Abonnez-vous à un canal privé : la bibliothèque appelle `POST /broadcasting/auth` avec `socket_id` et `channel_name`, et l'en-tête `Authorization: Bearer <token>`.

| Canal | Qui peut l'écouter | Événements |
|---|---|---|
| `private-commandes` | tout le personnel actif | `commande.creee`, `commande.statut-modifie`, `commande.modifiee`, `commande.supprimee` |
| `private-appels` | serveurs, caissiers et administrateurs | `appel.cree`, `appel.traite` |
| `private-reservations` | serveurs et administrateurs | `reservation.creee`, `reservation.statut-modifie` |

- `commande.creee`, `commande.statut-modifie` et `commande.modifiee` contiennent la commande complète dans `commande`, au même format que `GET /orders/{order}`. `commande.statut-modifie` ajoute `ancien_statut`.
- `commande.supprimee` contient `commande_id`, `table_id` et `statut`.
- `appel.cree` et `appel.traite` contiennent l'appel dans `appel`, au même format que `GET /service-calls`.
- `reservation.creee` et `reservation.statut-modifie` contiennent la réservation complète dans `reservation`, au même format que `GET /reservations/{reservation}`. `reservation.statut-modifie` (confirmée, annulée ou honorée) ajoute `ancien_statut`.

Chaque application garde les événements utiles à son rôle : la cuisine suit les statuts `en_attente` et `en_preparation`, les serveurs les commandes `a_valider` et `prete`, la caisse les commandes `servie`.

## Codes d'erreur

| Code | Signification |
|---|---|
| `401` | token absent, invalide ou expiré |
| `403` | action non autorisée pour votre rôle, ou compte désactivé |
| `404` | ressource introuvable |
| `409` | action impossible dans l'état actuel (par exemple, supprimer une table liée à des commandes) |
| `422` | données invalides : le détail est dans `errors`, avec des messages en français |
| `429` | trop de tentatives (connexion, changement de mot de passe) : réessayez dans une minute |

## Conventions

- Les listes de plats, commandes, paiements, utilisateurs et appels sont paginées (`data`, `links`, `meta`), avec le paramètre `per_page` (100 au maximum).
- Les montants sont des nombres décimaux, par exemple `12.5`.
- Les dates sont au format ISO 8601, par exemple `2026-12-03T14:30:00.000000Z`.
MARKDOWN,
    ],

    'ui' => [
        'title' => 'API Restaurant',
    ],

    /*
     * Load Scramble's development tools on documentation pages. An explicit
     * SCRAMBLE_DEV_TOOLS value takes precedence over APP_DEBUG.
     */
    'dev_tools' => [
        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),
    ],

    'renderer' => 'elements',

    'renderers' => [
        /*
         * Stoplight Elements config options: https://docs.stoplight.io/docs/elements/b074dc47b2826-elements-configuration-options
         */
        'elements' => [
            'view' => 'scramble::docs',
            'theme' => 'light',
            'hideTryIt' => false,
            'hideSchemas' => false,
            'logo' => '',
            'tryItCredentialsPolicy' => 'include',
            'layout' => 'responsive',
            'router' => 'hash',
        ],
        /*
         * Scalar API reference config options: https://scalar.com/products/api-references/configuration
         */
        'scalar' => [
            'view' => 'scramble::scalar',
            'cdn' => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference',
            'theme' => 'laravel',
            'proxyUrl' => 'https://proxy.scalar.com',
            'darkMode' => false,
            'showDeveloperTools' => 'never',
            'agent' => ['disabled' => true],
            'credentials' => 'include',
        ],
        'fabric' => [
            'view' => 'scramble::fabric',
        ],
    ],

    /*
     * The list of servers of the API. By default, when `null`, server URL will be created from
     * `scramble.api_path` and `scramble.api_domain` config variables. When providing an array, you
     * will need to specify the local server URL manually (if needed).
     *
     * Example of non-default config (final URLs are generated using Laravel `url` helper):
     *
     * ```php
     * 'servers' => [
     *     'Live' => 'api',
     *     'Prod' => 'https://scramble.dedoc.co/api',
     * ],
     * ```
     */
    'servers' => null,

    /**
     * Determines how Scramble stores the descriptions of enum cases.
     * Available options:
     * - 'description' – Case descriptions are stored as the enum schema's description using table formatting.
     * - 'extension' – Case descriptions are stored in the `x-enumDescriptions` enum schema extension.
     *
     *    @see https://redocly.com/docs-legacy/api-reference-docs/specification-extensions/x-enum-descriptions
     * - false - Case descriptions are ignored.
     */
    'enum_cases_description_strategy' => 'description',

    /**
     * Determines how Scramble stores the names of enum cases.
     * Available options:
     * - 'names' – Case names are stored in the `x-enumNames` enum schema extension.
     * - 'varnames' - Case names are stored in the `x-enum-varnames` enum schema extension.
     * - false - Case names are not stored.
     */
    'enum_cases_names_strategy' => false,

    /**
     * Whether to generate descriptions for enum cases that have no PHPDoc comment from name.
     * Available options:
     * - 'title' - Case names are converted to Title Case, e.g. `PendingReview`, `pendingReview` and
     *   `pending_review` all become "Pending Review".
     * - 'sentence' - Case names are converted to sentence case, e.g. `PendingReview`, `pendingReview` and
     *   `pending_review` all become "Pending review".
     * - 'as_is' - Cases names are documented as description as is.
     * - false - Case names are not stored as description.
     *
     * Where the descriptions are stored is controlled by `enum_cases_description_strategy`.
     */
    'enum_cases_auto_description_strategy' => false,

    /**
     * When Scramble encounters deep objects in query parameters, it flattens the parameters so the generated
     * OpenAPI document correctly describes the API. Flattening deep query parameters is relevant until
     * OpenAPI 3.2 is released and query string structure can be described properly.
     *
     * For example, this nested validation rule describes the object with `bar` property:
     * `['foo.bar' => ['required', 'int']]`.
     *
     * When `flatten_deep_query_parameters` is `true`, Scramble will document the parameter like so:
     * `{"name":"foo[bar]", "schema":{"type":"int"}, "required":true}`.
     *
     * When `flatten_deep_query_parameters` is `false`, Scramble will document the parameter like so:
     *  `{"name":"foo", "schema": {"type":"object", "properties":{"bar":{"type": "int"}}, "required": ["bar"]}, "required":true}`.
     */
    'flatten_deep_query_parameters' => true,

    'middleware' => [
        'web',
        RestrictedDocsAccess::class,
    ],

    'extensions' => [],

    /*
     * Automatically document API security (OpenAPI `security` / `securitySchemes`) based on route
     * middleware.
     *
     * Disabled by default. Uncomment the line below to enable `MiddlewareAuthSecurityStrategy`.
     * When at least one documented route uses middleware matching the configured patterns (by default
     * `auth` and `auth:*`), bearer auth is applied globally. Routes without matching middleware are
     * marked as public (`security: []`).
     *
     * Set to `null` explicitly to disable. If you already configure security manually via
     * `afterOpenApiGenerated` / `extendOpenApi`, keep this disabled to avoid duplicate schemes.
     *
     * Customize with a class-string or [class, options]:
     *
     * 'security_strategy' => [
     *     \Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
     *     [
     *         'middleware' => ['auth', 'auth:*'],
     *         'scheme' => \Dedoc\Scramble\Support\Generator\SecurityScheme::http('bearer'),
     *     ],
     * ],
     */
    /*
     * Documente automatiquement le token Bearer : les routes protégées par `auth:sanctum` l'exigent,
     * les autres (comme `POST /login`) sont marquées comme publiques.
     */
    'security_strategy' => MiddlewareAuthSecurityStrategy::class,
];
