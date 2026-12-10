<?php

return [
    'name' => env('RESTAURANT_NAME', 'Restaurant'),
    'address' => env('RESTAURANT_ADDRESS', 'Adresse non renseignée'),
    'phone' => env('RESTAURANT_PHONE', 'Téléphone non renseigné'),
    'currency' => env('RESTAURANT_CURRENCY', 'XXX'),
    'payment_modes' => [
        'especes' => 'Espèces',
        'carte' => 'Carte',
        'mobile_money' => 'Mobile money',
    ],

    /*
    |--------------------------------------------------------------------------
    | Factures
    |--------------------------------------------------------------------------
    |
    | Mentions légales imprimées en bas de chaque facture, par exemple les
    | numéros RCCM, Id. Nat. et NIF du restaurant. Laisser vide pour ne rien
    | afficher.
    |
    */

    'invoice_legal_mentions' => env('RESTAURANT_INVOICE_LEGAL_MENTIONS'),

    /*
    |--------------------------------------------------------------------------
    | Réservations
    |--------------------------------------------------------------------------
    |
    | Durée pendant laquelle une réservation occupe sa table, en minutes : deux
    | réservations de la même table ne peuvent pas se chevaucher sur cette durée.
    | Délai maximal, en jours, entre aujourd'hui et la date d'une réservation.
    |
    */

    'reservation_duration_minutes' => (int) env('RESTAURANT_RESERVATION_DURATION_MINUTES', 120),
    'reservation_max_days_ahead' => (int) env('RESTAURANT_RESERVATION_MAX_DAYS_AHEAD', 60),
];
