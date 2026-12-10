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
     * Construit le service avec la préparation des documents PDF, qui fournit la copie figée.
     */
    public function __construct(private PdfReportService $pdfReportService) {}

    /**
     * Retourne la facture de la commande, en l'émettant à la première génération.
     *
     * L'émission attribue le numéro et enregistre la copie figée de tout ce que la facture affiche ;
     * les générations suivantes retrouvent cette facture telle quelle.
     * Le compteur de l'année est verrouillé pendant l'attribution, si bien que deux factures émises
     * au même moment reçoivent deux numéros différents. En cas de blocage mutuel entre deux
     * transactions (premier numéro d'une année), la transaction est rejouée.
     */
    public function findOrIssue(Order $order): Invoice
    {
        $existingInvoice = $order->invoice()->first();

        if ($existingInvoice instanceof Invoice && $existingInvoice->contenu !== null) {
            return $existingInvoice;
        }

        return DB::transaction(function () use ($order): Invoice {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $invoice = $lockedOrder->invoice()->first();

            if ($invoice instanceof Invoice) {
                return $this->freezeOlderInvoice($invoice, $lockedOrder);
            }

            $issuedAt = now();
            $year = $issuedAt->year;
            $number = sprintf('%s-%d-%06d', self::NUMBER_PREFIX, $year, $this->nextNumber($year));

            return $lockedOrder->invoice()->create([
                'numero' => $number,
                'issued_at' => $issuedAt,
                'contenu' => $this->pdfReportService->invoiceContent($lockedOrder, $number, $issuedAt),
            ]);
        }, 3);
    }

    /**
     * Enregistre, une seule fois, la copie figée d'une facture émise avant l'existence de cette copie.
     *
     * Le numéro et la date d'émission d'origine sont conservés.
     */
    private function freezeOlderInvoice(Invoice $invoice, Order $order): Invoice
    {
        if ($invoice->contenu === null) {
            $invoice->contenu = $this->pdfReportService->invoiceContent($order, $invoice->numero, $invoice->issued_at);
            $invoice->save();
        }

        return $invoice;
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
