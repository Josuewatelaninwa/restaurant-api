<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    private const MAX_ORDER_TOTAL_CENTS = 9_999_999_999;

    /**
     * Crée une commande et ses lignes à partir des prix enregistrés en base.
     *
     * @param  array{
     *     type: string,
     *     restaurant_table_id?: int|null,
     *     nom_client?: string|null,
     *     items: array<int, array{menu_item_id: int, quantite: int, note?: string|null}>
     * }  $attributes
     */
    public function createOrder(array $attributes, User $server): Order
    {
        return DB::transaction(function () use ($attributes, $server): Order {
            $table = null;

            if ($attributes['type'] === 'sur_place') {
                $table = RestaurantTable::query()
                    ->whereKey($attributes['restaurant_table_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $pricedItems = $this->priceItems($attributes['items']);
            $order = Order::query()->create([
                'type' => $attributes['type'],
                'restaurant_table_id' => $table?->id,
                'user_id' => $server->id,
                'nom_client' => $attributes['nom_client'] ?? null,
                'statut' => OrderStatus::EnAttente,
                'total' => $this->formatCents($pricedItems['total_cents']),
            ]);

            foreach ($pricedItems['items'] as $item) {
                $order->orderItems()->create($item);
            }

            if ($table !== null) {
                $table->update(['statut' => 'occupee']);
            }

            return $order->load(['restaurantTable', 'user', 'orderItems.menuItem']);
        });
    }

    /**
     * Remplace les articles d'une commande en attente et recalcule son total.
     *
     * @param  array<int, array{menu_item_id: int, quantite: int, note?: string|null}>  $items
     */
    public function updateItems(Order $order, array $items): Order
    {
        return DB::transaction(function () use ($order, $items): Order {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->statut !== OrderStatus::EnAttente) {
                abort(409, 'Les articles ne peuvent être modifiés que lorsque la commande est en attente.');
            }

            $pricedItems = $this->priceItems($items);
            $lockedOrder->orderItems()->delete();

            foreach ($pricedItems['items'] as $item) {
                $lockedOrder->orderItems()->create($item);
            }

            $lockedOrder->update([
                'total' => $this->formatCents($pricedItems['total_cents']),
            ]);

            return $lockedOrder->load(['restaurantTable', 'user', 'orderItems.menuItem']);
        });
    }

    /**
     * Verrouille la commande, autorise la transition et renseigne son horodatage.
     */
    public function changeStatus(Order $order, OrderStatus $nextStatus, User $actor): Order
    {
        return DB::transaction(function () use ($order, $nextStatus, $actor): Order {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $currentStatus = $lockedOrder->statut;

            if (! $currentStatus->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'statut' => [
                        "Transition impossible depuis le statut « {$currentStatus->value} » vers « {$nextStatus->value} ».",
                    ],
                ]);
            }

            $allowedRoles = $currentStatus->allowedRolesToTransitionTo($nextStatus);

            if (! in_array($actor->role, $allowedRoles, true)) {
                abort(403, 'Votre rôle ne permet pas cette transition de statut.');
            }

            if (
                $actor->role === 'serveur'
                && $currentStatus === OrderStatus::EnAttente
                && $nextStatus === OrderStatus::Annulee
                && $lockedOrder->user_id !== $actor->id
            ) {
                abort(403, 'Vous ne pouvez annuler que vos propres commandes.');
            }

            $lockedOrder->statut = $nextStatus;

            match ($nextStatus) {
                OrderStatus::EnPreparation => $lockedOrder->preparation_started_at = now(),
                OrderStatus::Prete => $lockedOrder->ready_at = now(),
                OrderStatus::Servie => $lockedOrder->served_at = now(),
                default => null,
            };

            $lockedOrder->save();

            if ($nextStatus === OrderStatus::Annulee && $lockedOrder->restaurant_table_id !== null) {
                $table = RestaurantTable::query()->findOrFail($lockedOrder->restaurant_table_id);
                $this->releaseTableIfNoActiveOrders($table);
            }

            return $lockedOrder->load(['restaurantTable', 'user', 'orderItems.menuItem']);
        });
    }

    /**
     * Libère une table lorsqu'elle n'a plus de commande active, notamment après un paiement.
     */
    public function releaseTableIfNoActiveOrders(RestaurantTable $table): void
    {
        DB::transaction(function () use ($table): void {
            $lockedTable = RestaurantTable::query()
                ->whereKey($table->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $hasActiveOrders = $lockedTable->orders()
                ->whereNotIn('statut', [OrderStatus::Payee->value, OrderStatus::Annulee->value])
                ->exists();

            if (! $hasActiveOrders) {
                $lockedTable->update(['statut' => 'libre']);
            }
        });
    }

    /**
     * Résout les plats disponibles et calcule les prix depuis la base en centimes.
     *
     * @param  array<int, array{menu_item_id: int, quantite: int, note?: string|null}>  $items
     * @return array{
     *     items: array<int, array{menu_item_id: int, quantite: int, prix_unitaire: string, note: string|null}>,
     *     total_cents: int
     * }
     */
    private function priceItems(array $items): array
    {
        $menuItems = MenuItem::query()
            ->whereKey(array_column($items, 'menu_item_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $pricedItems = [];
        $totalCents = 0;

        foreach ($items as $item) {
            $menuItemId = (int) $item['menu_item_id'];
            $menuItem = $menuItems->get($menuItemId);

            if (! $menuItem) {
                throw ValidationException::withMessages([
                    'items' => ["Le plat numéro {$menuItemId} n’existe plus."],
                ]);
            }

            if (! $menuItem->disponible) {
                throw ValidationException::withMessages([
                    'items' => ["Le plat « {$menuItem->nom} » n’est pas disponible."],
                ]);
            }

            $quantity = (int) $item['quantite'];
            $unitPriceCents = $this->toCents((string) $menuItem->getRawOriginal('prix'));
            $totalCents += $unitPriceCents * $quantity;

            if ($totalCents > self::MAX_ORDER_TOTAL_CENTS) {
                throw ValidationException::withMessages([
                    'items' => ['Le total de la commande dépasse le montant maximal autorisé.'],
                ]);
            }

            $pricedItems[] = [
                'menu_item_id' => $menuItemId,
                'quantite' => $quantity,
                'prix_unitaire' => $this->formatCents($unitPriceCents),
                'note' => $item['note'] ?? null,
            ];
        }

        return [
            'items' => $pricedItems,
            'total_cents' => $totalCents,
        ];
    }

    /**
     * Convertit une valeur décimale à deux chiffres en centimes sans addition flottante.
     */
    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '00');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    /**
     * Formate un montant en centimes au format décimal attendu par MySQL.
     */
    private function formatCents(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
