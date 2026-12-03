<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StorePaymentRequest;
use App\Http\Resources\Api\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\MoneyAmount;
use App\Services\PaymentService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Group('Paiements', 'Encaissement des commandes servies et suivi de la caisse.', weight: 7)]
class PaymentController extends Controller
{
    private const MODES = ['especes', 'carte', 'mobile_money'];

    /**
     * Filtre les paiements, charge leurs relations et applique une pagination stable.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = Validator::make($request->query(), [
            'order_id' => ['sometimes', 'integer', 'exists:orders,id'],
            'mode' => ['sometimes', Rule::in(self::MODES)],
            'caissier_id' => ['sometimes', 'integer', 'exists:users,id'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'sort' => ['sometimes', Rule::in(['paid_at', 'montant'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ], [
            'order_id.integer' => 'La commande sélectionnée est invalide.',
            'order_id.exists' => 'La commande sélectionnée n’existe pas.',
            'mode.in' => 'Le mode de paiement est invalide.',
            'caissier_id.integer' => 'Le caissier sélectionné est invalide.',
            'caissier_id.exists' => 'Le caissier sélectionné n’existe pas.',
            'date.date_format' => 'La date doit respecter le format AAAA-MM-JJ.',
            'date_from.date_format' => 'La date de début doit respecter le format AAAA-MM-JJ.',
            'date_to.date_format' => 'La date de fin doit respecter le format AAAA-MM-JJ.',
            'sort.in' => 'Le tri demandé est invalide.',
            'direction.in' => 'Le sens du tri doit être asc ou desc.',
            'per_page.integer' => 'Le nombre de résultats par page doit être un entier.',
            'per_page.min' => 'Le nombre de résultats par page doit être au moins égal à 1.',
        ])->validate();

        $this->validateDateRange($filters);

        $payments = Payment::query()->with(['order', 'caissier']);

        if (isset($filters['order_id'])) {
            $payments->where('order_id', $filters['order_id']);
        }

        if (isset($filters['mode'])) {
            $payments->where('mode', $filters['mode']);
        }

        if (isset($filters['caissier_id'])) {
            $payments->where('caissier_id', $filters['caissier_id']);
        }

        if (isset($filters['date'])) {
            $payments->whereDate('paid_at', $filters['date']);
        }

        if (isset($filters['date_from'])) {
            $payments->whereDate('paid_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $payments->whereDate('paid_at', '<=', $filters['date_to']);
        }

        $sort = $filters['sort'] ?? 'paid_at';
        $direction = $filters['direction'] ?? 'desc';
        $perPage = min($filters['per_page'] ?? 20, 100);

        return PaymentResource::collection(
            $payments->orderBy($sort, $direction)
                ->orderBy('id', $direction)
                ->paginate($perPage)
                ->withQueryString(),
        );
    }

    /**
     * Enregistre un paiement et retourne la ressource avec un statut 201.
     */
    public function store(
        StorePaymentRequest $request,
        Order $order,
        PaymentService $paymentService,
    ): JsonResponse {
        /** @var User $cashier */
        $cashier = $request->user();
        $payment = $paymentService->recordPayment($order, $request->validated(), $cashier);

        return PaymentResource::make($payment)->response()->setStatusCode(201);
    }

    /**
     * Retourne un paiement avec sa commande et son caissier.
     */
    public function show(Payment $payment): PaymentResource
    {
        return PaymentResource::make($payment->load(['order', 'caissier']));
    }

    /**
     * Retourne les montants encaissés par mode sur une période, groupés en une requête.
     */
    public function summary(Request $request): JsonResponse
    {
        $filters = Validator::make($request->query(), [
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
        ], [
            'date_from.date_format' => 'La date de début doit respecter le format AAAA-MM-JJ.',
            'date_to.date_format' => 'La date de fin doit respecter le format AAAA-MM-JJ.',
        ])->validate();

        $today = now()->toDateString();
        $dateFrom = $filters['date_from'] ?? $today;
        $dateTo = $filters['date_to'] ?? $today;

        if ($dateFrom > $dateTo) {
            throw ValidationException::withMessages([
                'date_to' => ['La date de fin doit être postérieure ou égale à la date de début.'],
            ]);
        }

        $amountInCentsExpression = DB::connection()->getDriverName() === 'sqlite'
            ? 'SUM(CAST(ROUND(montant * 100, 0) AS INTEGER))'
            : 'SUM(montant * 100)';

        $groupedPayments = Payment::query()
            ->whereDate('paid_at', '>=', $dateFrom)
            ->whereDate('paid_at', '<=', $dateTo)
            ->select('mode')
            ->selectRaw('COUNT(*) as nombre_paiements, '.$amountInCentsExpression.' as montant_centimes')
            ->groupBy('mode')
            ->get();

        $byMode = array_fill_keys(self::MODES, [
            'montant' => 0,
            'nombre_paiements' => 0,
        ]);
        $totalInCents = 0;
        $paymentCount = 0;

        foreach ($groupedPayments as $group) {
            $modeAmountInCents = (int) $group->montant_centimes;
            $modePaymentCount = (int) $group->nombre_paiements;
            $byMode[$group->mode] = [
                'montant' => MoneyAmount::toNumber($modeAmountInCents),
                'nombre_paiements' => $modePaymentCount,
            ];
            $totalInCents += $modeAmountInCents;
            $paymentCount += $modePaymentCount;
        }

        return response()->json([
            'data' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'total_encaisse' => MoneyAmount::toNumber($totalInCents),
                'nombre_paiements' => $paymentCount,
                'par_mode' => $byMode,
            ],
        ]);
    }

    /**
     * Vérifie que les dates fournies forment une période valide.
     *
     * @param  array<string, mixed>  $filters
     */
    private function validateDateRange(array $filters): void
    {
        if (
            isset($filters['date_from'], $filters['date_to'])
            && $filters['date_from'] > $filters['date_to']
        ) {
            throw ValidationException::withMessages([
                'date_to' => ['La date de fin doit être postérieure ou égale à la date de début.'],
            ]);
        }
    }
}
