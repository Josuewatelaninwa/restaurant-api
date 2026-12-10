<?php

namespace App\Services;

class PdfMoneyFormatter
{
    /**
     * Formate un montant pour les documents PDF avec la devise configurée.
     */
    public static function format(string|int|float $amount): string
    {
        return self::amount($amount).' '.(string) config('restaurant.currency');
    }

    /**
     * Formate un montant sans devise, pour les colonnes étroites du ticket de caisse.
     */
    public static function amount(string|int|float $amount): string
    {
        return number_format((float) $amount, 2, ',', ' ');
    }
}
