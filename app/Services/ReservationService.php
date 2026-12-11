<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Events\ReservationCreated;
use App\Events\ReservationStatusChanged;
use App\Models\Reservation;
use App\Models\RestaurantTable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ReservationService
{
    /**
     * Enregistre une réservation. Avec une table, elle est confirmée d'emblée si la table
     * est libre sur le créneau ; sans table, elle reste une demande à confirmer.
     *
     * @param  array{
     *     nom_client: string,
     *     telephone: string,
     *     nombre_personnes: int,
     *     note?: string|null,
     *     restaurant_table_id?: int|null
     * }  $attributes
     */
    public function create(array $attributes, CarbonInterface $dateTime, string $origin): Reservation
    {
        return DB::transaction(function () use ($attributes, $dateTime, $origin): Reservation {
            $tableId = $attributes['restaurant_table_id'] ?? null;

            if ($tableId !== null) {
                $this->ensureTableIsFree($this->lockTable((int) $tableId), $dateTime);
            }

            $reservation = Reservation::query()->create([
                'nom_client' => $attributes['nom_client'],
                'telephone' => $attributes['telephone'],
                'date_heure' => $dateTime,
                'nombre_personnes' => $attributes['nombre_personnes'],
                'note' => $attributes['note'] ?? null,
                'restaurant_table_id' => $tableId,
                'statut' => $tableId === null ? ReservationStatus::Demandee : ReservationStatus::Confirmee,
                'origine' => $origin,
            ]);
            ReservationCreated::dispatch($reservation);

            return $reservation->load('restaurantTable');
        });
    }

    /**
     * Confirme une demande en lui attribuant une table libre sur tout le créneau.
     */
    public function confirm(Reservation $reservation, int $tableId): Reservation
    {
        return DB::transaction(function () use ($reservation, $tableId): Reservation {
            $lockedReservation = $this->lockReservation($reservation);
            $this->ensureTransitionIsAllowed($lockedReservation, ReservationStatus::Confirmee);
            $table = $this->lockTable($tableId);
            $this->ensureTableIsFree($table, $lockedReservation->date_heure, $lockedReservation->id);
            $previousStatus = $lockedReservation->statut;

            $lockedReservation->update([
                'statut' => ReservationStatus::Confirmee,
                'restaurant_table_id' => $table->id,
            ]);
            ReservationStatusChanged::dispatch($lockedReservation, $previousStatus);

            return $lockedReservation->load('restaurantTable');
        });
    }

    /**
     * Annule une demande ou une réservation confirmée ; la table redevient disponible sur ce créneau.
     */
    public function cancel(Reservation $reservation): Reservation
    {
        return $this->changeStatus($reservation, ReservationStatus::Annulee);
    }

    /**
     * Indique que le client d'une réservation confirmée est bien venu.
     */
    public function honor(Reservation $reservation): Reservation
    {
        return $this->changeStatus($reservation, ReservationStatus::Honoree);
    }

    /**
     * Verrouille la réservation, vérifie la transition, enregistre le nouveau statut et le diffuse.
     */
    private function changeStatus(Reservation $reservation, ReservationStatus $nextStatus): Reservation
    {
        return DB::transaction(function () use ($reservation, $nextStatus): Reservation {
            $lockedReservation = $this->lockReservation($reservation);
            $this->ensureTransitionIsAllowed($lockedReservation, $nextStatus);
            $previousStatus = $lockedReservation->statut;
            $lockedReservation->update(['statut' => $nextStatus]);
            ReservationStatusChanged::dispatch($lockedReservation, $previousStatus);

            return $lockedReservation->load('restaurantTable');
        });
    }

    /**
     * Refuse avec 409 une transition interdite, par exemple confirmer une réservation annulée.
     */
    private function ensureTransitionIsAllowed(Reservation $reservation, ReservationStatus $nextStatus): void
    {
        if (! $reservation->statut->canTransitionTo($nextStatus)) {
            abort(409, "Une réservation {$reservation->statut->label()} ne peut pas devenir {$nextStatus->label()}.");
        }
    }

    /**
     * Refuse avec 409 une table déjà prise par une réservation confirmée ou honorée dont le
     * créneau chevauche celui demandé. Deux réservations se suivent sans conflit quand l'une
     * commence exactement à la fin de l'autre.
     */
    private function ensureTableIsFree(
        RestaurantTable $table,
        CarbonInterface $startsAt,
        ?int $ignoredReservationId = null,
    ): void {
        $durationInMinutes = (int) config('restaurant.reservation_duration_minutes');
        $holdingStatuses = array_map(
            fn (ReservationStatus $status): string => $status->value,
            array_filter(ReservationStatus::cases(), fn (ReservationStatus $status): bool => $status->holdsTable()),
        );
        $overlappingReservations = $table->reservations()
            ->whereIn('statut', $holdingStatuses)
            ->where('date_heure', '>', $startsAt->copy()->subMinutes($durationInMinutes))
            ->where('date_heure', '<', $startsAt->copy()->addMinutes($durationInMinutes));

        if ($ignoredReservationId !== null) {
            $overlappingReservations->whereKeyNot($ignoredReservationId);
        }

        if ($overlappingReservations->exists()) {
            abort(409, "La table n° {$table->numero} est déjà réservée sur un créneau qui chevauche celui-ci.");
        }
    }

    /**
     * Verrouille la table pour que deux confirmations simultanées ne puissent pas l'attribuer deux fois.
     */
    private function lockTable(int $tableId): RestaurantTable
    {
        return RestaurantTable::query()->whereKey($tableId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Verrouille la réservation le temps de changer son statut.
     */
    private function lockReservation(Reservation $reservation): Reservation
    {
        return Reservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();
    }
}
