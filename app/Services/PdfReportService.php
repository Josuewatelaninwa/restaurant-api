<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\RestaurantTable;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DOMElement;
use Dompdf\Frame;
use GdImage;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PdfReportService
{
    /**
     * Largeur du ticket de caisse : 80 mm, exprimés en points PDF.
     */
    public const TICKET_WIDTH = 226.77;

    /**
     * Plus grande hauteur de page admise par les lecteurs PDF (200 pouces), utilisée pour mesurer le ticket.
     */
    private const MAX_PAGE_HEIGHT = 14400.0;

    /**
     * Largeur, en pixels, du logo préparé pour les PDF : net à l'impression et rapide à intégrer.
     */
    public const LOGO_WIDTH = 360;

    /**
     * Logo en couleurs des rapports, de la facture et de la feuille des QR codes.
     */
    private const COLOR_LOGO = 'furaha-logo-compact-couleur-fond-clair.png';

    /**
     * Logo noir du ticket de caisse, lisible sur une imprimante thermique.
     */
    private const MONO_LOGO = 'furaha-logo-compact-mono-noir.png';

    /**
     * Initialise le service avec le calcul des statistiques et le dessin des QR codes partagés.
     */
    public function __construct(
        private StatsService $statsService,
        private TableQrCodeService $tableQrCodeService,
    ) {}

    /**
     * Génère le ticket de caisse d'une commande : 80 mm de large et une hauteur ajustée au contenu.
     */
    public function receipt(Order $order): Response
    {
        $this->loadOrderDocumentRelations($order);

        return $this->downloadTicket('pdf.receipt', [
            'restaurant' => $this->restaurantInformation(self::MONO_LOGO),
            'order' => $this->orderDocumentData($order),
            'payments' => $this->paymentDocumentData($order),
        ], 'recu-'.$order->id.'.pdf');
    }

    /**
     * Génère la facture A4 uniquement à partir de sa copie figée.
     *
     * Renommer un plat, changer un prix ou les coordonnées du restaurant ne change donc
     * plus une facture déjà émise. Seul le logo vient du fichier de marque actuel.
     */
    public function invoice(Invoice $invoice): Response
    {
        $content = $invoice->contenu;

        if (! is_array($content)) {
            throw new RuntimeException('La facture '.$invoice->numero.' n’a pas de copie figée.');
        }

        return $this->downloadA4('pdf.invoice', [
            'restaurant' => [
                ...$content['restaurant'],
                'logo' => $this->logoDataUri(self::COLOR_LOGO),
            ],
            'invoice' => $content['invoice'],
            'order' => $content['order'],
            'payments' => $content['payments'],
            'currency' => $content['currency'],
            'legal_mentions' => $content['legal_mentions'],
        ], 'facture-'.$invoice->numero.'.pdf');
    }

    /**
     * Prépare la copie figée de tout ce que la facture affiche, à enregistrer à sa première génération.
     *
     * Les dates et les noms sont copiés tels qu'ils seront imprimés ; les montants sont des chaînes
     * à deux décimales, calculées en centimes à partir des lignes de la commande.
     *
     * @return array{
     *     version: int,
     *     invoice: array{numero: string, issued_at: string, paid_at: string|null},
     *     restaurant: array{name: string, address: string, phone: string},
     *     order: array<string, mixed>,
     *     payments: list<array{mode_label: string, montant: string, paid_at: string}>,
     *     currency: string,
     *     legal_mentions: string|null
     * }
     */
    public function invoiceContent(Order $order, string $number, DateTimeInterface $issuedAt): array
    {
        $this->loadOrderDocumentRelations($order);
        $lastPayment = $order->payments->sortBy('paid_at')->last();
        $legalMentions = config('restaurant.invoice_legal_mentions');

        return [
            'version' => 1,
            'invoice' => [
                'numero' => $number,
                'issued_at' => $this->formatDay($issuedAt),
                'paid_at' => $lastPayment instanceof Payment ? $this->formatDate($lastPayment->paid_at) : null,
            ],
            'restaurant' => [
                'name' => (string) config('restaurant.name'),
                'address' => (string) config('restaurant.address'),
                'phone' => (string) config('restaurant.phone'),
            ],
            'order' => $this->orderDocumentData($order),
            'payments' => array_map(fn (array $payment): array => [
                'mode_label' => $payment['mode_label'],
                'montant' => $payment['montant'],
                'paid_at' => $payment['paid_at'],
            ], $this->paymentDocumentData($order)),
            'currency' => (string) config('restaurant.currency'),
            'legal_mentions' => is_string($legalMentions) && $legalMentions !== '' ? $legalMentions : null,
        ];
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

        return $this->downloadA4('pdf.daily-report', [
            'restaurant' => $this->restaurantInformation(self::COLOR_LOGO),
            'date' => $start->format('d/m/Y'),
            'generated_at' => $this->formatDate(now()),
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

        return $this->downloadA4('pdf.cash-report', [
            'restaurant' => $this->restaurantInformation(self::COLOR_LOGO),
            'date_from' => $this->formatDate($start),
            'date_to' => $this->formatDate($end),
            'generated_at' => $this->formatDate(now()),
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
            'restaurant' => $this->restaurantInformation(self::COLOR_LOGO),
            'tables' => $tables->map(fn (RestaurantTable $table): array => [
                'numero' => $table->numero,
                'url' => $table->qrUrl(),
                'qr_code' => 'data:image/svg+xml;base64,'.base64_encode($this->tableQrCodeService->svg($table)),
            ])->all(),
        ], 'qr-codes-tables.pdf');
    }

    /**
     * Charge en une fois tout ce que le ticket et la facture affichent.
     */
    private function loadOrderDocumentRelations(Order $order): void
    {
        $order->loadMissing([
            'restaurantTable',
            'user',
            'orderItems.menuItem',
            'payments',
        ]);
    }

    /**
     * Prépare les informations de commande communes au ticket et à la facture.
     *
     * Les montants sont calculés en centimes à partir des lignes déjà chargées, sans requête d'agrégation.
     *
     * @return array<string, mixed>
     */
    private function orderDocumentData(Order $order): array
    {
        $subtotalInCents = 0;
        $items = [];

        foreach ($order->orderItems as $item) {
            /** @var OrderItem $item */
            $unitPriceInCents = MoneyAmount::toCents((string) $item->getRawOriginal('prix_unitaire'));
            $lineTotalInCents = $unitPriceInCents * $item->quantite;
            $subtotalInCents += $lineTotalInCents;
            $items[] = [
                'nom' => $item->menuItem->nom,
                'quantite' => $item->quantite,
                'prix_unitaire' => MoneyAmount::fromCents($unitPriceInCents),
                'sous_total' => MoneyAmount::fromCents($lineTotalInCents),
            ];
        }

        return [
            'numero' => $order->id,
            'created_at' => $this->formatDate($order->created_at),
            'type' => $order->type,
            'origine' => $order->origine,
            'numero_table' => $order->restaurantTable?->numero,
            'nom_client' => $order->nom_client,
            'serveur' => $order->user?->name,
            'items' => $items,
            'sous_total' => MoneyAmount::fromCents($subtotalInCents),
            'total' => MoneyAmount::fromCents(MoneyAmount::toCents((string) $order->getRawOriginal('total'))),
        ];
    }

    /**
     * Prépare les paiements de la commande, avec la monnaie rendue quand le montant reçu en espèces est connu.
     *
     * @return list<array{mode: string, mode_label: string, montant: string, montant_recu: string|null, rendu: string|null, paid_at: string}>
     */
    private function paymentDocumentData(Order $order): array
    {
        return $order->payments
            ->sortBy('paid_at')
            ->map(function (Payment $payment): array {
                $amountInCents = MoneyAmount::toCents((string) $payment->getRawOriginal('montant'));
                $receivedAmount = $payment->getRawOriginal('montant_recu');
                $receivedInCents = $receivedAmount === null ? null : MoneyAmount::toCents((string) $receivedAmount);

                return [
                    'mode' => $payment->mode,
                    'mode_label' => $this->paymentModeLabel($payment->mode),
                    'montant' => MoneyAmount::fromCents($amountInCents),
                    'montant_recu' => $receivedInCents === null ? null : MoneyAmount::fromCents($receivedInCents),
                    'rendu' => $receivedInCents === null ? null : MoneyAmount::fromCents($receivedInCents - $amountInCents),
                    'paid_at' => $this->formatDate($payment->paid_at),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Retourne les informations d'en-tête configurées pour le restaurant, avec son logo.
     *
     * @return array{name: string, address: string, phone: string, logo: string|null}
     */
    private function restaurantInformation(string $logoFile): array
    {
        return [
            'name' => (string) config('restaurant.name'),
            'address' => (string) config('restaurant.address'),
            'phone' => (string) config('restaurant.phone'),
            'logo' => $this->logoDataUri($logoFile),
        ];
    }

    /**
     * Prépare un logo de resources/brand pour Dompdf et le retourne sous forme d'image intégrée.
     *
     * Le fichier est lu sur le disque local : aucun chargement distant n'est nécessaire.
     * Le PNG d'origine (1600 px, avec transparence) demanderait environ 3 secondes de traitement
     * à Dompdf à chaque PDF ; réduit à 360 px sur fond blanc, il s'intègre en quelques millisecondes.
     * Si GD ou le fichier manque, le PDF est produit sans logo et le problème est signalé dans les logs.
     */
    private function logoDataUri(string $logoFile): ?string
    {
        $path = resource_path('brand/'.$logoFile);
        $source = function_exists('imagecreatefrompng') && is_readable($path) ? @imagecreatefrompng($path) : false;

        if (! $source instanceof GdImage) {
            report(new RuntimeException('Impossible de préparer le logo des PDF : '.$path));

            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $logoHeight = max(1, (int) round($sourceHeight * self::LOGO_WIDTH / $sourceWidth));
        $logo = imagecreatetruecolor(self::LOGO_WIDTH, $logoHeight);

        if (! $logo instanceof GdImage) {
            report(new RuntimeException('Impossible de préparer le logo des PDF : '.$path));

            return null;
        }

        imagefill($logo, 0, 0, (int) imagecolorallocate($logo, 255, 255, 255));
        imagecopyresampled($logo, $source, 0, 0, 0, 0, self::LOGO_WIDTH, $logoHeight, $sourceWidth, $sourceHeight);

        ob_start();

        try {
            imagepng($logo);
            $png = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return 'data:image/png;base64,'.base64_encode($png);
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
     * Formate un jour, sans l'heure, dans le fuseau de l'application.
     */
    private function formatDay(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)
            ->setTimezone((string) config('app.timezone'))
            ->format('d/m/Y');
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
        return $this->localPdf(view($view, $data)->render())->download($filename);
    }

    /**
     * Rend un document A4 et numérote ses pages en bas, au centre : « Page 1 / 3 ».
     *
     * @param  array<string, mixed>  $data
     */
    private function downloadA4(string $view, array $data, string $filename): Response
    {
        $pdf = $this->localPdf(view($view, $data)->render())->setPaper('a4');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $fontMetrics = $dompdf->getFontMetrics();
        $font = $fontMetrics->getFont('DejaVu Sans');
        $fontSize = 7;
        $textWidth = $fontMetrics->getTextWidth('Page 1 / 1', $font, $fontSize);
        $canvas->page_text(
            ($canvas->get_width() - $textWidth) / 2,
            $canvas->get_height() - 22,
            'Page {PAGE_NUM} / {PAGE_COUNT}',
            $font,
            $fontSize,
            [0.45, 0.45, 0.45],
        );

        return $pdf->download($filename);
    }

    /**
     * Rend un ticket de 80 mm dont la hauteur suit son contenu, comme un ticket de supermarché.
     *
     * Dompdf ne calcule pas seul la hauteur d'une page : un premier rendu sur une page très haute
     * mesure le bas de l'élément #ticket, puis le ticket est rendu à cette hauteur exacte.
     *
     * @param  array<string, mixed>  $data
     */
    private function downloadTicket(string $view, array $data, string $filename): Response
    {
        $html = view($view, $data)->render();
        $ticketBottom = null;
        $measurement = $this->localPdf($html)->setPaper([0, 0, self::TICKET_WIDTH, self::MAX_PAGE_HEIGHT]);
        $measurement->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => function (Frame $frame) use (&$ticketBottom): void {
                $node = $frame->get_node();

                if ($node instanceof DOMElement && $node->getAttribute('id') === 'ticket') {
                    $ticketBottom = $frame->get_position('y') + $frame->get_margin_height();
                }
            },
        ]]);
        $measurement->render();

        $pageHeight = min(self::MAX_PAGE_HEIGHT, ceil((float) ($ticketBottom ?? self::MAX_PAGE_HEIGHT)) + 2);

        return $this->localPdf($html)
            ->setPaper([0, 0, self::TICKET_WIDTH, $pageHeight])
            ->download($filename);
    }

    /**
     * Prépare Dompdf pour un HTML déjà rendu, sans aucun chargement distant.
     *
     * Seuls les caractères utilisés sont intégrés dans le PDF : sans ce réglage, chaque document
     * embarque la police DejaVu entière et pèse près de 900 Ko.
     */
    private function localPdf(string $html): PdfDocument
    {
        return Pdf::loadHTML($html)
            ->setOption('isRemoteEnabled', false)
            ->setOption('isFontSubsettingEnabled', true);
    }
}
