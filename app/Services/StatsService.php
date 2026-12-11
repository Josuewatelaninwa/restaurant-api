<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class StatsService
{
    /**
     * Retourne les indicateurs globaux et leur variation sur la période précédente.
     *
     * Dans toutes les statistiques, une commande passée par QR code ne compte qu'une fois
     * validée par un serveur (validated_at renseigné).
     */
    public function summary(CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $start = $dateFrom->startOfDay();
        $end = $dateTo->endOfDay();
        $periodDays = $start->diff($end->startOfDay())->days + 1;
        $previousStart = $start->subDays($periodDays);
        $previousEnd = $start->subDay()->endOfDay();
        $revenueInCents = $this->revenueInCents($start, $end);
        $previousRevenueInCents = $this->revenueInCents($previousStart, $previousEnd);
        $orderCounts = $this->ordersByStatus($start, $end);
        $previousOrderCounts = $this->ordersByStatus($previousStart, $previousEnd);
        $cancelledOrders = $orderCounts[OrderStatus::Annulee->value];
        $allOrders = array_sum($orderCounts);
        $orderCount = $allOrders - $cancelledOrders;
        $previousOrderCount = array_sum($previousOrderCounts)
            - $previousOrderCounts[OrderStatus::Annulee->value];
        $paidOrderCount = $this->paidOrdersCompletedInPeriod($start, $end);
        $tableCounts = DB::table('restaurant_tables')
            ->selectRaw(
                'COUNT(*) AS nombre_total, SUM(CASE WHEN statut = ? THEN 1 ELSE 0 END) AS nombre_occupees',
                ['occupee'],
            )
            ->first();

        return [
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
            'chiffre_affaires' => MoneyAmount::toNumber($revenueInCents),
            'nombre_commandes' => $orderCount,
            'panier_moyen' => MoneyAmount::toNumber(
                $paidOrderCount === 0
                    ? 0
                    : intdiv($revenueInCents + intdiv($paidOrderCount, 2), $paidOrderCount),
            ),
            'commandes_par_statut' => $orderCounts,
            'commandes_par_type' => $this->ordersByType($start, $end),
            'taux_annulation' => $allOrders === 0
                ? 0.0
                : round(($cancelledOrders / $allOrders) * 100, 1),
            'tables_occupees' => (int) ($tableCounts->nombre_occupees ?? 0),
            'nombre_tables' => (int) ($tableCounts->nombre_total ?? 0),
            'variation' => [
                'chiffre_affaires' => $this->percentageVariation(
                    $revenueInCents,
                    $previousRevenueInCents,
                ),
                'nombre_commandes' => $this->percentageVariation(
                    $orderCount,
                    $previousOrderCount,
                ),
            ],
        ];
    }

    /**
     * Retourne une ligne par jour en fusionnant les agrégats SQL et les jours sans vente.
     */
    public function salesByDay(CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $start = $dateFrom->startOfDay();
        $end = $dateTo->endOfDay();
        $paymentDayExpression = StatsDateExpression::paymentDay();
        $orderDayExpression = StatsDateExpression::orderDay();
        $paymentsByDay = DB::table('payments')
            ->whereBetween('payments.paid_at', [$start, $end])
            ->selectRaw($paymentDayExpression.' AS jour')
            ->selectRaw(StatsDateExpression::paymentSumInCents().' AS montant_centimes')
            ->groupByRaw($paymentDayExpression)
            ->get()
            ->keyBy('jour');
        $ordersByDay = DB::table('orders')
            ->whereBetween('orders.created_at', [$start, $end])
            ->whereNotNull('orders.validated_at')
            ->selectRaw($orderDayExpression.' AS jour')
            ->selectRaw('COUNT(*) AS nombre_commandes')
            ->groupByRaw($orderDayExpression)
            ->get()
            ->keyBy('jour');
        $sales = [];
        $day = $start;
        $lastDay = $end->startOfDay();

        while ($day->lessThanOrEqualTo($lastDay)) {
            $date = $day->toDateString();
            $payment = $paymentsByDay->get($date);
            $order = $ordersByDay->get($date);
            $sales[] = [
                'date' => $date,
                'chiffre_affaires' => MoneyAmount::toNumber((int) ($payment->montant_centimes ?? 0)),
                'nombre_commandes' => (int) ($order->nombre_commandes ?? 0),
            ];
            $day = $day->addDay();
        }

        return [
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
            'ventes' => $sales,
        ];
    }

    /**
     * Retourne les commandes créées et le chiffre d'affaires répartis sur les 24 heures.
     */
    public function salesByHour(CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $start = $dateFrom->startOfDay();
        $end = $dateTo->endOfDay();
        $paymentHourExpression = StatsDateExpression::paymentHour();
        $orderHourExpression = StatsDateExpression::orderHour();
        $paymentsByHour = DB::table('payments')
            ->whereBetween('payments.paid_at', [$start, $end])
            ->selectRaw($paymentHourExpression.' AS heure')
            ->selectRaw(StatsDateExpression::paymentSumInCents().' AS montant_centimes')
            ->groupByRaw($paymentHourExpression)
            ->get()
            ->keyBy('heure');
        $ordersByHour = DB::table('orders')
            ->whereBetween('orders.created_at', [$start, $end])
            ->whereNotNull('orders.validated_at')
            ->selectRaw($orderHourExpression.' AS heure')
            ->selectRaw('COUNT(*) AS nombre_commandes')
            ->groupByRaw($orderHourExpression)
            ->get()
            ->keyBy('heure');
        $sales = [];

        for ($hour = 0; $hour < 24; $hour++) {
            $payment = $paymentsByHour->get($hour);
            $order = $ordersByHour->get($hour);
            $sales[] = [
                'heure' => $hour,
                'nombre_commandes' => (int) ($order->nombre_commandes ?? 0),
                'chiffre_affaires' => MoneyAmount::toNumber((int) ($payment->montant_centimes ?? 0)),
            ];
        }

        return [
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
            'ventes_par_heure' => $sales,
        ];
    }

    /**
     * Classe les plats par quantité vendue en excluant les commandes annulées.
     */
    public function topItems(CarbonImmutable $dateFrom, CarbonImmutable $dateTo, int $limit): array
    {
        $start = $dateFrom->startOfDay();
        $end = $dateTo->endOfDay();
        $items = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('menu_items', 'menu_items.id', '=', 'order_items.menu_item_id')
            ->whereBetween('orders.created_at', [$start, $end])
            ->where('orders.statut', '<>', OrderStatus::Annulee->value)
            ->whereNotNull('orders.validated_at')
            ->select('menu_items.id AS menu_item_id', 'menu_items.nom')
            ->selectRaw('SUM(order_items.quantite) AS quantite_totale')
            ->selectRaw(StatsDateExpression::orderItemsSumInCents().' AS montant_centimes')
            ->groupBy('menu_items.id', 'menu_items.nom')
            ->orderByDesc('quantite_totale')
            ->orderBy('menu_items.id')
            ->limit($limit)
            ->get()
            ->map(fn (object $item): array => [
                'menu_item_id' => (int) $item->menu_item_id,
                'nom' => $item->nom,
                'quantite_totale' => (int) $item->quantite_totale,
                'chiffre_affaires' => MoneyAmount::toNumber((int) $item->montant_centimes),
            ])
            ->all();

        return [
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
            'plats' => $items,
        ];
    }

    /**
     * Calcule les durées de cuisine avec Carbon, en lisant les commandes par paquets de 500.
     *
     * `lazyById()` borne la mémoire même sur une longue période : seules les colonnes utiles
     * d'un paquet à la fois sont chargées, côté PHP comme dans le tampon du pilote MySQL.
     */
    public function kitchen(CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $start = $dateFrom->startOfDay();
        $end = $dateTo->endOfDay();
        $timezone = (string) config('app.timezone');
        $durations = [
            'attente' => ['total_secondes' => 0.0, 'nombre_commandes' => 0],
            'preparation' => ['total_secondes' => 0.0, 'nombre_commandes' => 0],
            'service' => ['total_secondes' => 0.0, 'nombre_commandes' => 0],
        ];

        foreach (
            Order::query()
                ->whereBetween('created_at', [$start, $end])
                ->whereNotNull('validated_at')
                ->select(['id', 'created_at', 'preparation_started_at', 'ready_at', 'served_at'])
                ->lazyById(500) as $order
        ) {
            $this->addDuration(
                $durations['attente'],
                $order->created_at,
                $order->preparation_started_at,
                $timezone,
            );
            $this->addDuration(
                $durations['preparation'],
                $order->preparation_started_at,
                $order->ready_at,
                $timezone,
            );
            $this->addDuration(
                $durations['service'],
                $order->ready_at,
                $order->served_at,
                $timezone,
            );
        }

        return [
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
            'temps_moyen_attente_minutes' => $this->averageMinutes($durations['attente']),
            'nombre_commandes_attente' => $durations['attente']['nombre_commandes'],
            'temps_moyen_preparation_minutes' => $this->averageMinutes($durations['preparation']),
            'nombre_commandes_preparation' => $durations['preparation']['nombre_commandes'],
            'temps_moyen_service_minutes' => $this->averageMinutes($durations['service']),
            'nombre_commandes_service' => $durations['service']['nombre_commandes'],
        ];
    }

    /**
     * Retourne le nombre de commandes par serveur sur la période.
     */
    public function servers(CarbonImmutable $dateFrom, CarbonImmutable $dateTo): array
    {
        $start = $dateFrom->startOfDay();
        $end = $dateTo->endOfDay();
        $servers = DB::table('orders')
            ->join('users', 'users.id', '=', 'orders.user_id')
            ->where('users.role', 'serveur')
            ->whereBetween('orders.created_at', [$start, $end])
            ->whereNotNull('orders.validated_at')
            ->select('users.id AS serveur_id', 'users.name AS nom')
            ->selectRaw(
                'SUM(CASE WHEN orders.statut <> ? THEN 1 ELSE 0 END) AS nombre_commandes',
                [OrderStatus::Annulee->value],
            )
            ->selectRaw(
                'SUM(CASE WHEN orders.statut = ? THEN 1 ELSE 0 END) AS nombre_annulees',
                [OrderStatus::Annulee->value],
            )
            ->selectRaw(
                StatsDateExpression::orderTotalSumExcludingCancelledInCents().' AS montant_total_centimes',
                [OrderStatus::Annulee->value],
            )
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('montant_total_centimes')
            ->orderByDesc('nombre_commandes')
            ->orderBy('users.id')
            ->get()
            ->map(fn (object $server): array => [
                'serveur_id' => (int) $server->serveur_id,
                'nom' => $server->nom,
                'nombre_commandes' => (int) $server->nombre_commandes,
                'nombre_annulees' => (int) $server->nombre_annulees,
                'montant_total' => MoneyAmount::toNumber((int) $server->montant_total_centimes),
            ])
            ->all();

        return [
            'date_from' => $start->toDateString(),
            'date_to' => $end->toDateString(),
            'serveurs' => $servers,
        ];
    }

    /**
     * Retourne le chiffre d'affaires agrégé en centimes.
     */
    private function revenueInCents(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $amountInCents = DB::table('payments')
            ->whereBetween('payments.paid_at', [$start, $end])
            ->selectRaw(StatsDateExpression::paymentSumInCents().' AS montant_centimes')
            ->value('montant_centimes');

        return (int) ($amountInCents ?? 0);
    }

    /**
     * Retourne les commandes payées dont le dernier paiement est dans la période.
     */
    private function paidOrdersCompletedInPeriod(CarbonImmutable $start, CarbonImmutable $end): int
    {
        return DB::table('orders')
            ->where('orders.statut', OrderStatus::Payee->value)
            ->whereExists(function ($query) use ($start, $end): void {
                $query->selectRaw('1')
                    ->from('payments')
                    ->whereColumn('payments.order_id', 'orders.id')
                    ->whereBetween('payments.paid_at', [$start, $end]);
            })
            ->whereNotExists(function ($query) use ($end): void {
                $query->selectRaw('1')
                    ->from('payments')
                    ->whereColumn('payments.order_id', 'orders.id')
                    ->where('payments.paid_at', '>', $end);
            })
            ->count();
    }

    /**
     * Retourne les six statuts des commandes confirmées avec leur nombre, y compris les zéros.
     *
     * Le statut « à valider » est absent : une commande non validée n'entre pas dans les statistiques.
     *
     * @return array<string, int>
     */
    private function ordersByStatus(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $counts = array_fill_keys(
            array_map(
                static fn (OrderStatus $status): string => $status->value,
                array_filter(
                    OrderStatus::cases(),
                    static fn (OrderStatus $status): bool => $status !== OrderStatus::AValider,
                ),
            ),
            0,
        );
        $groupedOrders = DB::table('orders')
            ->whereBetween('orders.created_at', [$start, $end])
            ->whereNotNull('orders.validated_at')
            ->select('orders.statut')
            ->selectRaw('COUNT(*) AS nombre_commandes')
            ->groupBy('orders.statut')
            ->get();

        foreach ($groupedOrders as $group) {
            $counts[$group->statut] = (int) $group->nombre_commandes;
        }

        return $counts;
    }

    /**
     * Retourne les commandes groupées par type, tous statuts confondus.
     *
     * @return array<string, int>
     */
    private function ordersByType(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $counts = ['sur_place' => 0, 'emporter' => 0];
        $groupedOrders = DB::table('orders')
            ->whereBetween('orders.created_at', [$start, $end])
            ->whereNotNull('orders.validated_at')
            ->select('orders.type')
            ->selectRaw('COUNT(*) AS nombre_commandes')
            ->groupBy('orders.type')
            ->get();

        foreach ($groupedOrders as $group) {
            $counts[$group->type] = (int) $group->nombre_commandes;
        }

        return $counts;
    }

    /**
     * Calcule une variation en pourcentage, ou null si la période précédente est vide.
     */
    private function percentageVariation(int $current, int $previous): ?float
    {
        if ($previous === 0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * Ajoute une durée valide au cumul d'une étape de préparation.
     *
     * @param  array{total_secondes: float, nombre_commandes: int}  $duration
     */
    private function addDuration(
        array &$duration,
        mixed $start,
        mixed $end,
        string $timezone,
    ): void {
        if ($start === null || $end === null) {
            return;
        }

        $startAt = CarbonImmutable::parse($start, $timezone);
        $endAt = CarbonImmutable::parse($end, $timezone);
        $seconds = $startAt->diffInSeconds($endAt, false);

        if ($seconds < 0) {
            return;
        }

        $duration['total_secondes'] += $seconds;
        $duration['nombre_commandes']++;
    }

    /**
     * Retourne la durée moyenne en minutes arrondie à une décimale.
     *
     * @param  array{total_secondes: float, nombre_commandes: int}  $duration
     */
    private function averageMinutes(array $duration): ?float
    {
        if ($duration['nombre_commandes'] === 0) {
            return null;
        }

        return round(
            $duration['total_secondes'] / $duration['nombre_commandes'] / 60,
            1,
        );
    }
}
