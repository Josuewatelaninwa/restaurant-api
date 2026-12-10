<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    /**
     * Préfixe des numéros de facture, suivi de l'année et d'un rang sur six chiffres : FAC-2026-000123.
     */
    private const NUMBER_PREFIX = 'FAC';

    /**
     * Retourne la facture de la commande, en lui attribuant un numéro à la première génération.
     *
     * Les générations suivantes retrouvent la même facture : son numéro et sa date ne changent plus.
     * Le compteur de l'année est verrouillé pendant l'attribution, si bien que deux factures émises
     * au même moment reçoivent deux numéros différents. En cas de blocage mutuel entre deux
     * transactions (premier numéro d'une année), la transaction est rejouée.
     */
    public function findOrIssue(Order $order): Invoice
    {
        $existingInvoice = $order->invoice()->first();

        if ($existingInvoice instanceof Invoice) {
            return $existingInvoice;
        }

        return DB::transaction(function () use ($order): Invoice {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $invoice = $lockedOrder->invoice()->first();

            if ($invoice instanceof Invoice) {
                return $invoice;
            }

            $issuedAt = now();
            $year = $issuedAt->year;
            $number = $this->nextNumber($year);

            return $lockedOrder->invoice()->create([
                'numero' => sprintf('%s-%d-%06d', self::NUMBER_PREFIX, $year, $number),
                'issued_at' => $issuedAt,
            ]);
        }, 3);
    }

    /**
     * Incrémente le compteur verrouillé de l'année et retourne le nouveau rang.
     *
     * La ligne de l'année n'est créée qu'à la première facture de cette année.
     */
    private function nextNumber(int $year): int
    {
        $lastNumber = $this->lockedLastNumber($year);

        if ($lastNumber === null) {
            DB::table('invoice_counters')->insertOrIgnore(['annee' => $year, 'dernier_numero' => 0]);
            $lastNumber = (int) $this->lockedLastNumber($year);
        }

        $nextNumber = $lastNumber + 1;

        DB::table('invoice_counters')
            ->where('annee', $year)
            ->update(['dernier_numero' => $nextNumber]);

        return $nextNumber;
    }

    /**
     * Lit le dernier rang attribué pour l'année en verrouillant la ligne du compteur.
     */
    private function lockedLastNumber(int $year): ?int
    {
        $lastNumber = DB::table('invoice_counters')
            ->where('annee', $year)
            ->lockForUpdate()
            ->value('dernier_numero');

        return $lastNumber === null ? null : (int) $lastNumber;
    }
}
