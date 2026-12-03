<?php

namespace App\Services;

use App\Models\RestaurantTable;
use App\Models\ServiceCall;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ServiceCallService
{
    /**
     * Enregistre l'appel d'une table, sans créer de doublon tant qu'un appel du même type attend.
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

            return $pendingCall ?? $lockedTable->serviceCalls()->create([
                'type' => $type,
                'statut' => 'en_attente',
            ]);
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

            return $lockedCall->load(['restaurantTable', 'traitePar']);
        });
    }
}
