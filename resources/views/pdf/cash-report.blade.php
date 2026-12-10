<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $restaurant['name'] }} — Rapport de caisse du {{ $date_from }} au {{ $date_to }}</title>
    @include('pdf.partials.document-styles')
    <style>
        body { font-size: 9px; }
    </style>
</head>
<body>
    @include('pdf.partials.restaurant-header', [
        'documentTitle' => 'Rapport de caisse',
        'documentPeriod' => 'Du '.$date_from.' au '.$date_to,
        'generatedAt' => $generated_at ?? null,
    ])

    <table class="metrics">
        <tr>
            <td>
                <span class="metric-label">Nombre de paiements</span>
                <span class="metric-value">{{ $payment_count }}</span>
            </td>
            <td>
                <span class="metric-label">Total encaissé</span>
                <span class="metric-value">{{ \App\Services\PdfMoneyFormatter::format($total) }}</span>
            </td>
        </tr>
    </table>

    <h2>Totaux par mode</h2>
    <table>
        <thead><tr><th>Mode</th><th class="amount">Montant</th></tr></thead>
        <tbody>
            @foreach ($mode_totals as $modeTotal)
                <tr>
                    <td>{{ $modeTotal['mode_label'] }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($modeTotal['montant']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Paiements</h2>
    @include('pdf.partials.cash-payments', ['payments' => $payments])

    <p class="grand-total">Total général : {{ \App\Services\PdfMoneyFormatter::format($total) }}</p>
</body>
</html>
