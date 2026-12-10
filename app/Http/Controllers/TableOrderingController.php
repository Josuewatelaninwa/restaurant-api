<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Requests\StoreServiceCallRequest;
use App\Http\Requests\StoreTableOrderRequest;
use App\Http\Requests\UpdateTableCartRequest;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Services\MoneyAmount;
use App\Services\OrderService;
use App\Services\ServiceCallService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TableOrderingController extends Controller
{
    /**
     * Affiche au client le menu disponible, son panier, ses commandes en cours et ses appels en attente.
     */
    public function show(Request $request, RestaurantTable $table): View
    {
        $categories = Category::query()
            ->whereHas('menuItems', fn (Builder $query) => $query->where('disponible', true))
            ->with(['menuItems' => fn (HasMany $query) => $query->where('disponible', true)->orderBy('nom')])
            ->orderBy('nom')
            ->get();
        $activeOrders = Order::query()
            ->linkedToTable($table)
            ->whereNotIn('statut', [OrderStatus::Payee->value, OrderStatus::Annulee->value])
            ->with('orderItems.menuItem')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
        $pendingCallTypes = $table->serviceCalls()
            ->where('statut', 'en_attente')
            ->pluck('type')
            ->all();
        $cartQuantities = $this->cartQuantities((array) $request->old('quantites', []), $categories);

        return view('qr.table', [
            'table' => $table,
            'categories' => $categories,
            'activeOrders' => $activeOrders,
            'pendingCallTypes' => $pendingCallTypes,
            'cartQuantities' => $cartQuantities,
            'cartItemCount' => array_sum($cartQuantities),
            'cartTotal' => MoneyAmount::fromCents($this->cartTotalInCents($cartQuantities, $categories)),
            'reservationMinDate' => now()->toDateString(),
            'reservationMaxDate' => now()->addDays((int) config('restaurant.reservation_max_days_ahead'))->toDateString(),
        ]);
    }

    /**
     * Met à jour le panier quand le client appuie sur + ou − sans JavaScript, sans rien enregistrer.
     */
    public function updateCart(UpdateTableCartRequest $request, RestaurantTable $table): RedirectResponse
    {
        $menuItemId = $request->adjustedMenuItemId();
        $redirect = redirect()
            ->route('qr.show', ['table' => $table->qr_token])
            ->withInput([
                'nom_client' => $request->validated('nom_client'),
                'type' => $request->validated('type'),
                'quantites' => $request->adjustedQuantities(),
            ]);

        return $menuItemId === null ? $redirect : $redirect->withFragment('plat-'.$menuItemId);
    }

    /**
     * Enregistre la commande du client : elle attend la validation d'un serveur avant la cuisine.
     */
    public function storeOrder(
        StoreTableOrderRequest $request,
        RestaurantTable $table,
        OrderService $orderService,
    ): RedirectResponse {
        $orderService->createQrOrder(
            $table,
            $request->orderItems(),
            $request->validated('nom_client'),
            $request->orderType(),
        );

        return redirect()
            ->route('qr.show', ['table' => $table->qr_token])
            ->with('status', 'Votre commande a été envoyée. Un serveur va la confirmer avant de la transmettre en cuisine.');
    }

    /**
     * Prévient le personnel qu'un client appelle un serveur ou demande l'addition.
     */
    public function storeServiceCall(
        StoreServiceCallRequest $request,
        RestaurantTable $table,
        ServiceCallService $serviceCallService,
    ): RedirectResponse {
        $type = $request->validated('type');
        $serviceCallService->request($table, $type);

        return redirect()
            ->route('qr.show', ['table' => $table->qr_token])
            ->with('status', $type === 'addition'
                ? 'Votre demande d’addition a été transmise.'
                : 'Un serveur a été prévenu et arrive.');
    }

    /**
     * Retrouve les quantités du panier conservées après un rechargement, limitées aux plats
     * disponibles et à 20 exemplaires par plat.
     *
     * @param  array<array-key, mixed>  $oldQuantities
     * @param  Collection<int, Category>  $categories
     * @return array<int, int>
     */
    private function cartQuantities(array $oldQuantities, Collection $categories): array
    {
        $availableMenuItemIds = $categories->flatMap->menuItems->pluck('id')->all();
        $quantities = [];

        foreach ($oldQuantities as $menuItemId => $quantity) {
            $quantity = is_numeric($quantity) ? (int) $quantity : 0;

            if (in_array((int) $menuItemId, $availableMenuItemIds, true) && $quantity > 0) {
                $quantities[(int) $menuItemId] = min(UpdateTableCartRequest::MAX_QUANTITY, $quantity);
            }
        }

        return $quantities;
    }

    /**
     * Calcule le total du panier en centimes, à partir des prix enregistrés en base.
     *
     * @param  array<int, int>  $quantities
     * @param  Collection<int, Category>  $categories
     */
    private function cartTotalInCents(array $quantities, Collection $categories): int
    {
        return $categories->flatMap->menuItems->sum(
            fn (MenuItem $menuItem): int => ($quantities[$menuItem->id] ?? 0)
                * MoneyAmount::toCents((string) $menuItem->getRawOriginal('prix')),
        );
    }
}
