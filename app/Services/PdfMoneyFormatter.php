<?php

namespace App\Services;

class PdfMoneyFormatter
{
    /**
     * Formate un montant pour les documents PDF avec la devise configurée.
     */
    public static function format(string|int|float $amount): string
    {
        return number_format((float) $amount, 2, ',', ' ').' '.(string) config('restaurant.currency');
    }
}
