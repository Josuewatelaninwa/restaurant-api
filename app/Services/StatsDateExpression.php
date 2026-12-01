<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

class StatsDateExpression
{
    /**
     * Retourne l'expression de regroupement journalier des paiements.
     */
    public static function paymentDay(): string
    {
        return self::day('payments.paid_at');
    }

    /**
     * Retourne l'expression de regroupement journalier des commandes.
     */
    public static function orderDay(): string
    {
        return self::day('orders.created_at');
    }

    /**
     * Retourne l'expression de regroupement horaire des paiements.
     */
    public static function paymentHour(): string
    {
        return self::hour('payments.paid_at');
    }

    /**
     * Retourne l'expression de regroupement horaire des commandes.
     */
    public static function orderHour(): string
    {
        return self::hour('orders.created_at');
    }

    /**
     * Retourne la somme des paiements en centimes sans somme en virgule flottante.
     */
    public static function paymentSumInCents(): string
    {
        return self::sumInCents('payments.montant');
    }

    /**
     * Retourne la somme des lignes de commande en centimes sans virgule flottante.
     */
    public static function orderItemsSumInCents(): string
    {
        return self::sumInCents('order_items.quantite * order_items.prix_unitaire');
    }

    /**
     * Retourne la somme des commandes non annulées en centimes.
     */
    public static function orderTotalSumExcludingCancelledInCents(): string
    {
        return 'SUM(CASE WHEN orders.statut <> ? THEN '
            .self::amountInCents('orders.total')
            .' ELSE 0 END)';
    }

    /**
     * Formate un regroupement journalier selon le moteur de base de données.
     */
    private static function day(string $column): string
    {
        return match (self::driver()) {
            'mysql', 'mariadb' => 'DATE('.$column.')',
            'sqlite' => "strftime('%Y-%m-%d', ".$column.')',
            default => throw new LogicException('Le moteur de base de données ne prend pas en charge les statistiques.'),
        };
    }

    /**
     * Formate un regroupement horaire selon le moteur de base de données.
     */
    private static function hour(string $column): string
    {
        return match (self::driver()) {
            'mysql', 'mariadb' => 'HOUR('.$column.')',
            'sqlite' => "CAST(strftime('%H', ".$column.') AS INTEGER)',
            default => throw new LogicException('Le moteur de base de données ne prend pas en charge les statistiques.'),
        };
    }

    /**
     * Construit une somme en centimes adaptée au moteur de base de données.
     */
    private static function sumInCents(string $expression): string
    {
        return 'SUM('.self::amountInCents($expression).')';
    }

    /**
     * Convertit une expression monétaire en centimes selon le moteur courant.
     */
    private static function amountInCents(string $expression): string
    {
        return match (self::driver()) {
            'mysql', 'mariadb' => '('.$expression.' * 100)',
            'sqlite' => 'CAST(ROUND(('.$expression.') * 100, 0) AS INTEGER)',
            default => throw new LogicException('Le moteur de base de données ne prend pas en charge les statistiques.'),
        };
    }

    /**
     * Retourne le moteur courant et refuse explicitement les moteurs non pris en charge.
     */
    private static function driver(): string
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new LogicException('Le moteur de base de données ne prend pas en charge les statistiques.');
        }

        return $driver;
    }
}
