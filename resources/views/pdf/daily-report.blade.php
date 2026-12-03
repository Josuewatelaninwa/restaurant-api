<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Rapport journalier - {{ $date }}</title>
    <style>
        body { color: #222; font-family: "DejaVu Sans", sans-serif; font-size: 10px; }
        h1, h2 { margin: 0 0 8px; }
        h2 { border-bottom: 1px solid #bbb; font-size: 13px; margin-top: 18px; padding-bottom: 4px; }
        p { margin: 4px 0; }
        .restaurant-header { border-bottom: 1px solid #999; margin-bottom: 16px; padding-bottom: 10px; }
        .restaurant-header p { color: #555; }
        table { border-collapse: collapse; margin-top: 6px; width: 100%; }
        th, td { border-bottom: 1px solid #ddd; padding: 6px 5px; text-align: left; }
        th { background: #f2f2f2; }
        .amount { text-align: right; white-space: nowrap; }
        .metrics { width: 100%; }
        .metrics td { border: 0; width: 50%; }
    </style>
</head>
<body>
    @include('pdf.partials.restaurant-header')

    <h2>Rapport journalier — {{ $date }}</h2>
    <table class="metrics">
        <tr>
            <td><strong>Chiffre d'affaires :</strong> {{ \App\Services\PdfMoneyFormatter::format($summary['chiffre_affaires']) }}</td>
            <td><strong>Commandes :</strong> {{ $summary['nombre_commandes'] }}</td>
        </tr>
        <tr>
            <td><strong>Panier moyen :</strong> {{ \App\Services\PdfMoneyFormatter::format($summary['panier_moyen']) }}</td>
            <td><strong>Taux d'annulation :</strong> {{ number_format($summary['taux_annulation'], 1, ',', ' ') }} %</td>
        </tr>
    </table>

    <h2>Commandes par statut</h2>
    <table>
        <thead><tr><th>Statut</th><th class="amount">Nombre</th></tr></thead>
        <tbody>
            @foreach ($summary['commandes_par_statut'] as $status => $count)
                <tr><td>{{ str_replace('_', ' ', $status) }}</td><td class="amount">{{ $count }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h2>Commandes par type</h2>
    <table>
        <thead><tr><th>Type</th><th class="amount">Nombre</th></tr></thead>
        <tbody>
            @foreach ($summary['commandes_par_type'] as $type => $count)
                <tr><td>{{ str_replace('_', ' ', $type) }}</td><td class="amount">{{ $count }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h2>Paiements par mode</h2>
    <table>
        <thead><tr><th>Mode</th><th class="amount">Montant</th></tr></thead>
        <tbody>
            @forelse ($payments_by_mode as $paymentMode)
                <tr>
                    <td>{{ $paymentMode['mode_label'] }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($paymentMode['montant']) }}</td>
                </tr>
            @empty
                <tr><td colspan="2">Aucun paiement.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Top 10 des plats</h2>
    <table>
        <thead><tr><th>Plat</th><th class="amount">Quantité</th><th class="amount">Chiffre d'affaires</th></tr></thead>
        <tbody>
            @forelse ($top_items as $item)
                <tr>
                    <td>{{ $item['nom'] }}</td>
                    <td class="amount">{{ $item['quantite_totale'] }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($item['chiffre_affaires']) }}</td>
                </tr>
            @empty
                <tr><td colspan="3">Aucun plat vendu.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Temps moyens en cuisine</h2>
    <table>
        <thead><tr><th>Étape</th><th class="amount">Moyenne</th><th class="amount">Commandes prises en compte</th></tr></thead>
        <tbody>
            <tr>
                <td>Attente avant préparation</td>
                <td class="amount">{{ $kitchen['temps_moyen_attente_minutes'] === null ? '—' : number_format($kitchen['temps_moyen_attente_minutes'], 1, ',', ' ').' min' }}</td>
                <td class="amount">{{ $kitchen['nombre_commandes_attente'] }}</td>
            </tr>
            <tr>
                <td>Préparation</td>
                <td class="amount">{{ $kitchen['temps_moyen_preparation_minutes'] === null ? '—' : number_format($kitchen['temps_moyen_preparation_minutes'], 1, ',', ' ').' min' }}</td>
                <td class="amount">{{ $kitchen['nombre_commandes_preparation'] }}</td>
            </tr>
            <tr>
                <td>Service</td>
                <td class="amount">{{ $kitchen['temps_moyen_service_minutes'] === null ? '—' : number_format($kitchen['temps_moyen_service_minutes'], 1, ',', ' ').' min' }}</td>
                <td class="amount">{{ $kitchen['nombre_commandes_service'] }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
