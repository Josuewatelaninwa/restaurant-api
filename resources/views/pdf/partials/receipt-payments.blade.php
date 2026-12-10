{{-- Paiements du ticket de caisse : mode et montant, puis la monnaie rendue quand le montant reçu en espèces est connu. --}}
<table>
    @forelse ($payments as $payment)
        <tr>
            <td>{{ $payment['mode_label'] }}</td>
            <td class="amount">{{ \App\Services\PdfMoneyFormatter::amount($payment['montant']) }}</td>
        </tr>
        @if (($payment['rendu'] ?? null) !== null)
            <tr class="cash-detail">
                <td>Montant reçu</td>
                <td class="amount">{{ \App\Services\PdfMoneyFormatter::amount($payment['montant_recu']) }}</td>
            </tr>
            <tr class="cash-detail">
                <td>Monnaie rendue</td>
                <td class="amount">{{ \App\Services\PdfMoneyFormatter::amount($payment['rendu']) }}</td>
            </tr>
        @endif
    @empty
        <tr>
            <td colspan="2">Aucun paiement.</td>
        </tr>
    @endforelse
</table>
