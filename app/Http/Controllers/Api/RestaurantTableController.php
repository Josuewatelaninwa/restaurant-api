<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreRestaurantTableRequest;
use App\Http\Requests\Api\UpdateRestaurantTableRequest;
use App\Http\Resources\Api\RestaurantTableResource;
use App\Models\RestaurantTable;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

#[Group('Tables', 'Tables du restaurant et leur statut.', weight: 5)]
class RestaurantTableController extends Controller
{
    /**
     * Retourne les tables triées par numéro.
     */
    public function index(): AnonymousResourceCollection
    {
        return RestaurantTableResource::collection(
            RestaurantTable::query()->orderBy('numero')->get(),
        );
    }

    /**
     * Crée une table avec une réponse 201.
     */
    public function store(StoreRestaurantTableRequest $request): JsonResponse
    {
        $table = RestaurantTable::query()->create($request->validated())->refresh();

        return RestaurantTableResource::make($table)->response()->setStatusCode(201);
    }

    /**
     * Retourne une table.
     */
    public function show(RestaurantTable $table): RestaurantTableResource
    {
        return RestaurantTableResource::make($table);
    }

    /**
     * Modifie les champs validés d'une table.
     */
    public function update(
        UpdateRestaurantTableRequest $request,
        RestaurantTable $table,
    ): RestaurantTableResource {
        $table->update($request->validated());

        return RestaurantTableResource::make($table);
    }

    /**
     * Refuse la suppression d'une table liée à au moins une commande.
     */
    public function destroy(RestaurantTable $table): JsonResponse
    {
        DB::transaction(function () use ($table): void {
            $lockedTable = RestaurantTable::query()
                ->whereKey($table->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTable->orders()->exists()) {
                abort(409, 'Cette table est liée à une ou plusieurs commandes et ne peut pas être supprimée.');
            }

            $hasUpcomingReservations = $lockedTable->reservations()
                ->where('statut', ReservationStatus::Confirmee->value)
                ->where('date_heure', '>', now()->subMinutes((int) config('restaurant.reservation_duration_minutes')))
                ->exists();

            if ($hasUpcomingReservations) {
                abort(409, 'Cette table est attribuée à une ou plusieurs réservations confirmées à venir et ne peut pas être supprimée.');
            }

            $lockedTable->delete();
        });

        return response()->json(['message' => 'Table supprimée.']);
    }
}
