<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    /**
     * Construit le service avec la logique de libération des tables des commandes.
     */
    public function __construct(private OrderService $orderService) {}

    /**
     * Enregistre un paiement et solde la commande lorsque son total est atteint.
     *
     * @param  array{mode: string, montant: string|int|float, montant_recu?: string|int|float|null}  $data
     */
    public function recordPayment(Order $order, array $data, User $cashier): Payment
    {
        return DB::transaction(function () use ($order, $data, $cashier): Payment {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->statut !== OrderStatus::Servie) {
                abort(
                    409,
                    "Le paiement est impossible : la commande doit être servie, son statut actuel est « {$lockedOrder->statut->value} ».",
                );
            }

            $amountInCents = MoneyAmount::toCents($data['montant']);

            if ($amountInCents <= 0) {
                throw ValidationException::withMessages([
                    'montant' => ['Le montant doit être strictement supérieur à zéro.'],
                ]);
            }

            $alreadyPaidInCents = 0;

            foreach ($lockedOrder->payments()->get(['montant']) as $existingPayment) {
                $alreadyPaidInCents += MoneyAmount::toCents(
                    (string) $existingPayment->getRawOriginal('montant'),
                );
            }

            $totalInCents = MoneyAmount::toCents((string) $lockedOrder->getRawOriginal('total'));
            $remainingInCents = $totalInCents - $alreadyPaidInCents;

            if ($amountInCents > $remainingInCents) {
                throw ValidationException::withMessages([
                    'montant' => [
                        'Le montant dépasse le reste à payer de '.MoneyAmount::fromCents(max(0, $remainingInCents)).'.',
                    ],
                ]);
            }

            $changeInCents = null;
            $receivedInCents = null;

            if (isset($data['montant_recu'])) {
                if ($data['mode'] !== 'especes') {
                    throw ValidationException::withMessages([
                        'montant_recu' => ['Le montant reçu est réservé aux paiements en espèces.'],
                    ]);
                }

                $receivedInCents = MoneyAmount::toCents($data['montant_recu']);

                if ($receivedInCents < $amountInCents) {
                    throw ValidationException::withMessages([
                        'montant_recu' => ['Le montant reçu doit être supérieur ou égal au montant du paiement.'],
                    ]);
                }

                $changeInCents = $receivedInCents - $amountInCents;
            }

            $payment = $lockedOrder->payments()->create([
                'montant' => MoneyAmount::fromCents($amountInCents),
                'montant_recu' => $receivedInCents === null ? null : MoneyAmount::fromCents($receivedInCents),
                'mode' => $data['mode'],
                'caissier_id' => $cashier->id,
                'paid_at' => now(),
            ]);

            if ($changeInCents !== null) {
                $payment->setAttribute('rendu', MoneyAmount::fromCents($changeInCents));
            }

            if ($alreadyPaidInCents + $amountInCents === $totalInCents) {
                $lockedOrder->statut = OrderStatus::Payee;
                $lockedOrder->save();

                if ($lockedOrder->restaurant_table_id !== null) {
                    $table = RestaurantTable::query()->findOrFail($lockedOrder->restaurant_table_id);
                    $this->orderService->releaseTableIfNoActiveOrders($table);
                }

                OrderStatusChanged::dispatch($lockedOrder, OrderStatus::Servie);
            }

            return $payment->load(['order', 'caissier']);
        });
    }
}
