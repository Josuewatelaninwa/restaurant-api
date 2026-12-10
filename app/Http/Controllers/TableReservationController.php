<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTableReservationRequest;
use App\Models\RestaurantTable;
use App\Services\ReservationService;
use Illuminate\Http\RedirectResponse;

class TableReservationController extends Controller
{
    /**
     * Enregistre la demande de réservation envoyée depuis la page du QR code : le personnel
     * la confirmera en attribuant une table.
     */
    public function store(
        StoreTableReservationRequest $request,
        RestaurantTable $table,
        ReservationService $reservationService,
    ): RedirectResponse {
        $reservationService->create(
            $request->safe()->only(['nom_client', 'telephone', 'nombre_personnes', 'note']),
            $request->reservationDateTime(),
            'qr',
        );

        return redirect()
            ->route('qr.show', ['table' => $table->qr_token])
            ->with('status', 'Demande envoyée, le restaurant vous confirmera');
    }
}
