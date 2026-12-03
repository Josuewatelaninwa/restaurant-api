<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ServiceCallResource;
use App\Models\ServiceCall;
use App\Services\ServiceCallService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Appels des clients', 'Appels de serveur et demandes d’addition envoyés depuis le QR code des tables.', weight: 7)]
class ServiceCallController extends Controller
{
    /**
     * Liste les appels des clients : en attente par défaut, du plus ancien au plus récent.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $requestedStatus = $request->query('statut');
        $status = is_string($requestedStatus) && in_array($requestedStatus, ['en_attente', 'traite'], true)
            ? $requestedStatus
            : 'en_attente';
        $serviceCalls = ServiceCall::query()
            ->with(['restaurantTable', 'traitePar'])
            ->where('statut', $status);
        $type = $request->query('type');

        if (is_string($type) && in_array($type, ['serveur', 'addition'], true)) {
            $serviceCalls->where('type', $type);
        }

        $direction = $status === 'en_attente' ? 'asc' : 'desc';
        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return ServiceCallResource::collection(
            $serviceCalls->orderBy('created_at', $direction)
                ->orderBy('id', $direction)
                ->paginate($perPage)
                ->withQueryString(),
        );
    }

    /**
     * Prend en charge un appel ; un appel déjà pris en charge est refusé avec un conflit 409.
     */
    public function handle(
        Request $request,
        ServiceCall $serviceCall,
        ServiceCallService $serviceCallService,
    ): ServiceCallResource {
        return ServiceCallResource::make($serviceCallService->handle($serviceCall, $request->user()));
    }
}
