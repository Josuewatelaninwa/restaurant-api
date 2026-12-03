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
];
