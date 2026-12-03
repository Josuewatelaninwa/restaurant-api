<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StatsRequest;
use App\Services\StatsService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Statistiques', 'Tableau de bord de l’administrateur.', weight: 9)]
class StatsController extends Controller
{
    /**
     * Retourne les indicateurs globaux et leur variation sur la période précédente.
     */
    public function summary(StatsRequest $request, StatsService $statsService): JsonResponse
    {
        return response()->json([
            'data' => $statsService->summary($request->dateFrom(), $request->dateTo()),
        ]);
    }

    /**
     * Retourne le chiffre d'affaires et le nombre de commandes pour chaque jour.
     */
    public function salesByDay(StatsRequest $request, StatsService $statsService): JsonResponse
    {
        return response()->json([
            'data' => $statsService->salesByDay($request->dateFrom(), $request->dateTo()),
        ]);
    }

    /**
     * Retourne le chiffre d'affaires et les commandes créées pour chaque heure.
     */
    public function salesByHour(StatsRequest $request, StatsService $statsService): JsonResponse
    {
        return response()->json([
            'data' => $statsService->salesByHour($request->dateFrom(), $request->dateTo()),
        ]);
    }

    /**
     * Retourne le classement des plats vendus avec la limite demandée.
     */
    public function topItems(StatsRequest $request, StatsService $statsService): JsonResponse
    {
        return response()->json([
            'data' => $statsService->topItems(
                $request->dateFrom(),
                $request->dateTo(),
                $request->limit(),
            ),
        ]);
    }

    /**
     * Retourne les durées moyennes de suivi en cuisine.
     */
    public function kitchen(StatsRequest $request, StatsService $statsService): JsonResponse
    {
        return response()->json([
            'data' => $statsService->kitchen($request->dateFrom(), $request->dateTo()),
        ]);
    }

    /**
     * Retourne le nombre de commandes par serveur.
     */
    public function servers(StatsRequest $request, StatsService $statsService): JsonResponse
    {
        return response()->json([
            'data' => $statsService->servers($request->dateFrom(), $request->dateTo()),
        ]);
    }
}
