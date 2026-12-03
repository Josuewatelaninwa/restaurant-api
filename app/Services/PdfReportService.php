<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\RestaurantTable;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PdfReportService
{
    /**
     * Initialise le service avec le calcul des statistiques et le dessin des QR codes partagés.
     */
    public function __construct(
        private StatsService $statsService,
        private TableQrCodeService $tableQrCodeService,
    ) {}

    /**
     * Génère le reçu PDF d'une commande avec ses paiements et ses lignes.
     */
    public function receipt(Order $order): Response
    {
        $order->loadMissing([
            'restaurantTable',
            'user',
            'orderItems.menuItem',
            'payments.caissier',
        ]);
        $items = $order->orderItems
            ->map(fn (OrderItem $item): array => [
                'nom' => $item->menuItem->nom,
                'quantite' => $item->quantite,
                'prix_unitaire' => MoneyAmount::fromCents(
                    MoneyAmount::toCents((string) $item->getRawOriginal('prix_unitaire')),
                ),
                'sous_total' => MoneyAmount::fromCents(
                    MoneyAmount::toCents((string) $item->getRawOriginal('prix_unitaire')) * $item->quantite,
                ),
            ])
            ->all();
        $payments = $order->payments
            ->sortBy('paid_at')
            ->map(fn (Payment $payment): array => [
                'mode_label' => $this->paymentModeLabel($payment->mode),
                'montant' => MoneyAmount::fromCents(
                    MoneyAmount::toCents((string) $payment->getRawOriginal('montant')),
                ),
                'paid_at' => $this->formatDate($payment->paid_at),
            ])
            ->values()
            ->all();

        return $this->download('pdf.receipt', [
            'restaurant' => $this->restaurantInformation(),
            'order' => [
                'numero' => $order->id,
                'created_at' => $this->formatDate($order->created_at),
                'type' => $order->type,
                'numero_table' => $order->restaurantTable?->numero,
                'nom_client' => $order->nom_client,
                'serveur' => $order->user->name,
                'items' => $items,
                'total' => MoneyAmount::fromCents(
                    MoneyAmount::toCents((string) $order->getRawOriginal('total')),
                ),
            ],
            'payments' => $payments,
        ], 'recu-'.$order->id.'.pdf');
    }

    /**
     * Génère le rapport journalier en réutilisant les statistiques existantes.
     */
    public function dailyReport(Carbon $date): Response
    {
        $timezone = (string) config('app.timezone');
        $start = $date->copy()->setTimezone($timezone)->startOfDay();
        $end = $start->copy()->endOfDay();
        $startImmutable = CarbonImmutable::instance($start);
        $endImmutable = CarbonImmutable::instance($end);
        $summary = $this->statsService->summary($startImmutable, $endImmutable);
        $topItems = $this->statsService->topItems($startImmutable, $endImmutable, 10);
        $kitchen = $this->statsService->kitchen($startImmutable, $endImmutable);

        return $this->download('pdf.daily-report', [
            'restaurant' => $this->restaurantInformation(),
            'date' => $start->format('d/m/Y H:i'),
            'summary' => $summary,
            'top_items' => $topItems['plats'],
            'kitchen' => $kitchen,
            'payments_by_mode' => $this->paymentTotalsByMode($start, $end),
        ], 'rapport-journalier-'.$start->toDateString().'.pdf');
    }

    /**
     * Génère le rapport de caisse avec les paiements et leurs totaux par mode.
     */
    public function cashReport(Carbon $from, Carbon $to): Response
    {
        $timezone = (string) config('app.timezone');
        $start = $from->copy()->setTimezone($timezone)->startOfDay();
        $end = $to->copy()->setTimezone($timezone)->endOfDay();
        $modeLabels = (array) config('restaurant.payment_modes', []);
        $totalsInCents = array_fill_keys(array_keys($modeLabels), 0);
        $totalInCents = 0;
        $payments = [];

        $paymentRows = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->join('users', 'users.id', '=', 'payments.caissier_id')
            ->whereBetween('payments.paid_at', [$start, $end])
            ->select([
                'orders.id AS numero_commande',
                'users.name AS caissier',
                'payments.mode',
                'payments.montant',
                'payments.paid_at',
            ])
            ->orderBy('payments.paid_at')
            ->orderBy('payments.id')
            ->cursor();

        foreach ($paymentRows as $payment) {
            $mode = (string) $payment->mode;
            $amountInCents = MoneyAmount::toCents((string) $payment->montant);
            $totalsInCents[$mode] = ($totalsInCents[$mode] ?? 0) + $amountInCents;
            $modeLabels[$mode] ??= $mode;
            $totalInCents += $amountInCents;
            $payments[] = [
                'numero_commande' => (int) $payment->numero_commande,
                'caissier' => $payment->caissier,
                'mode_label' => $this->paymentModeLabel($mode),
                'montant' => MoneyAmount::fromCents($amountInCents),
                'paid_at' => $this->formatDate(Carbon::parse($payment->paid_at, $timezone)),
            ];
        }

        $modeTotals = [];

        foreach ($modeLabels as $mode => $label) {
            $modeTotals[] = [
                'mode_label' => $label,
                'montant' => MoneyAmount::fromCents($totalsInCents[$mode] ?? 0),
            ];
        }

        return $this->download('pdf.cash-report', [
            'restaurant' => $this->restaurantInformation(),
            'date_from' => $this->formatDate($start),
            'date_to' => $this->formatDate($end),
            'payments' => $payments,
            'mode_totals' => $modeTotals,
            'total' => MoneyAmount::fromCents($totalInCents),
            'payment_count' => count($payments),
        ], 'rapport-caisse-'.$start->toDateString().'-'.$end->toDateString().'.pdf');
    }

    /**
     * Calcule les totaux de paiement par mode avec les sommes en centimes.
     *
     * @return list<array{mode: string, mode_label: string, montant: string}>
     */
    private function paymentTotalsByMode(Carbon $start, Carbon $end): array
    {
        $modeLabels = (array) config('restaurant.payment_modes', []);
        $totalsInCents = array_fill_keys(array_keys($modeLabels), 0);
        $payments = Payment::query()
            ->whereBetween('paid_at', [$start, $end])
            ->select(['mode', 'montant'])
            ->cursor();

        foreach ($payments as $payment) {
            $mode = (string) $payment->mode;
            $totalsInCents[$mode] = ($totalsInCents[$mode] ?? 0)
                + MoneyAmount::toCents((string) $payment->montant);
            $modeLabels[$mode] ??= $mode;
        }

        $totals = [];

        foreach ($modeLabels as $mode => $label) {
            $totals[] = [
                'mode' => $mode,
                'mode_label' => $label,
                'montant' => MoneyAmount::fromCents($totalsInCents[$mode] ?? 0),
            ];
        }

        return $totals;
    }

    /**
     * Génère la feuille des QR codes des tables, prête à imprimer, six tables par page.
     *
     * @param  Collection<int, RestaurantTable>  $tables
     */
    public function tableQrCodes(Collection $tables): Response
    {
        return $this->download('pdf.table-qr-codes', [
            'restaurant' => $this->restaurantInformation(),
            'tables' => $tables->map(fn (RestaurantTable $table): array => [
                'numero' => $table->numero,
                'url' => $table->qrUrl(),
                'qr_code' => 'data:image/svg+xml;base64,'.base64_encode($this->tableQrCodeService->svg($table)),
            ])->all(),
        ], 'qr-codes-tables.pdf');
    }

    /**
     * Retourne les informations d'en-tête configurées pour le restaurant.
     *
     * @return array{name: string, address: string, phone: string}
     */
    private function restaurantInformation(): array
    {
        return [
            'name' => (string) config('restaurant.name'),
            'address' => (string) config('restaurant.address'),
            'phone' => (string) config('restaurant.phone'),
        ];
    }

    /**
     * Retourne le libellé centralisé d'un mode de paiement.
     */
    private function paymentModeLabel(string $mode): string
    {
        $labels = (array) config('restaurant.payment_modes', []);

        return (string) ($labels[$mode] ?? $mode);
    }

    /**
     * Formate une date dans le fuseau et le format attendus dans les PDF.
     */
    private function formatDate(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)
            ->setTimezone((string) config('app.timezone'))
            ->format('d/m/Y H:i');
    }

    /**
     * Rend un PDF avec le chargement de ressources distantes désactivé.
     *
     * @param  array<string, mixed>  $data
     */
    private function download(string $view, array $data, string $filename): Response
    {
        return Pdf::loadView($view, $data)
            ->setOption('isRemoteEnabled', false)
            ->download($filename);
    }
}
