<?php

namespace App\Http\Resources\Api;

use App\Models\Order;
use App\Models\Payment;
use App\Services\MoneyAmount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * Expose la commande et ses relations uniquement lorsqu'elles sont chargées.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $paidInCents = 0;

        /** @var Payment $payment */
        foreach ($this->payments as $payment) {
            $paidInCents += MoneyAmount::toCents((string) $payment->getRawOriginal('montant'));
        }

        $totalInCents = MoneyAmount::toCents((string) $this->resource->getRawOriginal('total'));

        return [
            'id' => $this->id,
            'type' => $this->type,
            'statut' => $this->statut->value,
            'nom_client' => $this->nom_client,
            'origine' => $this->origine,
            'total' => MoneyAmount::toNumber($totalInCents),
            'montant_paye' => MoneyAmount::toNumber($paidInCents),
            'reste_a_payer' => MoneyAmount::toNumber(max(0, $totalInCents - $paidInCents)),
            'table' => $this->whenLoaded('restaurantTable', fn () => $this->restaurantTable === null
                ? null
                : [
                    'id' => $this->restaurantTable->id,
                    'numero' => $this->restaurantTable->numero,
                ]),
            'serveur' => $this->whenLoaded('user', fn () => $this->user === null
                ? null
                : [
                    'id' => $this->user->id,
                    'nom' => $this->user->name,
                ]),
            'items' => OrderItemResource::collection($this->whenLoaded('orderItems')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'created_at' => $this->created_at,
            'validated_at' => $this->validated_at,
            'preparation_started_at' => $this->preparation_started_at,
            'ready_at' => $this->ready_at,
            'served_at' => $this->served_at,
        ];
    }
}
