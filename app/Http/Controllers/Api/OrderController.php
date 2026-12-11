<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Events\OrderDeleted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Http\Requests\Api\UpdateOrderRequest;
use App\Http\Requests\Api\UpdateOrderStatusRequest;
use App\Http\Resources\Api\OrderResource;
use App\Models\Order;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\OrderService;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Group('Commandes', 'Prise de commande par les serveurs et suivi en cuisine.', weight: 6)]
class OrderController extends Controller
{
    /**
     * Filtre les commandes, limite celles d'un serveur aux siennes et à celles à valider, et applique le tri demandé.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = Validator::make($request->query(), [
            'statut' => ['sometimes', 'string'],
            'type' => ['sometimes', Rule::in(['sur_place', 'emporter'])],
            'restaurant_table_id' => ['sometimes', 'integer', 'exists:restaurant_tables,id'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'search' => ['sometimes', 'string', 'max:255'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'sort' => ['sometimes', Rule::in(['created_at', 'total', 'statut'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ], [
            'statut.string' => 'Le filtre de statut doit être une chaîne de caractères.',
            'type.in' => 'Le type de commande est invalide.',
            'restaurant_table_id.integer' => 'Le numéro de table doit être un entier.',
            'restaurant_table_id.exists' => 'La table sélectionnée n’existe pas.',
            'user_id.integer' => 'Le serveur sélectionné est invalide.',
            'user_id.exists' => 'Le serveur sélectionné n’existe pas.',
            'search.string' => 'La recherche doit être une chaîne de caractères.',
            'search.max' => 'La recherche ne peut pas dépasser 255 caractères.',
            'date.date_format' => 'La date doit respecter le format AAAA-MM-JJ.',
            'date_from.date_format' => 'La date de début doit respecter le format AAAA-MM-JJ.',
            'date_to.date_format' => 'La date de fin doit respecter le format AAAA-MM-JJ.',
            'sort.in' => 'Le tri demandé est invalide.',
            'direction.in' => 'Le sens du tri doit être asc ou desc.',
            'per_page.integer' => 'Le nombre de résultats par page doit être un entier.',
            'per_page.min' => 'Le nombre de résultats par page doit être au moins égal à 1.',
        ])->validate();

        if (
            isset($filters['date_from'], $filters['date_to'])
            && $filters['date_from'] > $filters['date_to']
        ) {
            throw ValidationException::withMessages([
                'date_to' => ['La date de fin doit être postérieure ou égale à la date de début.'],
            ]);
        }

        $statuses = null;

        if (isset($filters['statut'])) {
            $statuses = array_values(array_unique(array_map('trim', explode(',', $filters['statut']))));
            $invalidStatuses = array_filter(
                $statuses,
                fn (string $status): bool => OrderStatus::tryFrom($status) === null,
            );

            if ($invalidStatuses !== []) {
                throw ValidationException::withMessages([
                    'statut' => ['Une ou plusieurs valeurs du filtre de statut sont invalides.'],
                ]);
            }
        }

        $orders = Order::query()->with([
            'restaurantTable',
            'user',
            'orderItems.menuItem',
            'payments.caissier',
        ]);
        $user = $request->user();

        if ($user->role === 'serveur') {
            $orders->where(function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->orWhere('statut', OrderStatus::AValider->value);
            });
        }

        if ($statuses !== null) {
            $orders->whereIn('statut', $statuses);
        }

        if (isset($filters['type'])) {
            $orders->where('type', $filters['type']);
        }

        if (isset($filters['restaurant_table_id'])) {
            $orders->where('restaurant_table_id', $filters['restaurant_table_id']);
        }

        if (isset($filters['user_id'])) {
            $orders->where('user_id', $filters['user_id']);
        }

        if (isset($filters['search'])) {
            $search = $filters['search'];

            $orders->where(function (Builder $query) use ($search): void {
                $query->where('nom_client', 'like', '%'.$search.'%');

                if (ctype_digit($search)) {
                    $query->orWhere('id', (int) $search);
                }
            });
        }

        // Bornes de journée plutôt que whereDate() : MySQL peut ainsi utiliser l'index sur created_at.
        if (isset($filters['date'])) {
            $day = CarbonImmutable::createFromFormat('Y-m-d', $filters['date']);
            $orders->whereBetween('created_at', [$day->startOfDay(), $day->endOfDay()]);
        }

        if (isset($filters['date_from'])) {
            $orders->where('created_at', '>=', CarbonImmutable::createFromFormat('Y-m-d', $filters['date_from'])->startOfDay());
        }

        if (isset($filters['date_to'])) {
            $orders->where('created_at', '<=', CarbonImmutable::createFromFormat('Y-m-d', $filters['date_to'])->endOfDay());
        }

        $isKitchenQueue = $user->role === 'cuisinier'
            && $statuses !== null
            && array_diff($statuses, [
                OrderStatus::EnAttente->value,
                OrderStatus::EnPreparation->value,
            ]) === [];
        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? ($isKitchenQueue ? 'asc' : 'desc');
        $perPage = min($filters['per_page'] ?? 20, 100);

        return OrderResource::collection(
            $orders->orderBy($sort, $direction)
                ->orderBy('id', $direction)
                ->paginate($perPage)
                ->withQueryString(),
        );
    }

    /**
     * Crée une commande à partir des prix en base de données.
     */
    public function store(StoreOrderRequest $request, OrderService $orderService): JsonResponse
    {
        $order = $orderService->createOrder($request->validated(), $request->user());

        return OrderResource::make($order)->response()->setStatusCode(201);
    }

