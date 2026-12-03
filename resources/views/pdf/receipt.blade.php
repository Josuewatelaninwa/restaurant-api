<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçu de commande #{{ $order['numero'] }}</title>
    <style>
        body { color: #222; font-family: "DejaVu Sans", sans-serif; font-size: 11px; }
        h1, h2 { margin: 0 0 8px; }
        h2 { margin-top: 20px; font-size: 14px; }
        p { margin: 4px 0; }
        .restaurant-header { border-bottom: 1px solid #999; margin-bottom: 18px; padding-bottom: 10px; }
        .restaurant-header p { color: #555; }
        table { border-collapse: collapse; margin-top: 8px; width: 100%; }
        th, td { border-bottom: 1px solid #ddd; padding: 7px 5px; text-align: left; }
        th { background: #f2f2f2; }
        .amount { text-align: right; white-space: nowrap; }
        .total { border-top: 2px solid #333; font-size: 14px; font-weight: bold; margin-top: 18px; padding-top: 10px; text-align: right; }
    </style>
</head>
<body>
    @include('pdf.partials.restaurant-header')

    <h2>Reçu de commande</h2>
    <p><strong>Numéro :</strong> #{{ $order['numero'] }}</p>
    <p><strong>Date :</strong> {{ $order['created_at'] }}</p>
    <p><strong>Type :</strong> {{ $order['type'] === 'sur_place' ? 'Sur place' : 'À emporter' }}</p>
    @if ($order['type'] === 'sur_place')
        <p><strong>Table :</strong> {{ $order['numero_table'] }}</p>
    @else
        <p><strong>Client :</strong> {{ $order['nom_client'] }}</p>
    @endif
    <p><strong>Serveur :</strong> {{ $order['serveur'] }}</p>

    <table>
        <thead>
            <tr>
                <th>Plat</th>
                <th class="amount">Quantité</th>
                <th class="amount">Prix unitaire</th>
                <th class="amount">Sous-total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($order['items'] as $item)
                <tr>
                    <td>{{ $item['nom'] }}</td>
                    <td class="amount">{{ $item['quantite'] }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($item['prix_unitaire']) }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($item['sous_total']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4">Aucun article.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p class="total">Total : {{ \App\Services\PdfMoneyFormatter::format($order['total']) }}</p>

    @include('pdf.partials.receipt-payments', ['payments' => $payments])
</body>
</html>
