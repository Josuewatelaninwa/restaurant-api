<?php

namespace App\Http\Resources\Api;

use App\Models\Payment;
use App\Services\MoneyAmount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * Expose les informations publiques d'un paiement.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'montant' => MoneyAmount::toNumber(
                MoneyAmount::toCents((string) $this->resource->getRawOriginal('montant')),
            ),
            'mode' => $this->mode,
            'caissier' => $this->whenLoaded('caissier', fn () => [
                'id' => $this->caissier->id,
                'nom' => $this->caissier->name,
            ]),
            'paid_at' => $this->paid_at,
            'rendu' => $this->when(
                array_key_exists('rendu', $this->resource->getAttributes()),
                fn (): float => MoneyAmount::toNumber(
                    MoneyAmount::toCents((string) $this->resource->getAttribute('rendu')),
                ),
            ),
        ];
    }
}
