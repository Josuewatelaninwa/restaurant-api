<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CashReportRequest;
use App\Http\Requests\Api\DailyReportRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PdfReportService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

#[Group('Rapports PDF', 'Tickets de caisse, factures, rapport du jour et rapport de caisse au format PDF.', weight: 8)]
class PdfController extends Controller
{
    /**
     * Télécharge le ticket de caisse (80 mm) d'une commande payée avec contrôle du rôle et de propriété.
     */
    public function receipt(Request $request, Order $order, PdfReportService $pdfReportService): Response
    {
        $this->ensureCanDownloadPaidOrderDocument($request, $order, 'le reçu', 'les reçus');

        return $pdfReportService->receipt($order);
    }

    /**
     * Télécharge la facture A4 d'une commande payée, avec les mêmes droits que le reçu.
     *
     * À la première génération, la facture reçoit son numéro (par exemple FAC-2026-000123)
     * et une copie figée de son contenu. Les téléchargements suivants rendent exactement
     * la même facture, même si un plat ou les coordonnées du restaurant ont changé entre-temps.
     */
    public function invoice(
        Request $request,
        Order $order,
        InvoiceService $invoiceService,
        PdfReportService $pdfReportService,
    ): Response {
        $this->ensureCanDownloadPaidOrderDocument($request, $order, 'la facture', 'les factures');

        return $pdfReportService->invoice($invoiceService->findOrIssue($order));
    }

    /**
     * Télécharge le rapport journalier réservé aux administrateurs.
     */
    public function daily(DailyReportRequest $request, PdfReportService $pdfReportService): Response
    {
        return $pdfReportService->dailyReport($request->reportDate());
    }

    /**
     * Télécharge le rapport de caisse pour la période validée.
     */
    public function cash(CashReportRequest $request, PdfReportService $pdfReportService): Response
    {
        return $pdfReportService->cashReport($request->dateFrom(), $request->dateTo());
    }

    /**
     * Réserve un document de commande à l'administrateur, au caissier et au serveur de la commande,
     * et seulement lorsque la commande est payée.
     */
    private function ensureCanDownloadPaidOrderDocument(
        Request $request,
        Order $order,
        string $document,
        string $documents,
    ): void {
        /** @var User $user */
        $user = $request->user();

        if (! in_array($user->role, ['admin', 'caissier', 'serveur'], true)) {
            abort(403, 'Accès interdit.');
        }

        if ($user->role === 'serveur' && $order->user_id !== $user->id) {
            abort(403, "Vous ne pouvez consulter que {$documents} de vos propres commandes.");
        }

        if ($order->statut->value !== 'payee') {
            abort(
                409,
                ucfirst($document)." est disponible uniquement pour une commande payée (statut actuel : {$order->statut->value}).",
            );
        }
    }
}
