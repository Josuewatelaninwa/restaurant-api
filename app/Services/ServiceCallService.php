<?php

namespace App\Services;

use App\Events\ServiceCallHandled;
use App\Events\ServiceCallRequested;
use App\Models\RestaurantTable;
use App\Models\ServiceCall;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ServiceCallService
{
    /**
     * Enregistre l'appel d'une table, sans créer de doublon tant qu'un appel du même type attend.
     *
     * Seul un nouvel appel est diffusé en temps réel : un doublon ne prévient pas le personnel une seconde fois.
     */
    public function request(RestaurantTable $table, string $type): ServiceCall
    {
        return DB::transaction(function () use ($table, $type): ServiceCall {
            $lockedTable = RestaurantTable::query()
                ->whereKey($table->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $pendingCall = $lockedTable->serviceCalls()
                ->where('type', $type)
                ->where('statut', 'en_attente')
                ->first();

            if ($pendingCall !== null) {
                return $pendingCall;
            }

            $serviceCall = $lockedTable->serviceCalls()->create([
                'type' => $type,
                'statut' => 'en_attente',
            ]);
            ServiceCallRequested::dispatch($serviceCall);

            return $serviceCall;
        });
    }

    /**
     * Marque un appel comme pris en charge, une seule fois, par le membre du personnel donné.
     */
    public function handle(ServiceCall $serviceCall, User $staffMember): ServiceCall
    {
        return DB::transaction(function () use ($serviceCall, $staffMember): ServiceCall {
            $lockedCall = ServiceCall::query()
                ->whereKey($serviceCall->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCall->statut === 'traite') {
                abort(409, 'Cet appel a déjà été pris en charge.');
            }

            $lockedCall->update([
                'statut' => 'traite',
                'traite_par_id' => $staffMember->id,
                'traite_at' => now(),
            ]);
            ServiceCallHandled::dispatch($lockedCall);

            return $lockedCall->load(['restaurantTable', 'traitePar']);
        });
    }
}
