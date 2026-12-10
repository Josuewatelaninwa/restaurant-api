<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $restaurant['name'] }} — Ticket #{{ $order['numero'] }}</title>
    {{-- Ticket de caisse de 80 mm, entièrement en noir pour les imprimantes thermiques. --}}
    <style>
        @page { margin: 0; }
        html, body { background-color: #ffffff; margin: 0; padding: 0; }
        body { color: #000000; font-family: "DejaVu Sans Mono", monospace; font-size: 8.5pt; line-height: 1.3; }
        #ticket { padding: 4mm 4mm 5mm; }
        p { margin: 0; }
        .restaurant-logo { margin-bottom: 1.5mm; width: 26mm; }
        .restaurant-name { font-size: 12pt; font-weight: bold; letter-spacing: 1pt; margin: 0 0 1mm; text-transform: uppercase; }
        .restaurant-contact { font-size: 8pt; }
        .separator { border-top: 1px dashed #000000; height: 0; margin: 2.5mm 0; }
        .ticket-number { font-size: 10pt; font-weight: bold; margin-bottom: 1mm; text-align: center; }
        table { border-collapse: collapse; width: 100%; }
        td { padding: 0.5mm 0; vertical-align: top; }
        .amount { padding-left: 2mm; text-align: right; white-space: nowrap; }
        .unit-price { font-size: 7.5pt; padding-left: 4mm; }
        .total td { font-size: 12pt; font-weight: bold; padding-top: 1.5mm; }
        .cash-detail td { font-size: 8pt; padding-left: 3mm; }
        .cash-detail td.amount { padding-left: 2mm; }
        .thanks { font-weight: bold; text-align: center; }
    </style>
</head>
<body>
    <div id="ticket">
        @include('pdf.partials.restaurant-header')

        <div class="separator"></div>

        <p class="ticket-number">TICKET #{{ $order['numero'] }}</p>
        <table>
            <tr>
                <td>Date</td>
                <td class="amount">{{ $order['created_at'] }}</td>
            </tr>
            @if ($order['type'] === 'sur_place')
                <tr>
                    <td>Table</td>
                    <td class="amount">{{ $order['numero_table'] }}</td>
                </tr>
            @else
                <tr>
                    <td colspan="2">À emporter</td>
                </tr>
                @if (! empty($order['nom_client']))
                    <tr>
                        <td>Client</td>
                        <td class="amount">{{ $order['nom_client'] }}</td>
                    </tr>
                @endif
            @endif
            @if (($order['origine'] ?? null) === 'qr')
                <tr>
                    <td colspan="2">Commande QR</td>
                </tr>
            @else
                <tr>
                    <td>Serveur</td>
                    <td class="amount">{{ $order['serveur'] }}</td>
                </tr>
            @endif
        </table>

        <div class="separator"></div>

        <table>
            @forelse ($order['items'] as $item)
                <tr>
                    <td>{{ $item['quantite'] }} x {{ $item['nom'] }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::amount($item['sous_total']) }}</td>
                </tr>
                @if ($item['quantite'] > 1)
                    <tr>
                        <td class="unit-price" colspan="2">à {{ \App\Services\PdfMoneyFormatter::amount($item['prix_unitaire']) }} l’unité</td>
                    </tr>
                @endif
            @empty
                <tr>
                    <td colspan="2">Aucun article.</td>
                </tr>
            @endforelse
        </table>

        <div class="separator"></div>

        <table>
            <tr>
                <td>Sous-total</td>
                <td class="amount">{{ \App\Services\PdfMoneyFormatter::amount($order['sous_total']) }}</td>
            </tr>
            <tr class="total">
                <td>TOTAL</td>
                <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($order['total']) }}</td>
            </tr>
        </table>

        <div class="separator"></div>

        @include('pdf.partials.receipt-payments', ['payments' => $payments])

        <div class="separator"></div>

        <p class="thanks">Merci de votre visite<br>— Le plaisir de bien servir</p>
    </div>
</body>
</html>
