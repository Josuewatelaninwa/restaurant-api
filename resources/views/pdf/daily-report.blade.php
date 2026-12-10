@php
    $statusLabels = [
        'a_valider' => 'À valider',
        'en_attente' => 'En attente',
        'en_preparation' => 'En préparation',
        'prete' => 'Prête',
        'servie' => 'Servie',
        'payee' => 'Payée',
        'annulee' => 'Annulée',
    ];
    $typeLabels = ['sur_place' => 'Sur place', 'emporter' => 'À emporter'];
    $formatMinutes = fn (?float $minutes): string => $minutes === null ? '—' : number_format($minutes, 1, ',', ' ').' min';
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $restaurant['name'] }} — Rapport journalier du {{ $date }}</title>
    @include('pdf.partials.document-styles')
    {{-- Mise en page resserrée pour tenir sur une page, même avec dix plats dans le classement. --}}
    <style>
        @page { margin: 10mm 14mm 18mm 14mm; }
        .restaurant-logo { height: 17mm; }
        th, td { padding-bottom: 3px; padding-top: 3px; }
    </style>
</head>
<body>
    @include('pdf.partials.restaurant-header', [
        'documentTitle' => 'Rapport journalier',
        'documentPeriod' => 'Journée du '.$date,
        'generatedAt' => $generated_at ?? null,
    ])

    <table class="metrics metrics-4">
        <tr>
            <td>
                <span class="metric-label">Chiffre d'affaires</span>
                <span class="metric-value">{{ \App\Services\PdfMoneyFormatter::format($summary['chiffre_affaires']) }}</span>
            </td>
            <td>
                <span class="metric-label">Commandes</span>
                <span class="metric-value">{{ $summary['nombre_commandes'] }}</span>
            </td>
            <td>
                <span class="metric-label">Panier moyen</span>
                <span class="metric-value">{{ \App\Services\PdfMoneyFormatter::format($summary['panier_moyen']) }}</span>
            </td>
            <td>
                <span class="metric-label">Taux d'annulation</span>
                <span class="metric-value">{{ number_format($summary['taux_annulation'], 1, ',', ' ') }} %</span>
            </td>
        </tr>
    </table>

    <table class="layout">
        <tr>
            <td class="layout-cell layout-left">
                <h2>Commandes par statut</h2>
                <table>
                    <thead><tr><th>Statut</th><th class="amount">Nombre</th></tr></thead>
                    <tbody>
                        @forelse ($summary['commandes_par_statut'] as $status => $count)
                            <tr><td>{{ $statusLabels[$status] ?? str_replace('_', ' ', $status) }}</td><td class="amount">{{ $count }}</td></tr>
                        @empty
                            <tr><td class="empty" colspan="2">Aucune commande.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td class="layout-cell layout-right">
                <h2>Commandes par type</h2>
                <table>
                    <thead><tr><th>Type</th><th class="amount">Nombre</th></tr></thead>
                    <tbody>
                        @forelse ($summary['commandes_par_type'] as $type => $count)
                            <tr><td>{{ $typeLabels[$type] ?? str_replace('_', ' ', $type) }}</td><td class="amount">{{ $count }}</td></tr>
                        @empty
                            <tr><td class="empty" colspan="2">Aucune commande.</td></tr>
                        @endforelse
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
                            <tr><td class="empty" colspan="2">Aucun paiement.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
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
                <tr><td class="empty" colspan="3">Aucun plat vendu.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Temps moyens en cuisine</h2>
    <table class="metrics metrics-3">
        <tr>
            <td>
                <span class="metric-label">Attente avant préparation</span>
                <span class="metric-value">{{ $formatMinutes($kitchen['temps_moyen_attente_minutes']) }}</span>
                <span class="metric-note">sur {{ $kitchen['nombre_commandes_attente'] }} commande(s)</span>
            </td>
            <td>
                <span class="metric-label">Préparation</span>
                <span class="metric-value">{{ $formatMinutes($kitchen['temps_moyen_preparation_minutes']) }}</span>
                <span class="metric-note">sur {{ $kitchen['nombre_commandes_preparation'] }} commande(s)</span>
            </td>
            <td>
                <span class="metric-label">Service</span>
                <span class="metric-value">{{ $formatMinutes($kitchen['temps_moyen_service_minutes']) }}</span>
                <span class="metric-note">sur {{ $kitchen['nombre_commandes_service'] }} commande(s)</span>
            </td>
        </tr>
    </table>
</body>
</html>
