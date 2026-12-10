<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $restaurant['name'] }} — Facture {{ $invoice['numero'] }}</title>
    @include('pdf.partials.document-styles')
    <style>
        .invoice-title { color: #101010; font-size: 20px; font-weight: bold; letter-spacing: 1px; margin: 4px 0 12px; text-align: center; }
        .invoice-title span { color: #8A5A00; }
        .box { border: 1px solid #e4e4e4; border-top: 3px solid #F59E0B; height: 19mm; padding: 8px 10px; }
        .box-title { color: #8A5A00; font-size: 8.5px; font-weight: bold; margin-bottom: 4px; text-transform: uppercase; }
        .customer-name { color: #101010; font-size: 12px; font-weight: bold; }
        td.totals-spacer { width: 55%; }
        td.totals-cell { width: 45%; }
        table.totals td, table.totals tbody tr:nth-child(even) td { background-color: #ffffff; border-bottom: 1px solid #e4e4e4; padding: 5px 6px; }
        table.totals tr.grand td { border-bottom: 0; border-top: 2px solid #101010; color: #101010; font-size: 13px; font-weight: bold; padding-top: 7px; }
        .paid-status { color: #8A5A00; font-size: 9px; font-weight: bold; margin-top: 6px; text-align: right; text-transform: uppercase; }
        .invoice-footer { border-top: 1px solid #d9d9d9; bottom: -13mm; color: #666666; font-size: 7.5px; height: 10mm; left: 0; padding-top: 2mm; position: fixed; right: 0; text-align: center; }
        .invoice-footer p { margin: 1px 0; }
    </style>
</head>
<body>
    <div class="invoice-footer">
        <p>
            Facture acquittée{{ $invoice['paid_at'] ? ' le '.$invoice['paid_at'] : '' }}.
            Montants exprimés en {{ $currency }}. Facture n° {{ $invoice['numero'] }} émise le {{ $invoice['issued_at'] }}.
        </p>
        @if (! empty($legal_mentions))
            <p>{{ $legal_mentions }}</p>
        @endif
        <p>Merci de votre visite — Le plaisir de bien servir</p>
    </div>

    @include('pdf.partials.restaurant-header')

    <p class="invoice-title">FACTURE N° <span>{{ $invoice['numero'] }}</span></p>

    <table class="layout">
        <tr>
            <td class="layout-cell layout-left">
                <div class="box">
                    <p class="box-title">Client</p>
                    <p class="customer-name">{{ $order['nom_client'] ?: 'Client de passage' }}</p>
                    <p>{{ $order['type'] === 'sur_place' ? 'Sur place — table n° '.$order['numero_table'] : 'À emporter' }}</p>
                </div>
            </td>
            <td class="layout-cell layout-right">
                <div class="box">
                    <p class="box-title">Facture</p>
                    <p><strong>Date :</strong> {{ $invoice['issued_at'] }}</p>
                    <p><strong>Commande :</strong> #{{ $order['numero'] }} du {{ $order['created_at'] }}</p>
                    @if (($order['origine'] ?? null) === 'qr')
                        <p><strong>Origine :</strong> Commande QR</p>
                    @else
                        <p><strong>Serveur :</strong> {{ $order['serveur'] }}</p>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <h2>Détail</h2>
    <table>
        <thead>
            <tr>
                <th>Désignation</th>
                <th class="amount">Quantité</th>
                <th class="amount">Prix unitaire</th>
                <th class="amount">Montant</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($order['items'] as $item)
                <tr>
                    <td>{{ $item['nom'] }}</td>
                    <td class="amount">{{ $item['quantite'] }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($item['prix_unitaire'], $currency) }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($item['sous_total'], $currency) }}</td>
                </tr>
            @empty
                <tr>
                    <td class="empty" colspan="4">Aucun article.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="layout" style="margin-top: 10px;">
        <tr>
            <td class="layout-cell totals-spacer"></td>
            <td class="layout-cell totals-cell">
                <table class="totals">
                    <tr>
                        <td>Sous-total</td>
                        <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($order['sous_total'], $currency) }}</td>
                    </tr>
                    <tr class="grand">
                        <td>Total</td>
                        <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($order['total'], $currency) }}</td>
                    </tr>
                </table>
                <p class="paid-status">Payée</p>
            </td>
        </tr>
    </table>

    <h2>Paiement</h2>
    <table>
        <thead>
            <tr>
                <th>Mode de paiement</th>
                <th class="amount">Date</th>
                <th class="amount">Montant</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td>{{ $payment['mode_label'] }}</td>
                    <td class="amount">{{ $payment['paid_at'] }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($payment['montant'], $currency) }}</td>
                </tr>
            @empty
                <tr>
                    <td class="empty" colspan="3">Aucun paiement.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
