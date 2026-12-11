<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proxys de confiance
    |--------------------------------------------------------------------------
    |
    | Adresses IP des proxys placés devant l'application (Nginx d'un hébergeur,
    | répartiteur de charge, Cloudflare...), séparées par des virgules, ou « * »
    | pour faire confiance au proxy qui appelle directement l'application.
    | Laravel lit alors la vraie adresse du client dans X-Forwarded-For, ce qui
    | donne une limite de débit propre à chaque client.
    |
    | Vide par défaut : aucun proxy n'est cru, comme sur le PC de développement.
    | La liste est lue ici, et non dans bootstrap/app.php, pour rester valable
    | après « php artisan config:cache ».
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
