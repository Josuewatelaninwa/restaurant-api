<section>
    <h2>Paiements</h2>
    <table>
        <thead>
            <tr>
                <th>Mode</th>
                <th class="amount">Montant</th>
                <th>Date</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td>{{ $payment['mode_label'] }}</td>
                    <td class="amount">{{ \App\Services\PdfMoneyFormatter::format($payment['montant']) }}</td>
                    <td>{{ $payment['paid_at'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3">Aucun paiement.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</section>
