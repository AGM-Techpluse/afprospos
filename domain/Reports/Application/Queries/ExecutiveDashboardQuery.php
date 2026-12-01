<?php

declare(strict_types=1);

namespace Domain\Reports\Application\Queries;

use Domain\Inventory\Application\Queries\InventoryHealthQuery;
use Domain\Inventory\Application\Queries\LowStockQuery;
use Domain\RBAC\Application\Contracts\ShopStaffReader;
use Domain\Reports\Application\Queries\Concerns\ScopesReportQueries;
use Domain\Shared\Application\DTOs\ActorContext;
use Domain\Shop\Application\Queries\AccessibleShopsQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates live executive telemetry for the Admin Dashboard across revenue,
 * repair queue, inventory health, disputes/warranty claims, POS sales, and
 * accessible branch performance — scoped by actor permissions and shop context.
 */
final class ExecutiveDashboardQuery
{
    use ScopesReportQueries;

    public const VALID_RANGES = ['today', '7d', '30d', '90d'];

    private const TERMINAL_REPAIR_STATUSES = [
        'completed',
        'unrepairable',
        'expired_cancelled',
        'cancelled',
    ];

    public function __construct(
        private readonly LowStockQuery $lowStock,
        private readonly InventoryHealthQuery $inventoryHealth,
        private readonly AccessibleShopsQuery $accessibleShops,
        private readonly ShopStaffReader $shopStaff,
    ) {}

    public function normalizeRange(?string $range): string
    {
        return in_array($range, self::VALID_RANGES, true) ? $range : '7d';
    }

    /**
     * @return array<string, mixed>
     */
    public function forDashboard(ActorContext $actor, string $range): array
    {
        $range = $this->normalizeRange($range);
        [$start, $end, $prevStart, $prevEnd, $rangeLabel] = $this->resolveWindow($range);

        $shopId = $actor->activeShopId;
        $restrictToShopIds = $actor->isOwner ? null : $actor->shopIds;

        $canViewRepairs = $actor->hasPermission('repairs.view');
        $canViewSales = $actor->hasPermission('sales.view');
        $canViewPayments = $actor->hasPermission('payments.view');
        $canViewInventory = $actor->hasPermission('inventory.view');
        $canViewWarranty = $actor->hasPermission('warranty.view');
        $canViewShops = $actor->hasPermission('shops.view');

        $accessibleBranches = $this->accessibleShops->forStaff($actor->staffId->value, $actor->isOwner);
        $shopNamesById = collect($accessibleBranches)->pluck('name', 'id')->all();

        $salesStats = ($canViewSales || $canViewRepairs)
            ? $this->revenueAndAnalytics($range, $start, $end, $prevStart, $prevEnd, $shopId, $restrictToShopIds, $canViewSales, $canViewRepairs)
            : null;

        $repairSummary = $canViewRepairs
            ? $this->repairsSummary($start, $end, $shopId, $restrictToShopIds)
            : null;

        $inventorySummary = $canViewInventory
            ? $this->inventorySummary($shopId, $restrictToShopIds, $shopNamesById)
            : null;

        $disputesSummary = ($canViewPayments || $canViewWarranty)
            ? $this->disputesSummary($canViewPayments, $canViewWarranty, $shopId, $restrictToShopIds, $shopNamesById)
            : null;

        $repairQueue = $canViewRepairs
            ? $this->repairQueue($shopId, $restrictToShopIds, $shopNamesById)
            : [];

        $recentSales = $canViewSales
            ? $this->recentSales($shopId, $restrictToShopIds, $shopNamesById)
            : [];

        $branches = ($canViewShops || count($accessibleBranches) > 1)
            ? $this->branchPerformance($accessibleBranches, $start, $end, $canViewSales, $canViewRepairs, $canViewInventory)
            : [];

        return [
            'range' => $range,
            'range_label' => $rangeLabel,
            'date_label' => Carbon::now()->format('l, M j, Y'),
            'revenue' => $salesStats['revenue'] ?? null,
            'analytics' => $salesStats['analytics'] ?? null,
            'repairs_summary' => $repairSummary,
            'inventory' => $inventorySummary,
            'disputes' => $disputesSummary,
            'repair_queue' => $repairQueue,
            'recent_sales' => $recentSales,
            'branches' => $branches,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon, 4: string}
     */
    private function resolveWindow(string $range): array
    {
        $now = Carbon::now();

        return match ($range) {
            '7d' => [
                $now->copy()->subDays(6)->startOfDay(),
                $now->copy()->endOfDay(),
                $now->copy()->subDays(13)->startOfDay(),
                $now->copy()->subDays(7)->endOfDay(),
                'Last 7 days',
            ],
            '30d' => [
                $now->copy()->subDays(29)->startOfDay(),
                $now->copy()->endOfDay(),
                $now->copy()->subDays(59)->startOfDay(),
                $now->copy()->subDays(30)->endOfDay(),
                'Last 30 days',
            ],
            '90d' => [
                $now->copy()->subDays(89)->startOfDay(),
                $now->copy()->endOfDay(),
                $now->copy()->subDays(179)->startOfDay(),
                $now->copy()->subDays(90)->endOfDay(),
                'Last 90 days',
            ],
            default => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
                $now->copy()->subDay()->startOfDay(),
                $now->copy()->subDay()->endOfDay(),
                'Today',
            ],
        };
    }

