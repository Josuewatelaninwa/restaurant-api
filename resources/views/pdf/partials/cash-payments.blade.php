<table>
    <thead>
        <tr>
            <th>Commande</th>
            <th>Caissier</th>
            <th>Mode</th>
            <th class="amount">Montant</th>
            <th>Date</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($payments as $payment)
            <tr>
                <td>#{{ $payment['numero_commande'] }}</td>
                <td>{{ $payment['caissier'] }}</td>
                <td>{{ $payment['mode_label'] }}</td>
                <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($payment['montant']) }}</td>
                <td>{{ $payment['paid_at'] }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="5">Aucun paiement pour cette période.</td>
            </tr>
        @endforelse
    </tbody>
</table>
