<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ConfirmReservationRequest;
use App\Http\Requests\Api\ListReservationsRequest;
use App\Http\Requests\Api\StoreReservationRequest;
use App\Http\Resources\Api\ReservationResource;
use App\Models\Reservation;
use App\Services\ReservationService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Réservations', 'Réservations de table demandées depuis le QR code ou saisies par le personnel.', weight: 8)]
class ReservationController extends Controller
{
    /**
     * Liste les réservations, de la plus proche à la plus lointaine, filtrées par jour et par statut.
     */
    public function index(ListReservationsRequest $request): AnonymousResourceCollection
    {
        $reservations = Reservation::query()->with('restaurantTable');
        $statuses = $request->statuses();

        if ($request->has('date')) {
            $reservations->whereDate('date_heure', $request->validated('date'));
        }

        if ($statuses !== null) {
            $reservations->whereIn('statut', $statuses);
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return ReservationResource::collection(
            $reservations->orderBy('date_heure')
                ->orderBy('id')
                ->paginate($perPage)
                ->withQueryString(),
        );
    }

    /**
     * Enregistre une réservation saisie par le personnel : confirmée si une table libre est donnée,
     * demandée sinon. Une table déjà réservée sur le créneau est refusée avec un conflit 409.
     */
    public function store(StoreReservationRequest $request, ReservationService $reservationService): JsonResponse
    {
        $reservation = $reservationService->create(
            $request->safe()->only(['nom_client', 'telephone', 'nombre_personnes', 'note', 'restaurant_table_id']),
            $request->reservationDateTime(),
            'personnel',
        );

        return ReservationResource::make($reservation)->response()->setStatusCode(201);
    }

    /**
     * Retourne une réservation avec sa table.
     */
    public function show(Reservation $reservation): ReservationResource
    {
        return ReservationResource::make($reservation->load('restaurantTable'));
    }

    /**
     * Confirme une demande en lui attribuant une table ; une table déjà réservée sur un créneau
     * qui chevauche celui-ci est refusée avec un conflit 409.
     */
    public function confirm(
        ConfirmReservationRequest $request,
        Reservation $reservation,
        ReservationService $reservationService,
    ): ReservationResource {
        return ReservationResource::make(
            $reservationService->confirm($reservation, (int) $request->validated('restaurant_table_id')),
        );
    }

    /**
     * Annule une demande ou une réservation confirmée ; une réservation déjà terminée est refusée avec un conflit 409.
     */
    public function cancel(Reservation $reservation, ReservationService $reservationService): ReservationResource
    {
        return ReservationResource::make($reservationService->cancel($reservation));
    }

    /**
     * Indique que le client d'une réservation confirmée est venu ; tout autre statut est refusé avec un conflit 409.
     */
    public function honor(Reservation $reservation, ReservationService $reservationService): ReservationResource
    {
        return ReservationResource::make($reservationService->honor($reservation));
    }
}