    /**
     * @param  int[]|null  $restrictToShopIds
     * @return array{revenue: array<string, mixed>, analytics: array<string, mixed>}
     */
    private function revenueAndAnalytics(
        string $range,
        Carbon $start,
        Carbon $end,
        Carbon $prevStart,
        Carbon $prevEnd,
        ?int $shopId,
        ?array $restrictToShopIds,
        bool $canViewSales,
        bool $canViewRepairs,
    ): array {
        $buckets = $this->buildBuckets($range, $start, $end);
        $posByBucket = array_fill_keys(array_keys($buckets), 0);
        $repairByBucket = array_fill_keys(array_keys($buckets), 0);
        $checkinsByBucket = array_fill_keys(array_keys($buckets), 0);
        $completedByBucket = array_fill_keys(array_keys($buckets), 0);

        $posMinor = 0;
        $prevPosMinor = 0;
        $salesCount = 0;

        if ($canViewSales) {
            $salesRows = $this->scopeShop(DB::table('sales_sales'), $shopId, $restrictToShopIds)
                ->whereBetween('created_at', [$start, $end])
                ->get(['total_minor', 'created_at']);

            $salesCount = $salesRows->count();
            foreach ($salesRows as $row) {
                $amount = (int) $row->total_minor;
                $posMinor += $amount;
                $key = $this->bucketKeyForTimestamp(Carbon::parse($row->created_at), $range, $buckets);
                if ($key !== null) {
                    $posByBucket[$key] += $amount;
                }
            }

            $prevPosMinor = (int) $this->scopeShop(DB::table('sales_sales'), $shopId, $restrictToShopIds)
                ->whereBetween('created_at', [$prevStart, $prevEnd])
                ->sum('total_minor');
        }

        $repairMinor = 0;
        $prevRepairMinor = 0;
        $repairCount = 0;

        if ($canViewRepairs) {
            $repairPayments = $this->repairPaymentsQuery($shopId, $restrictToShopIds)
                ->whereBetween('payments_transactions.created_at', [$start, $end])
                ->get(['payments_transactions.amount_minor', 'payment_refund_totals.refunded_minor', 'payments_transactions.created_at']);

            foreach ($repairPayments as $payment) {
                $net = max(0, (int) $payment->amount_minor - (int) ($payment->refunded_minor ?? 0));
                $repairMinor += $net;
                $key = $this->bucketKeyForTimestamp(Carbon::parse($payment->created_at), $range, $buckets);
                if ($key !== null) {
                    $repairByBucket[$key] += $net;
                }
            }

            $prevPaymentRow = $this->repairPaymentsQuery($shopId, $restrictToShopIds)
                ->whereBetween('payments_transactions.created_at', [$prevStart, $prevEnd])
                ->selectRaw('coalesce(sum(payments_transactions.amount_minor - coalesce(payment_refund_totals.refunded_minor, 0)), 0) as total_minor')
                ->first();
            $prevRepairMinor = max(0, (int) ($prevPaymentRow->total_minor ?? 0));

            $repairJobs = $this->scopeShop(DB::table('repair_jobs'), $shopId, $restrictToShopIds)
                ->whereBetween('created_at', [$start, $end])
                ->get(['repair_status', 'created_at', 'updated_at']);

            $repairCount = $repairJobs->count();
            foreach ($repairJobs as $job) {
                $createdKey = $this->bucketKeyForTimestamp(Carbon::parse($job->created_at), $range, $buckets);
                if ($createdKey !== null) {
                    $checkinsByBucket[$createdKey] += 1;
                }
            }

            $completedJobs = $this->scopeShop(DB::table('repair_jobs'), $shopId, $restrictToShopIds)
                ->where('repair_status', 'completed')
                ->whereBetween('updated_at', [$start, $end])
                ->get(['updated_at']);

            foreach ($completedJobs as $job) {
                $doneKey = $this->bucketKeyForTimestamp(Carbon::parse($job->updated_at), $range, $buckets);
                if ($doneKey !== null) {
                    $completedByBucket[$doneKey] += 1;
                }
            }
        }

        $totalMinor = $posMinor + $repairMinor;
        $prevTotalMinor = $prevPosMinor + $prevRepairMinor;
        $deltaPercent = null;
        if ($prevTotalMinor > 0) {
            $deltaPercent = round((($totalMinor - $prevTotalMinor) / $prevTotalMinor) * 100, 1);
        } elseif ($totalMinor > 0) {
            $deltaPercent = 100.0;
        }

        $sparkline = [];
        foreach (array_keys($buckets) as $key) {
            $sparkline[] = $posByBucket[$key] + $repairByBucket[$key];
        }

        $ticketCount = $salesCount + $repairCount;

        return [
            'revenue' => [
                'total_minor' => $totalMinor,
                'pos_minor' => $posMinor,
                'repair_minor' => $repairMinor,
                'delta_percent' => $deltaPercent,
                'sparkline' => $sparkline,
            ],
            'analytics' => [
                'labels' => array_values($buckets),
                'pos_series_minor' => array_values($posByBucket),
                'repair_series_minor' => array_values($repairByBucket),
                'checkins_series' => array_values($checkinsByBucket),
                'completed_series' => array_values($completedByBucket),
                'avg_ticket_minor' => $ticketCount > 0 ? (int) round($totalMinor / $ticketCount) : 0,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buildBuckets(string $range, Carbon $start, Carbon $end): array
    {
        $buckets = [];

        if ($range === 'today') {
            for ($hour = 8; $hour <= 19; $hour++) {
                $key = sprintf('%02d', $hour);
                $label = Carbon::today()->setHour($hour)->format('g A');
                $buckets[$key] = $label;
            }

            return $buckets;
        }

        if ($range === '7d') {
            $cursor = $start->copy()->startOfDay();
            while ($cursor->lte($end)) {
                $buckets[$cursor->toDateString()] = $cursor->format('D j');
                $cursor->addDay();
            }

            return $buckets;
        }

        if ($range === '30d') {
            $cursor = $start->copy()->startOfDay();
            $weekIdx = 1;
            while ($cursor->lte($end)) {
                $weekEnd = $cursor->copy()->addDays(5)->min($end);
                $key = $cursor->toDateString().'|'.$weekEnd->toDateString();
                $buckets[$key] = $cursor->format('M j').'-'.$weekEnd->format('j');
                $cursor = $weekEnd->copy()->addDay();
                $weekIdx++;
                if ($weekIdx > 8) {
                    break;
                }
            }

            return $buckets;
        }

        // 90d: bucket by calendar month (or 15-day slices if fewer than 3 months)
        $cursor = $start->copy()->startOfMonth();
        while ($cursor->lte($end)) {
            $buckets[$cursor->format('Y-m')] = $cursor->format('M Y');
            $cursor->addMonth();
        }

        return $buckets;
    }

    /**
     * @param  array<string, string>  $buckets
     */
    private function bucketKeyForTimestamp(Carbon $timestamp, string $range, array $buckets): ?string
    {
        if ($range === 'today') {
            $hour = (int) $timestamp->format('G');
            $clamped = max(8, min(19, $hour));
            $key = sprintf('%02d', $clamped);

            return array_key_exists($key, $buckets) ? $key : null;
        }

        if ($range === '7d') {
            $key = $timestamp->toDateString();

            return array_key_exists($key, $buckets) ? $key : null;
        }

        if ($range === '30d') {
            $date = $timestamp->toDateString();
            foreach (array_keys($buckets) as $key) {
                [$from, $to] = explode('|', $key);
                if ($date >= $from && $date <= $to) {
                    return $key;
                }
            }

            return null;
        }

        $monthKey = $timestamp->format('Y-m');

        return array_key_exists($monthKey, $buckets) ? $monthKey : null;
    }

    /**
     * @param  int[]|null  $restrictToShopIds
     */
    private function repairPaymentsQuery(?int $shopId, ?array $restrictToShopIds): Builder
    {
        $refundTotals = DB::table('payment_refunds')
            ->select('payment_transaction_id', DB::raw('SUM(amount_minor) as refunded_minor'))
            ->groupBy('payment_transaction_id');

        $query = DB::table('payments_transactions')
            ->join('repair_jobs', function ($join): void {
                $join->on('repair_jobs.id', '=', 'payments_transactions.payable_id')
                    ->where('payments_transactions.payable_type', '=', 'repair_job');
            })
            ->leftJoinSub($refundTotals, 'payment_refund_totals', 'payment_refund_totals.payment_transaction_id', '=', 'payments_transactions.id')
            ->whereIn('payments_transactions.status', ['confirmed', 'partially_refunded']);

        if ($shopId !== null) {
            $query->where('repair_jobs.shop_id', $shopId);
        } elseif ($restrictToShopIds !== null) {
            $query->whereIn('repair_jobs.shop_id', $restrictToShopIds);
        }

        return $query;
    }

    /**
     * @param  int[]|null  $restrictToShopIds
     * @return array<string, mixed>
     */
    private function repairsSummary(Carbon $start, Carbon $end, ?int $shopId, ?array $restrictToShopIds): array
    {
        $now = Carbon::now();

        $openJobs = $this->scopeShop(DB::table('repair_jobs'), $shopId, $restrictToShopIds)
            ->whereNotIn('repair_status', self::TERMINAL_REPAIR_STATUSES)
            ->get(['id', 'repair_status', 'repair_deadline_at']);

        $inProgress = 0;
        $awaiting = 0;
        $overdue = 0;

        foreach ($openJobs as $job) {
            $deadlinePassed = $job->repair_deadline_at !== null && Carbon::parse($job->repair_deadline_at)->lt($now);
            if ($job->repair_status === 'payment_overdue' || $deadlinePassed) {
                $overdue++;
            } elseif (in_array($job->repair_status, ['awaiting_parts', 'awaiting_authorization'], true)) {
                $awaiting++;
            } else {
                $inProgress++;
            }
        }

        // Completed repairs with a pending/overdue collection case are "Ready for pickup"
        $readyQuery = DB::table('collection_cases')
            ->where('source_type', 'repair_job')
            ->whereIn('status', ['pending', 'overdue']);
        if ($shopId !== null) {
            $readyQuery->where('shop_id', $shopId);
        } elseif ($restrictToShopIds !== null) {
            $readyQuery->whereIn('shop_id', $restrictToShopIds);
        }
        $ready = (int) $readyQuery->count();

        $rangeJobs = $this->scopeShop(DB::table('repair_jobs'), $shopId, $restrictToShopIds)
            ->whereBetween('created_at', [$start, $end])
            ->get(['repair_status', 'created_at', 'updated_at']);

        $checkins = $rangeJobs->count();
        $completedInRange = $rangeJobs->where('repair_status', 'completed')->count();
        $completionRate = $checkins > 0 ? round(($completedInRange / $checkins) * 100, 1) : 0.0;

        $completedForTurnaround = $this->scopeShop(DB::table('repair_jobs'), $shopId, $restrictToShopIds)
            ->where('repair_status', 'completed')
            ->whereBetween('updated_at', [$start, $end])
            ->get(['created_at', 'updated_at']);

        $avgTurnaroundLabel = '—';
        if ($completedForTurnaround->isNotEmpty()) {
            $avgHours = $completedForTurnaround->avg(static fn ($job): float => max(
                0.1,
                Carbon::parse($job->created_at)->diffInMinutes(Carbon::parse($job->updated_at)) / 60
            ));

            if ($avgHours !== null) {
                $avgTurnaroundLabel = $avgHours >= 24
                    ? round($avgHours / 24, 1).'d'
                    : round($avgHours, 1).' hrs';
            }
        }

        return [
            'open_count' => $openJobs->count(),
            'in_progress_count' => $inProgress,
            'awaiting_count' => $awaiting,
            'ready_count' => $ready,
            'overdue_count' => $overdue,
            'checkins_in_range_count' => $checkins,
            'completed_in_range_count' => $completedInRange,
            'completion_rate' => $completionRate,
            'avg_turnaround_label' => $avgTurnaroundLabel,
        ];
    }

    /**
     * @param  int[]|null  $restrictToShopIds
     * @param  array<int, string>  $shopNamesById
     * @return array<string, mixed>
     */
    private function inventorySummary(?int $shopId, ?array $restrictToShopIds, array $shopNamesById): array
    {
        $health = $this->inventoryHealth->forShop($shopId);
        $lowRows = $this->lowStock->forShop($shopId, $restrictToShopIds);

        $skuMeta = DB::table('inventory_skus')
            ->join('inventory_products', 'inventory_products.id', '=', 'inventory_skus.product_id')
            ->get([
                'inventory_skus.id as sku_id',
                'inventory_skus.product_id',
                'inventory_skus.cost_price_minor',
                'inventory_products.category',
            ])
            ->keyBy('sku_id');

        $lowSkuIdsByCategory = [];
        $lowItems = [];

        foreach ($lowRows as $row) {
            $skuId = (int) $row['sku_id'];
            $meta = $skuMeta->get($skuId);
            $category = (string) ($meta->category ?? 'General');
            $lowSkuIdsByCategory[$category][$skuId] = true;

            if (count($lowItems) < 25) {
                $rowShopId = (int) $row['shop_id'];
                $lowItems[] = [
                    'sku_id' => $skuId,
                    'product_id' => (int) ($meta->product_id ?? 0),
                    'sku_code' => (string) $row['sku_code'],
                    'name' => trim("{$row['brand']} {$row['model']}"),
                    'category' => $category,
                    'shop_id' => $rowShopId,
                    'shop_name' => $shopNamesById[$rowShopId] ?? "Shop #{$rowShopId}",
                    'available' => (int) $row['available'],
                    'threshold' => (int) ($row['low_stock_threshold'] ?? 0),
                    'cost_price_minor' => (int) ($meta->cost_price_minor ?? 0),
                    'is_serialized' => (bool) $row['is_serialized'],
                ];
            }
        }

        usort($lowItems, static fn (array $a, array $b): int => $a['available'] <=> $b['available']);

        $categoryTotals = DB::table('inventory_skus')
            ->join('inventory_products', 'inventory_products.id', '=', 'inventory_skus.product_id')
            ->select('inventory_products.category', DB::raw('count(*) as total_skus'))
            ->groupBy('inventory_products.category')
            ->orderByDesc('total_skus')
            ->limit(4)
            ->get();

        $categories = $categoryTotals->map(function ($row) use ($lowSkuIdsByCategory): array {
            $name = (string) $row->category;
            $total = max(1, (int) $row->total_skus);
            $lowCount = count($lowSkuIdsByCategory[$name] ?? []);
            $healthyPct = max(0, (int) round((($total - min($lowCount, $total)) / $total) * 100));

            return [
                'name' => $name,
                'total_skus' => (int) $row->total_skus,
                'low_count' => $lowCount,
                'healthy_percent' => $healthyPct,
            ];
        })->all();

        $totalSkus = (int) $health['total_skus'];
        $lowCount = (int) $health['low_stock_count'];
        $outCount = (int) $health['out_of_stock_count'];
        $wellStocked = max(0, $totalSkus - $lowCount);
        $healthyPercent = $totalSkus > 0 ? (int) round(($wellStocked / $totalSkus) * 100) : 100;

        return [
            'total_skus' => $totalSkus,
            'well_stocked_count' => $wellStocked,
            'low_stock_count' => $lowCount,
            'out_of_stock_count' => $outCount,
            'healthy_percent' => $healthyPercent,
            'categories' => $categories,
            'low_stock_items' => $lowItems,
        ];
    }

    /**
     * @param  int[]|null  $restrictToShopIds
     * @param  array<int, string>  $shopNamesById
     * @return array<string, mixed>
     */
    private function disputesSummary(
        bool $canViewPayments,
        bool $canViewWarranty,
        ?int $shopId,
        ?array $restrictToShopIds,
        array $shopNamesById,
    ): array {
        $items = [];
        $paymentCount = 0;
        $warrantyCount = 0;

        if ($canViewPayments) {
            $paymentRows = DB::table('payments_transactions')
                ->where('status', 'disputed')
                ->orderByDesc('created_at')
                ->limit(10)
                ->get();

            $paymentCount = (int) DB::table('payments_transactions')->where('status', 'disputed')->count();

            foreach ($paymentRows as $row) {
                $items[] = [
                    'id' => "PAY-{$row->id}",
                    'kind' => 'Payment',
                    'reference' => strtoupper((string) $row->method).' · '.str_replace('_', ' ', (string) $row->purpose),
                    'customer_name' => $row->provider_reference ?: "Payable #{$row->payable_id}",
                    'shop_name' => 'Payments Ledger',
                    'summary' => "Disputed transaction ({$row->payable_type} #{$row->payable_id})",
                    'status' => (string) $row->status,
                    'amount_minor' => (int) $row->amount_minor,
                    'created_at' => Carbon::parse($row->created_at)->toIso8601String(),
                    'href' => "/admin/payments/{$row->id}",
                ];
            }
        }

        if ($canViewWarranty) {
            $openStates = ['submitted', 'under_assessment', 'eligible', 'remedy_selected'];
            $warrantyQuery = DB::table('warranty_claims')
                ->leftJoin('customers', 'customers.id', '=', 'warranty_claims.customer_id')
                ->leftJoin('repair_jobs', 'repair_jobs.id', '=', 'warranty_claims.originating_repair_job_id')
                ->leftJoin('sales_sales', 'sales_sales.id', '=', 'warranty_claims.originating_sale_id')
                ->whereIn('warranty_claims.resolution_state', $openStates);

            if ($shopId !== null) {
                $warrantyQuery->where(function ($inner) use ($shopId): void {
                    $inner->where('repair_jobs.shop_id', $shopId)
                        ->orWhere('sales_sales.shop_id', $shopId);
                });
            } elseif ($restrictToShopIds !== null) {
                $warrantyQuery->where(function ($inner) use ($restrictToShopIds): void {
                    $inner->whereIn('repair_jobs.shop_id', $restrictToShopIds)
                        ->orWhereIn('sales_sales.shop_id', $restrictToShopIds);
                });
            }

            $warrantyCount = (int) (clone $warrantyQuery)->count();
            $claimRows = $warrantyQuery
                ->orderByDesc('warranty_claims.created_at')
                ->limit(10)
                ->get([
                    'warranty_claims.id',
                    'warranty_claims.resolution_state',
                    'warranty_claims.selected_remedy',
                    'warranty_claims.assessment_notes',
                    'warranty_claims.originating_repair_job_id',
                    'warranty_claims.originating_sale_id',
                    'warranty_claims.created_at',
                    'customers.name as customer_name',
                    DB::raw('coalesce(repair_jobs.shop_id, sales_sales.shop_id) as resolved_shop_id'),
                ]);

            foreach ($claimRows as $row) {
                $resolvedShopId = $row->resolved_shop_id !== null ? (int) $row->resolved_shop_id : null;
                $items[] = [
                    'id' => "CLM-{$row->id}",
                    'kind' => 'Warranty',
                    'reference' => $row->originating_repair_job_id !== null
                        ? "Repair #{$row->originating_repair_job_id}"
                        : ($row->originating_sale_id !== null ? "Sale #{$row->originating_sale_id}" : "Claim #{$row->id}"),
                    'customer_name' => (string) ($row->customer_name ?? 'Customer'),
                    'shop_name' => $resolvedShopId !== null ? ($shopNamesById[$resolvedShopId] ?? "Shop #{$resolvedShopId}") : 'All shops',
                    'summary' => $row->assessment_notes ?: ('State: '.str_replace('_', ' ', (string) $row->resolution_state)),
                    'status' => (string) $row->resolution_state,
                    'amount_minor' => null,
                    'created_at' => Carbon::parse($row->created_at)->toIso8601String(),
                    'href' => "/admin/warranty/claims/{$row->id}",
                ];
            }
        }

        usort($items, static fn (array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));

        return [
            'total_count' => $paymentCount + $warrantyCount,
            'warranty_count' => $warrantyCount,
            'payment_count' => $paymentCount,
            'items' => array_slice($items, 0, 12),
        ];
    }

    /**
     * @param  int[]|null  $restrictToShopIds
     * @param  array<int, string>  $shopNamesById
     * @return array<int, array<string, mixed>>
     */
    private function repairQueue(?int $shopId, ?array $restrictToShopIds, array $shopNamesById): array
    {
        $query = $this->scopeShop(DB::table('repair_jobs'), $shopId, $restrictToShopIds)
            ->orderByDesc('created_at')
            ->limit(25);

        $jobs = $query->get();
        if ($jobs->isEmpty()) {
            return [];
        }

        $jobIds = $jobs->pluck('id')->all();
        $customerIds = $jobs->pluck('customer_id')->filter()->unique()->all();
        $staffIds = $jobs->pluck('technician_staff_id')
            ->merge($jobs->pluck('sales_rep_staff_id'))
            ->filter()
            ->unique()
            ->all();

        $customers = $customerIds === []
            ? collect()
            : DB::table('customers')->whereIn('id', $customerIds)->get(['id', 'name', 'phone'])->keyBy('id');

        $staffNames = $staffIds === []
            ? collect()
            : DB::table('staff')->whereIn('id', $staffIds)->pluck('name', 'id');

        $readyCaseJobIds = DB::table('collection_cases')
            ->where('source_type', 'repair_job')
            ->whereIn('source_id', $jobIds)
            ->whereIn('status', ['pending', 'overdue'])
            ->pluck('source_id')
            ->flip()
            ->all();

        $partsByJob = DB::table('repair_parts_reservations')
            ->join('inventory_skus', 'inventory_skus.id', '=', 'repair_parts_reservations.sku_id')
            ->join('inventory_products', 'inventory_products.id', '=', 'inventory_skus.product_id')
            ->whereIn('repair_parts_reservations.repair_job_id', $jobIds)
            ->whereIn('repair_parts_reservations.status', ['reserved', 'installed'])
            ->get([
                'repair_parts_reservations.repair_job_id',
                'repair_parts_reservations.quantity',
                'inventory_products.brand',
                'inventory_products.model',
                'inventory_skus.sku_code',
            ])
            ->groupBy('repair_job_id');

        $now = Carbon::now();

        return $jobs->map(function ($job) use ($customers, $staffNames, $shopNamesById, $readyCaseJobIds, $partsByJob, $now): array {
            $customer = $job->customer_id !== null ? $customers->get($job->customer_id) : null;
            $deadlinePassed = $job->repair_deadline_at !== null
                && ! in_array($job->repair_status, self::TERMINAL_REPAIR_STATUSES, true)
                && Carbon::parse($job->repair_deadline_at)->lt($now);
            $isOverdue = $job->repair_status === 'payment_overdue' || $deadlinePassed;
            $isReady = $job->repair_status === 'completed' && array_key_exists($job->id, $readyCaseJobIds);

            $queueBucket = match (true) {
                $isOverdue => 'Overdue',
                $isReady => 'Ready',
                in_array($job->repair_status, ['awaiting_parts', 'awaiting_authorization'], true) => 'Awaiting Parts',
                $job->repair_status === 'completed' => 'Completed',
                in_array($job->repair_status, ['unrepairable', 'expired_cancelled', 'cancelled', 'failed_requires_resolution'], true) => 'Completed',
                default => 'In Progress',
            };

            $stageIndex = match ($job->repair_status) {
                'received' => 0,
                'diagnosing', 'awaiting_authorization' => 1,
                'awaiting_parts', 'in_progress', 'payment_overdue' => 2,
                'completed' => $isReady ? 3 : 4,
                default => 4,
            };

            $parts = ($partsByJob->get($job->id) ?? collect())
                ->map(static fn ($part): string => trim("{$part->brand} {$part->model}").($part->quantity > 1 ? " ×{$part->quantity}" : ''))
                ->values()
                ->all();

            return [
                'id' => (int) $job->id,
                'shop_id' => (int) $job->shop_id,
                'shop_name' => $shopNamesById[(int) $job->shop_id] ?? "Shop #{$job->shop_id}",
                'customer_name' => $customer->name ?? $job->walk_in_name ?? 'Walk-in Customer',
                'customer_phone' => $customer->phone ?? $job->walk_in_phone ?? '—',
                'device_name' => trim("{$job->device_make} {$job->device_model}"),
                'reported_issue' => $job->reported_issue ?: 'General diagnostics & service',
                'imei_serial' => $job->device_imei_serial ?: 'Not recorded',
                'technician_name' => $job->technician_staff_id !== null ? ($staffNames[$job->technician_staff_id] ?? 'Unassigned') : 'Unassigned',
                'sales_rep_name' => $job->sales_rep_staff_id !== null ? ($staffNames[$job->sales_rep_staff_id] ?? null) : null,
                'repair_status' => (string) $job->repair_status,
                'queue_bucket' => $queueBucket,
                'stage_index' => $stageIndex,
                'financial_status' => (string) $job->financial_status,
                'cost_minor' => (int) ($job->repair_cost_minor ?? $job->labour_charge_minor ?? 0),
                'is_paid' => $job->financial_status === 'fully_paid',
                'is_overdue' => $isOverdue,
                'parts' => $parts,
                'created_at' => Carbon::parse($job->created_at)->toIso8601String(),
                'href' => "/admin/repairs/{$job->id}",
            ];
        })->all();
    }

    /**
     * @param  int[]|null  $restrictToShopIds
     * @param  array<int, string>  $shopNamesById
     * @return array<int, array<string, mixed>>
     */
    private function recentSales(?int $shopId, ?array $restrictToShopIds, array $shopNamesById): array
    {
        $sales = $this->scopeShop(DB::table('sales_sales'), $shopId, $restrictToShopIds)
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        if ($sales->isEmpty()) {
            return [];
        }

        $customerIds = $sales->pluck('customer_id')->filter()->unique()->all();
        $checkoutIds = $sales->pluck('sales_checkout_id')->filter()->unique()->all();

        $customers = $customerIds === []
            ? collect()
            : DB::table('customers')->whereIn('id', $customerIds)->pluck('name', 'id');

        $itemsByCheckout = $checkoutIds === []
            ? collect()
            : DB::table('sales_checkout_items')
                ->join('inventory_skus', 'inventory_skus.id', '=', 'sales_checkout_items.sku_id')
                ->join('inventory_products', 'inventory_products.id', '=', 'inventory_skus.product_id')
                ->whereIn('sales_checkout_items.sales_checkout_id', $checkoutIds)
                ->get([
                    'sales_checkout_items.sales_checkout_id',
                    'sales_checkout_items.quantity',
                    'sales_checkout_items.unit_price_minor',
                    'inventory_products.brand',
                    'inventory_products.model',
                ])
                ->groupBy('sales_checkout_id');

        return $sales->map(function ($sale) use ($customers, $itemsByCheckout, $shopNamesById): array {
            $items = ($itemsByCheckout->get($sale->sales_checkout_id) ?? collect())
                ->map(static fn ($item): array => [
                    'name' => trim("{$item->brand} {$item->model}"),
                    'quantity' => (int) $item->quantity,
                    'line_total_minor' => (int) $item->unit_price_minor * (int) $item->quantity,
                ])
                ->values()
                ->all();

            return [
                'id' => (int) $sale->id,
                'invoice_number' => (string) $sale->invoice_number,
                'shop_id' => (int) $sale->shop_id,
                'shop_name' => $shopNamesById[(int) $sale->shop_id] ?? "Shop #{$sale->shop_id}",
                'customer_name' => $sale->customer_id !== null
                    ? ($customers[$sale->customer_id] ?? $sale->walk_in_name ?? 'Customer')
                    : ($sale->walk_in_name ?? 'Walk-in Customer'),
                'payment_method' => (string) $sale->payment_method,
                'total_minor' => (int) $sale->total_minor,
                'created_at' => Carbon::parse($sale->created_at)->toIso8601String(),
                'items' => $items,
                'href' => "/admin/sales/{$sale->id}",
                'receipt_href' => "/admin/sales/{$sale->id}/receipt",
            ];
        })->all();
    }

    /**
     * @param  array<int, array{id:int, name:string, sku_prefix_code:string, is_warehouse:bool}>  $accessibleBranches
     * @return array<int, array<string, mixed>>
     */
    private function branchPerformance(
        array $accessibleBranches,
        Carbon $start,
        Carbon $end,
        bool $canViewSales,
        bool $canViewRepairs,
        bool $canViewInventory,
    ): array {
        if ($accessibleBranches === []) {
            return [];
        }

        $branchIds = array_column($accessibleBranches, 'id');
        $shopMeta = DB::table('shops')
            ->whereIn('id', $branchIds)
            ->get(['id', 'address', 'contact_phone', 'contact_email'])
            ->keyBy('id');

        $salesByShop = $canViewSales
            ? DB::table('sales_sales')
                ->whereIn('shop_id', $branchIds)
                ->whereBetween('created_at', [$start, $end])
                ->select('shop_id', DB::raw('count(*) as sales_count'), DB::raw('coalesce(sum(total_minor), 0) as revenue_minor'))
                ->groupBy('shop_id')
                ->get()
                ->keyBy('shop_id')
            : collect();

        $repairRevenueByShop = [];
        $openRepairsByShop = [];

        if ($canViewRepairs) {
            $refundTotals = DB::table('payment_refunds')
                ->select('payment_transaction_id', DB::raw('SUM(amount_minor) as refunded_minor'))
                ->groupBy('payment_transaction_id');

            $repairRevRows = DB::table('payments_transactions')
                ->join('repair_jobs', function ($join): void {
                    $join->on('repair_jobs.id', '=', 'payments_transactions.payable_id')
                        ->where('payments_transactions.payable_type', '=', 'repair_job');
                })
                ->leftJoinSub($refundTotals, 'payment_refund_totals', 'payment_refund_totals.payment_transaction_id', '=', 'payments_transactions.id')
                ->whereIn('repair_jobs.shop_id', $branchIds)
                ->whereIn('payments_transactions.status', ['confirmed', 'partially_refunded'])
                ->whereBetween('payments_transactions.created_at', [$start, $end])
                ->select('repair_jobs.shop_id', DB::raw('coalesce(sum(payments_transactions.amount_minor - coalesce(payment_refund_totals.refunded_minor, 0)), 0) as revenue_minor'))
                ->groupBy('repair_jobs.shop_id')
                ->get();

            foreach ($repairRevRows as $row) {
                $repairRevenueByShop[(int) $row->shop_id] = max(0, (int) $row->revenue_minor);
            }

            $openRepairsByShop = DB::table('repair_jobs')
                ->whereIn('shop_id', $branchIds)
                ->whereNotIn('repair_status', self::TERMINAL_REPAIR_STATUSES)
                ->select('shop_id', DB::raw('count(*) as open_count'))
                ->groupBy('shop_id')
                ->pluck('open_count', 'shop_id')
                ->all();
        }

        $lowByShop = [];
        if ($canViewInventory) {
            foreach ($this->lowStock->forShop(null, $branchIds) as $row) {
                $sid = (int) $row['shop_id'];
                $lowByShop[$sid] = ($lowByShop[$sid] ?? 0) + 1;
            }
        }

        return array_map(function (array $branch) use ($shopMeta, $salesByShop, $repairRevenueByShop, $openRepairsByShop, $lowByShop): array {
            $id = $branch['id'];
            $meta = $shopMeta->get($id);
            $salesRow = $salesByShop->get($id);
            $posMinor = (int) ($salesRow->revenue_minor ?? 0);
            $repMinor = (int) ($repairRevenueByShop[$id] ?? 0);

            return [
                'id' => $id,
                'name' => $branch['name'],
                'short_code' => $branch['sku_prefix_code'],
                'address' => (string) ($meta->address ?? ''),
                'contact_phone' => (string) ($meta->contact_phone ?? ''),
                'is_warehouse' => $branch['is_warehouse'],
                'pos_revenue_minor' => $posMinor,
                'repair_revenue_minor' => $repMinor,
                'total_revenue_minor' => $posMinor + $repMinor,
                'sales_count' => (int) ($salesRow->sales_count ?? 0),
                'open_repairs_count' => (int) ($openRepairsByShop[$id] ?? 0),
                'low_stock_count' => (int) ($lowByShop[$id] ?? 0),
                'staff_count' => $this->shopStaff->staffCount($id),
                'href' => "/admin/shops/{$id}",
            ];
        }, $accessibleBranches);
    }
}
