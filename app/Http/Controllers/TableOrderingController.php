<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Requests\StoreServiceCallRequest;
use App\Http\Requests\StoreTableOrderRequest;
use App\Models\Category;
use App\Models\RestaurantTable;
use App\Services\OrderService;
use App\Services\ServiceCallService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TableOrderingController extends Controller
{
    /**
     * Affiche au client le menu disponible, ses commandes en cours et ses appels en attente.
     */
    public function show(RestaurantTable $table): View
    {
        $categories = Category::query()
            ->whereHas('menuItems', fn (Builder $query) => $query->where('disponible', true))
            ->with(['menuItems' => fn (HasMany $query) => $query->where('disponible', true)->orderBy('nom')])
            ->orderBy('nom')
            ->get();
        $activeOrders = $table->orders()
            ->whereNotIn('statut', [OrderStatus::Payee->value, OrderStatus::Annulee->value])
            ->with('orderItems.menuItem')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
        $pendingCallTypes = $table->serviceCalls()
            ->where('statut', 'en_attente')
            ->pluck('type')
            ->all();

        return view('qr.table', [
            'table' => $table,
            'categories' => $categories,
            'activeOrders' => $activeOrders,
            'pendingCallTypes' => $pendingCallTypes,
        ]);
    }

    /**
     * Enregistre la commande du client : elle attend la validation d'un serveur avant la cuisine.
     */
    public function storeOrder(
        StoreTableOrderRequest $request,
        RestaurantTable $table,
        OrderService $orderService,
    ): RedirectResponse {
        $orderService->createQrOrder($table, $request->orderItems(), $request->validated('nom_client'));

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
}
