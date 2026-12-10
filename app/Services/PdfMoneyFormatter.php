<?php

namespace App\Services;

class PdfMoneyFormatter
{
    /**
     * Formate un montant pour les documents PDF avec la devise indiquée, ou à défaut la devise configurée.
     *
     * Une facture figée passe sa propre devise, enregistrée le jour de son émission.
     */
    public static function format(string|int|float $amount, ?string $currency = null): string
    {
        return self::amount($amount).' '.($currency ?? (string) config('restaurant.currency'));
    }

    /**
     * Formate un montant sans devise, pour les colonnes étroites du ticket de caisse.
     */
    public static function amount(string|int|float $amount): string
    {
        return number_format((float) $amount, 2, ',', ' ');
    }
}
