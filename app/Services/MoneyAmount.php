<?php

namespace App\Services;

use InvalidArgumentException;

final class MoneyAmount
{
    /**
     * Convertit un montant décimal en centimes sans calcul flottant.
     */
    public static function toCents(string|int|float $amount): int
    {
        $amount = (string) $amount;

        if (! preg_match('/^([+-]?)(\d+)(?:\.(\d{1,2}))?$/D', $amount, $matches)) {
            throw new InvalidArgumentException('Le montant doit comporter au plus deux décimales.');
        }

        $wholeAmount = (int) $matches[2];
        $fractionalAmount = (int) str_pad($matches[3] ?? '', 2, '0');
        $amountInCents = ($wholeAmount * 100) + $fractionalAmount;

        return ($matches[1] ?? '') === '-' ? -$amountInCents : $amountInCents;
    }

    /**
     * Formate un montant en centimes au format décimal à deux chiffres.
     */
    public static function fromCents(int $amountInCents): string
    {
        $isNegative = $amountInCents < 0;
        $absoluteAmount = abs($amountInCents);
        $formattedAmount = intdiv($absoluteAmount, 100).'.'.str_pad(
            (string) ($absoluteAmount % 100),
            2,
            '0',
            STR_PAD_LEFT,
        );

        return $isNegative ? '-'.$formattedAmount : $formattedAmount;
    }

    /**
     * Convertit les centimes en nombre pour la sérialisation JSON, sans calcul.
     */
    public static function toNumber(int $amountInCents): float
    {
        return (float) self::fromCents($amountInCents);
    }
}