    /**
     * Retourne une commande et refuse à un serveur l'accès à celle d'un autre serveur, sauf si elle attend une validation.
     */
    public function show(Request $request, Order $order): OrderResource
    {
        /** @var User $user */
        $user = $request->user();

        if (
            $user->role === 'serveur'
            && $order->user_id !== $user->id
            && $order->statut !== OrderStatus::AValider
        ) {
            abort(403, 'Vous ne pouvez consulter que vos propres commandes.');
        }

        return OrderResource::make($order->load([
            'restaurantTable',
            'user',
            'orderItems.menuItem',
            'payments.caissier',
        ]));
    }

    /**
     * Remplace les articles d'une commande encore en attente.
     */
    public function update(
        UpdateOrderRequest $request,
        Order $order,
        OrderService $orderService,
    ): OrderResource {
        $updatedOrder = $orderService->updateItems($order, $request->validated()['items']);

        return OrderResource::make($updatedOrder);
    }

    /**
     * Refuse la suppression d'une commande en cours ou déjà payée.
     */
    public function destroy(Order $order, OrderService $orderService): JsonResponse
    {
        DB::transaction(function () use ($order, $orderService): void {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! in_array($lockedOrder->statut, [OrderStatus::EnAttente, OrderStatus::Annulee], true)
                || $lockedOrder->payments()->exists()
            ) {
                abort(409, 'Seules les commandes en attente ou annulées sans paiement peuvent être supprimées.');
            }

            $tableId = $lockedOrder->restaurant_table_id;
            $lockedOrder->delete();

            if ($tableId !== null) {
                $table = RestaurantTable::query()->findOrFail($tableId);
                $orderService->releaseTableIfNoActiveOrders($table);
            }

            OrderDeleted::dispatch($lockedOrder->id, $tableId, $lockedOrder->statut->value);
        });

        return response()->json(['message' => 'Commande supprimée.']);
    }

    /**
     * Applique une transition de statut. Passer une commande « a_valider » à « en_attente » la valide et l'attribue au serveur ; la passer à « annulee » la refuse.
     */
    public function updateStatus(
        UpdateOrderStatusRequest $request,
        Order $order,
        OrderService $orderService,
    ): OrderResource {
        /** @var User $user */
        $user = $request->user();

        $updatedOrder = $orderService->changeStatus(
            $order,
            OrderStatus::from($request->validated('statut')),
            $user,
        );

        return OrderResource::make($updatedOrder);
    }
}
