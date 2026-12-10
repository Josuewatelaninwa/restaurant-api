<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Events\OrderCreated;
use App\Events\OrderStatusChanged;
use App\Events\OrderUpdated;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    private const MAX_ORDER_TOTAL_CENTS = 9_999_999_999;

    private const MAX_PENDING_QR_ORDERS_PER_TABLE = 3;

    /**
     * Crée une commande prise par un serveur, confirmée dès sa création, à partir des prix en base.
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

            return $this->storeOrder([
                'type' => $attributes['type'],
                'user_id' => $server->id,
                'nom_client' => $attributes['nom_client'] ?? null,
                'statut' => OrderStatus::EnAttente,
                'origine' => 'serveur',
                'validated_at' => now(),
            ], $attributes['items'], $table);
        });
    }

    /**
     * Enregistre une commande passée depuis le QR code d'une table, sans serveur,
     * en attente de validation, dans la limite des commandes non encore confirmées.
     *
     * Une commande à emporter garde la table du QR code comme origine, mais ne l'occupe pas.
     *
     * @param  array<int, array{menu_item_id: int, quantite: int}>  $items
     */
    public function createQrOrder(
        RestaurantTable $table,
        array $items,
        ?string $customerName,
        string $type = 'sur_place',
    ): Order {
        return DB::transaction(function () use ($table, $items, $customerName, $type): Order {
            $lockedTable = RestaurantTable::query()
                ->whereKey($table->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $pendingOrderCount = $lockedTable->qrOrders()
                ->where('statut', OrderStatus::AValider->value)
                ->count();

            if ($pendingOrderCount >= self::MAX_PENDING_QR_ORDERS_PER_TABLE) {
                throw ValidationException::withMessages([
                    'quantites' => [
                        'Vous avez déjà '.self::MAX_PENDING_QR_ORDERS_PER_TABLE
                            .' commandes en attente de confirmation. Un serveur va passer les confirmer.',
                    ],
                ]);
            }

            $isTakeaway = $type === 'emporter';

            return $this->storeOrder([
                'type' => $isTakeaway ? 'emporter' : 'sur_place',
                'qr_table_id' => $lockedTable->id,
                'user_id' => null,
                'nom_client' => $customerName,
                'statut' => OrderStatus::AValider,
                'origine' => 'qr',
                'validated_at' => null,
            ], $items, $isTakeaway ? null : $lockedTable);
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
                'total' => MoneyAmount::fromCents($pricedItems['total_cents']),
            ]);
            OrderUpdated::dispatch($lockedOrder);

            return $lockedOrder->load([
                'restaurantTable',
                'user',
                'orderItems.menuItem',
                'payments.caissier',
            ]);
        });
    }

    /**
     * Verrouille la commande, autorise la transition et renseigne son horodatage.
     *
     * Valider une commande passée par QR code l'attribue au serveur qui la valide.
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

            if ($currentStatus === OrderStatus::AValider && $nextStatus === OrderStatus::EnAttente) {
                $lockedOrder->user_id = $actor->id;
                $lockedOrder->validated_at = now();
            }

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

            OrderStatusChanged::dispatch($lockedOrder, $currentStatus);

            return $lockedOrder->load([
                'restaurantTable',
                'user',
                'orderItems.menuItem',
                'payments.caissier',
            ]);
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
     * Crée la commande et ses lignes au prix de la base, puis marque la table comme occupée.
     *
     * @param  array<string, mixed>  $orderAttributes
     * @param  array<int, array{menu_item_id: int, quantite: int, note?: string|null}>  $items
     */
    private function storeOrder(array $orderAttributes, array $items, ?RestaurantTable $table): Order
    {
        $pricedItems = $this->priceItems($items);
        $order = Order::query()->create([
            ...$orderAttributes,
            'restaurant_table_id' => $table?->id,
            'total' => MoneyAmount::fromCents($pricedItems['total_cents']),
        ]);

        foreach ($pricedItems['items'] as $item) {
            $order->orderItems()->create($item);
        }

        if ($table !== null) {
            $table->update(['statut' => 'occupee']);
        }

        OrderCreated::dispatch($order);

        return $order->load([
            'restaurantTable',
            'user',
            'orderItems.menuItem',
            'payments.caissier',
        ]);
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
            $unitPriceCents = MoneyAmount::toCents((string) $menuItem->getRawOriginal('prix'));
            $totalCents += $unitPriceCents * $quantity;

            if ($totalCents > self::MAX_ORDER_TOTAL_CENTS) {
                throw ValidationException::withMessages([
                    'items' => ['Le total de la commande dépasse le montant maximal autorisé.'],
                ]);
            }

            $pricedItems[] = [
                'menu_item_id' => $menuItemId,
                'quantite' => $quantity,
                'prix_unitaire' => MoneyAmount::fromCents($unitPriceCents),
                'note' => $item['note'] ?? null,
            ];
        }

        return [
            'items' => $pricedItems,
            'total_cents' => $totalCents,
        ];
    }
}
