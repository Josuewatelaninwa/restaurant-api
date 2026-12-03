<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rapport de caisse</title>
    <style>
        body { color: #222; font-family: "DejaVu Sans", sans-serif; font-size: 9px; }
        h1, h2 { margin: 0 0 8px; }
        h2 { font-size: 13px; margin-top: 18px; }
        p { margin: 4px 0; }
        .restaurant-header { border-bottom: 1px solid #999; margin-bottom: 16px; padding-bottom: 10px; }
        .restaurant-header p { color: #555; }
        table { border-collapse: collapse; margin-top: 8px; width: 100%; }
        th, td { border-bottom: 1px solid #ddd; padding: 6px 4px; text-align: left; }
        th { background: #f2f2f2; }
        .amount { text-align: right; white-space: nowrap; }
        .total { font-size: 12px; font-weight: bold; text-align: right; }
    </style>
</head>
<body>
    @include('pdf.partials.restaurant-header')

    <h2>Rapport de caisse</h2>
    <p><strong>Période :</strong> du {{ $date_from }} au {{ $date_to }}</p>
    <p><strong>Nombre de paiements :</strong> {{ $payment_count }}</p>

    <h2>Paiements</h2>
    @include('pdf.partials.cash-payments', ['payments' => $payments])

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

    <p class="total">Total général : {{ \App\Services\PdfMoneyFormatter::format($total) }}</p>
</body>
</html>
