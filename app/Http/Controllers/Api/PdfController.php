<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CashReportRequest;
use App\Http\Requests\Api\DailyReportRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\PdfReportService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

#[Group('Rapports PDF', 'Reçus, rapport du jour et rapport de caisse au format PDF.', weight: 8)]
class PdfController extends Controller
{
    /**
     * Télécharge le reçu d'une commande payée avec contrôle du rôle et de propriété.
     */
    public function receipt(Request $request, Order $order, PdfReportService $pdfReportService): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! in_array($user->role, ['admin', 'caissier', 'serveur'], true)) {
            abort(403, 'Accès interdit.');
        }

        if ($user->role === 'serveur' && $order->user_id !== $user->id) {
            abort(403, 'Vous ne pouvez consulter que les reçus de vos propres commandes.');
        }

        if ($order->statut->value !== 'payee') {
            abort(
                409,
                "Le reçu est disponible uniquement pour une commande payée (statut actuel : {$order->statut->value}).",
            );
        }

        return $pdfReportService->receipt($order);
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
}
