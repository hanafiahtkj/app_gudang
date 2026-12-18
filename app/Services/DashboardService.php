<?php

namespace App\Services;

use App\Models\Nilai;
use App\Models\Warehouse;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function getDashboardData(array $filters = []): array
    {
        $now = Carbon::now('Asia/Makassar');
        $todayDate = $now->toDateString();

        $period = in_array($filters['period'] ?? null, ['today', '7d', 'month', 'custom'], true)
            ? $filters['period']
            : 'month';

        $warehouseId = null;
        if (!empty($filters['warehouse_id']) && is_numeric($filters['warehouse_id'])) {
            $candidateId = (int) $filters['warehouse_id'];
            if (Warehouse::where('id', $candidateId)->exists()) {
                $warehouseId = $candidateId;
            }
        }

        [$start, $end, $prevStart, $prevEnd, $monthYear, $periodLabel, $comparisonLabel] =
            $this->resolvePeriodRange($period, $filters['month_year'] ?? null, $now);

        $startDate = $start->toDateString();
        $endDate = $end->toDateString();
        $prevStartDate = $prevStart->toDateString();
        $prevEndDate = $prevEnd->toDateString();

        $warehouses = Warehouse::select('id', 'name')->orderBy('name')->get();

        $financial = $this->buildFinancialSummary($startDate, $endDate, $prevStartDate, $prevEndDate);
        $stockSnapshot = $this->buildStockSnapshot($warehouseId);
        $warehouseSummary = $this->buildWarehouseSummary($startDate, $endDate, $prevStartDate, $prevEndDate, $todayDate, $warehouseId, $stockSnapshot);
        $alerts = $this->buildAlerts($todayDate, $stockSnapshot['stock_health']);
        $cashflowChart = $this->buildCashflowChart($period, $start, $end, $now, $warehouseId);
        $financialChart = $this->buildFinancialChart($period, $start, $end, $now);
        $warehouseBreakdown = $this->buildWarehouseBreakdown($startDate, $endDate);
        $topProducts = $this->buildTopProducts($startDate, $endDate, $warehouseId);
        $recentActivities = $this->buildRecentActivities($warehouseId);

        return [
            'today' => $now->copy()->isoFormat('dddd, LL'),
            'today_param' => $now->format('d/m/Y'),
            'tot_products' => $warehouseSummary['tot_products'],
            'tot_warehouses' => $warehouseSummary['tot_warehouses'],
            'tot_purchases' => $warehouseSummary['purchase_products_today'],
            'tot_sales' => $warehouseSummary['sale_products_today'],
            'tot_stock_reductions' => $warehouseSummary['reduction_products_today'],
            'filters' => [
                'period' => $period,
                'month_year' => $monthYear,
                'warehouse_id' => $warehouseId,
                'period_label' => $periodLabel,
                'comparison_label' => $comparisonLabel,
            ],
            'warehouses' => $warehouses,
            'financial' => $financial,
            'warehouse_summary' => $warehouseSummary,
            'alerts' => $alerts,
            'low_stock_products' => $stockSnapshot['low_stock_products'],
            'cashflow_chart' => $cashflowChart,
            'financial_chart' => $financialChart,
            'warehouse_breakdown' => $warehouseBreakdown,
            'top_products' => $topProducts,
            'recent_activities' => $recentActivities,
        ];
    }

    private function resolvePeriodRange(string $period, ?string $monthYearInput, Carbon $now): array
    {
        $monthYear = $now->format('m/Y');

        if ($period === 'today') {
            $start = $now->copy()->startOfDay();
            $end = $now->copy()->endOfDay();
            $prevStart = $now->copy()->subDay()->startOfDay();
            $prevEnd = $now->copy()->subDay()->endOfDay();

            return [
                $start,
                $end,
                $prevStart,
                $prevEnd,
                $monthYear,
                'Hari Ini (' . $now->copy()->isoFormat('D MMM YYYY') . ')',
                'vs kemarin',
            ];
        }

        if ($period === '7d') {
            $start = $now->copy()->subDays(6)->startOfDay();
            $end = $now->copy()->endOfDay();
            $prevStart = $now->copy()->subDays(13)->startOfDay();
            $prevEnd = $now->copy()->subDays(7)->endOfDay();

            return [
                $start,
                $end,
                $prevStart,
                $prevEnd,
                $monthYear,
                '7 Hari Terakhir (' . $start->copy()->isoFormat('D MMM') . ' - ' . $end->copy()->isoFormat('D MMM YYYY') . ')',
                'vs 7 hari sebelumnya',
            ];
        }

        if ($period === 'custom' && $monthYearInput && preg_match('/^(0[1-9]|1[0-2])\/(\d{4})$/', $monthYearInput, $matches)) {
            $monthYear = $monthYearInput;
            $base = Carbon::createFromDate((int) $matches[2], (int) $matches[1], 1, 'Asia/Makassar');
        } else {
            $base = $now->copy()->startOfMonth();
        }

        $start = $base->copy()->startOfMonth();
        $end = $base->copy()->endOfMonth();
        $prevStart = $base->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd = $base->copy()->subMonthNoOverflow()->endOfMonth();

        return [
            $start,
            $end,
            $prevStart,
            $prevEnd,
            $monthYear,
            $base->copy()->isoFormat('MMMM YYYY'),
            'vs bulan lalu',
        ];
    }

    private function buildFinancialSummary(string $startDate, string $endDate, string $prevStartDate, string $prevEndDate): array
    {
        $current = DB::table('laba')
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->selectRaw('
                COALESCE(SUM(penjualan), 0) as penjualan,
                COALESCE(SUM(pengeluaran), 0) as pengeluaran,
                COALESCE(SUM(laba), 0) as laba,
                COALESCE(SUM(laba_pemilik), 0) as laba_pemilik,
                COALESCE(SUM(laba_karyawan), 0) as laba_karyawan,
                COUNT(*) as days_recorded
            ')
            ->first();

        $previous = DB::table('laba')
            ->whereBetween('tanggal', [$prevStartDate, $prevEndDate])
            ->selectRaw('
                COALESCE(SUM(penjualan), 0) as penjualan,
                COALESCE(SUM(pengeluaran), 0) as pengeluaran,
                COALESCE(SUM(laba), 0) as laba
            ')
            ->first();

        $nilai = Nilai::first();

        $penjualan = (float) ($current->penjualan ?? 0);
        $pengeluaran = (float) ($current->pengeluaran ?? 0);
        $laba = (float) ($current->laba ?? 0);
        $labaPemilik = (float) ($current->laba_pemilik ?? 0);
        $labaKaryawan = (float) ($current->laba_karyawan ?? 0);
        $daysRecorded = (int) ($current->days_recorded ?? 0);

        $prevPenjualan = (float) ($previous->penjualan ?? 0);
        $prevPengeluaran = (float) ($previous->pengeluaran ?? 0);
        $prevLaba = (float) ($previous->laba ?? 0);

        $profitMarginPct = $penjualan > 0 ? round(($laba / $penjualan) * 100, 1) : 0.0;

        return [
            'penjualan' => $penjualan,
            'pengeluaran' => $pengeluaran,
            'laba' => $laba,
            'laba_pemilik' => $labaPemilik,
            'laba_karyawan' => $labaKaryawan,
            'days_recorded' => $daysRecorded,
            'prev_penjualan' => $prevPenjualan,
            'prev_pengeluaran' => $prevPengeluaran,
            'prev_laba' => $prevLaba,
            'penjualan_growth_pct' => $this->computeGrowthPct($penjualan, $prevPenjualan),
            'pengeluaran_growth_pct' => $this->computeGrowthPct($pengeluaran, $prevPengeluaran),
            'laba_growth_pct' => $this->computeGrowthPct($laba, $prevLaba),
            'profit_margin_pct' => $profitMarginPct,
            'persen_pemilik' => (int) ($nilai->persen_pemilik ?? 0),
            'persen_karyawan' => (int) ($nilai->persen_karyawan ?? 0),
        ];
    }

    private function computeGrowthPct(float $current, float $previous): ?float
    {
        if ($previous == 0.0) {
            return null;
        }

        return round((($current - $previous) / abs($previous)) * 100, 1);
    }

    private function buildStockSnapshot(?int $warehouseId): array
    {
        $latestPurchaseIds = DB::table('purchase_details')
            ->select(DB::raw('MAX(id) as max_id'))
            ->groupBy('product_id');

        $latestUnitCostSubQuery = DB::table('purchase_details as pd')
            ->joinSub($latestPurchaseIds, 'latest', function ($join) {
                $join->on('pd.id', '=', 'latest.max_id');
            })
            ->select('pd.product_id', 'pd.unitcost');

        if ($warehouseId !== null) {
            $purchaseQuery = DB::table('purchase_details')
                ->join('purchases', 'purchase_details.purchase_id', '=', 'purchases.id')
                ->where('purchases.warehouse_id', $warehouseId)
                ->select('purchase_details.product_id', DB::raw('SUM(purchase_details.quantity) as total_purchase'))
                ->groupBy('purchase_details.product_id');

            $saleQuery = DB::table('sale_details')
                ->join('sales', 'sale_details.sale_id', '=', 'sales.id')
                ->where('sales.warehouse_id', $warehouseId)
                ->select('sale_details.product_id', DB::raw('SUM(sale_details.quantity) as total_sale'))
                ->groupBy('sale_details.product_id');

            $reductionQuery = DB::table('stock_reduction_details')
                ->join('stock_reductions', 'stock_reduction_details.stock_reduction_id', '=', 'stock_reductions.id')
                ->where('stock_reductions.warehouse_id', $warehouseId)
                ->select('stock_reduction_details.product_id', DB::raw('SUM(stock_reduction_details.quantity) as total_stock_reductions'))
                ->groupBy('stock_reduction_details.product_id');
        } else {
            $purchaseQuery = DB::table('purchase_details')
                ->select('product_id', DB::raw('SUM(quantity) as total_purchase'))
                ->groupBy('product_id');

            $saleQuery = DB::table('sale_details')
                ->select('product_id', DB::raw('SUM(quantity) as total_sale'))
                ->groupBy('product_id');

            $reductionQuery = DB::table('stock_reduction_details')
                ->select('product_id', DB::raw('SUM(quantity) as total_stock_reductions'))
                ->groupBy('product_id');
        }

        $query = DB::table('products')
            ->leftJoinSub($purchaseQuery, 'purchases', function ($join) {
                $join->on('products.id', '=', 'purchases.product_id');
            })
            ->leftJoinSub($saleQuery, 'sales', function ($join) {
                $join->on('products.id', '=', 'sales.product_id');
            })
            ->leftJoinSub($reductionQuery, 'stockreductions', function ($join) {
                $join->on('products.id', '=', 'stockreductions.product_id');
            })
            ->leftJoinSub($latestUnitCostSubQuery, 'unitcosts', function ($join) {
                $join->on('products.id', '=', 'unitcosts.product_id');
            })
            ->select(
                'products.id',
                'products.name',
                'products.unit',
                'products.min_stock',
                DB::raw('COALESCE(purchases.total_purchase, 0) - COALESCE(sales.total_sale, 0) - COALESCE(stockreductions.total_stock_reductions, 0) as stock'),
                'unitcosts.unitcost as unitcost'
            );

        if ($warehouseId !== null) {
            $query->where(function ($q) {
                $q->whereNotNull('purchases.product_id')
                    ->orWhereNotNull('sales.product_id')
                    ->orWhereNotNull('stockreductions.product_id');
            });
        }

        $rows = $query->get();

        $stockAssetValue = 0.0;
        $safeCount = 0;
        $lowCount = 0;
        $outCount = 0;
        $lowStockItems = [];

        foreach ($rows as $row) {
            $stock = (float) ($row->stock ?? 0);
            $minStock = (float) ($row->min_stock ?? 0);
            $unitCost = (float) ($row->unitcost ?? 0);

            if ($stock > 0) {
                $stockAssetValue += $stock * $unitCost;
            }

            if ($stock <= 0) {
                $outCount++;
                $lowStockItems[] = [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'unit' => $row->unit,
                    'stock' => round($stock, 2),
                    'min_stock' => round($minStock, 2),
                    'unitcost' => $row->unitcost !== null ? (float) $row->unitcost : null,
                    'status' => 'out',
                ];
            } elseif ($stock <= $minStock) {
                $lowCount++;
                $lowStockItems[] = [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'unit' => $row->unit,
                    'stock' => round($stock, 2),
                    'min_stock' => round($minStock, 2),
                    'unitcost' => $row->unitcost !== null ? (float) $row->unitcost : null,
                    'status' => 'low',
                ];
            } else {
                $safeCount++;
            }
        }

        usort($lowStockItems, function ($a, $b) {
            if ($a['stock'] === $b['stock']) {
                return strcmp($a['name'], $b['name']);
            }

            return $a['stock'] <=> $b['stock'];
        });

        return [
            'stock_asset_value' => round($stockAssetValue, 2),
            'stock_health' => [
                'total_products' => $rows->count(),
                'safe_count' => $safeCount,
                'low_count' => $lowCount,
                'out_count' => $outCount,
            ],
            'low_stock_products' => array_slice($lowStockItems, 0, 10),
        ];
    }

    private function buildWarehouseSummary(
        string $startDate,
        string $endDate,
        string $prevStartDate,
        string $prevEndDate,
        string $todayDate,
        ?int $warehouseId,
        array $stockSnapshot
    ): array {
        $purchaseStats = DB::table('purchases')
            ->whereBetween('date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount, COUNT(*) as total_count')
            ->first();

        $prevPurchaseStats = DB::table('purchases')
            ->whereBetween('date', [$prevStartDate, $prevEndDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount')
            ->first();

        $saleStats = DB::table('sales')
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('COALESCE(SUM(total), 0) as total_amount, COUNT(*) as total_count')
            ->first();

        $prevSaleStats = DB::table('sales')
            ->whereBetween('sale_date', [$prevStartDate, $prevEndDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('COALESCE(SUM(total), 0) as total_amount')
            ->first();

        $reductionHeaderStats = DB::table('stock_reductions')
            ->whereBetween('stock_reduction_date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('COALESCE(SUM(total_products), 0) as total_qty, COUNT(*) as total_count')
            ->first();

        $prevReductionHeaderStats = DB::table('stock_reductions')
            ->whereBetween('stock_reduction_date', [$prevStartDate, $prevEndDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('COALESCE(SUM(total_products), 0) as total_qty')
            ->first();

        $latestPurchaseIds = DB::table('purchase_details')
            ->select(DB::raw('MAX(id) as max_id'))
            ->groupBy('product_id');

        $latestUnitCostSubQuery = DB::table('purchase_details as pd')
            ->joinSub($latestPurchaseIds, 'latest', function ($join) {
                $join->on('pd.id', '=', 'latest.max_id');
            })
            ->select('pd.product_id', 'pd.unitcost');

        $reductionLossQuery = DB::table('stock_reduction_details as srd')
            ->join('stock_reductions as sr', 'srd.stock_reduction_id', '=', 'sr.id')
            ->leftJoinSub($latestUnitCostSubQuery, 'uc', function ($join) {
                $join->on('srd.product_id', '=', 'uc.product_id');
            })
            ->whereBetween('sr.stock_reduction_date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('sr.warehouse_id', $warehouseId))
            ->selectRaw('COALESCE(SUM(srd.quantity), 0) as detail_qty, COALESCE(SUM(srd.quantity * COALESCE(uc.unitcost, 0)), 0) as loss_estimate')
            ->first();

        $prevReductionLossQuery = DB::table('stock_reduction_details as srd')
            ->join('stock_reductions as sr', 'srd.stock_reduction_id', '=', 'sr.id')
            ->leftJoinSub($latestUnitCostSubQuery, 'uc', function ($join) {
                $join->on('srd.product_id', '=', 'uc.product_id');
            })
            ->whereBetween('sr.stock_reduction_date', [$prevStartDate, $prevEndDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('sr.warehouse_id', $warehouseId))
            ->selectRaw('COALESCE(SUM(srd.quantity), 0) as detail_qty, COALESCE(SUM(srd.quantity * COALESCE(uc.unitcost, 0)), 0) as loss_estimate')
            ->first();

        $purchaseProductsPeriod = DB::table('purchases')
            ->join('purchase_details', 'purchases.id', '=', 'purchase_details.purchase_id')
            ->whereBetween('purchases.date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('purchases.warehouse_id', $warehouseId))
            ->distinct()
            ->count('purchase_details.product_id');

        $saleProductsPeriod = DB::table('sales')
            ->join('sale_details', 'sales.id', '=', 'sale_details.sale_id')
            ->whereBetween('sales.sale_date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('sales.warehouse_id', $warehouseId))
            ->distinct()
            ->count('sale_details.product_id');

        $reductionProductsPeriod = DB::table('stock_reductions')
            ->join('stock_reduction_details', 'stock_reductions.id', '=', 'stock_reduction_details.stock_reduction_id')
            ->whereBetween('stock_reductions.stock_reduction_date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('stock_reductions.warehouse_id', $warehouseId))
            ->distinct()
            ->count('stock_reduction_details.product_id');

        $purchaseProductsToday = DB::table('purchases')
            ->join('purchase_details', 'purchases.id', '=', 'purchase_details.purchase_id')
            ->whereDate('purchases.date', '=', $todayDate)
            ->when($warehouseId !== null, fn ($q) => $q->where('purchases.warehouse_id', $warehouseId))
            ->distinct()
            ->count('purchase_details.product_id');

        $saleProductsToday = DB::table('sales')
            ->join('sale_details', 'sales.id', '=', 'sale_details.sale_id')
            ->whereDate('sales.sale_date', '=', $todayDate)
            ->when($warehouseId !== null, fn ($q) => $q->where('sales.warehouse_id', $warehouseId))
            ->distinct()
            ->count('sale_details.product_id');

        $reductionProductsToday = DB::table('stock_reductions')
            ->join('stock_reduction_details', 'stock_reductions.id', '=', 'stock_reduction_details.stock_reduction_id')
            ->whereDate('stock_reductions.stock_reduction_date', '=', $todayDate)
            ->when($warehouseId !== null, fn ($q) => $q->where('stock_reductions.warehouse_id', $warehouseId))
            ->distinct()
            ->count('stock_reduction_details.product_id');

        $detailQty = (float) ($reductionLossQuery->detail_qty ?? 0);
        $headerQty = (float) ($reductionHeaderStats->total_qty ?? 0);
        $reductionQty = round($detailQty > 0 ? $detailQty : $headerQty, 2);

        $prevDetailQty = (float) ($prevReductionLossQuery->detail_qty ?? 0);
        $prevHeaderQty = (float) ($prevReductionHeaderStats->total_qty ?? 0);
        $prevReductionQty = round($prevDetailQty > 0 ? $prevDetailQty : $prevHeaderQty, 2);

        $purchaseTotal = (float) ($purchaseStats->total_amount ?? 0);
        $prevPurchaseTotal = (float) ($prevPurchaseStats->total_amount ?? 0);
        $saleTotal = (float) ($saleStats->total_amount ?? 0);
        $prevSaleTotal = (float) ($prevSaleStats->total_amount ?? 0);
        $reductionLoss = round((float) ($reductionLossQuery->loss_estimate ?? 0), 2);
        $prevReductionLoss = round((float) ($prevReductionLossQuery->loss_estimate ?? 0), 2);

        $reductionGrowthPct = $prevReductionLoss > 0
            ? $this->computeGrowthPct($reductionLoss, $prevReductionLoss)
            : $this->computeGrowthPct($reductionQty, $prevReductionQty);

        return [
            'tot_products' => DB::table('products')->count(),
            'tot_warehouses' => DB::table('warehouses')->count(),
            'purchase_total' => $purchaseTotal,
            'purchase_count' => (int) ($purchaseStats->total_count ?? 0),
            'purchase_products_period' => $purchaseProductsPeriod,
            'purchase_products_today' => $purchaseProductsToday,
            'purchase_growth_pct' => $this->computeGrowthPct($purchaseTotal, $prevPurchaseTotal),
            'sale_total' => $saleTotal,
            'sale_count' => (int) ($saleStats->total_count ?? 0),
            'sale_products_period' => $saleProductsPeriod,
            'sale_products_today' => $saleProductsToday,
            'sale_growth_pct' => $this->computeGrowthPct($saleTotal, $prevSaleTotal),
            'reduction_qty' => $reductionQty,
            'reduction_count' => (int) ($reductionHeaderStats->total_count ?? 0),
            'reduction_products_period' => $reductionProductsPeriod,
            'reduction_loss_estimate' => $reductionLoss,
            'reduction_products_today' => $reductionProductsToday,
            'reduction_growth_pct' => $reductionGrowthPct,
            'stock_asset_value' => $stockSnapshot['stock_asset_value'],
            'stock_health' => $stockSnapshot['stock_health'],
        ];
    }

    private function buildAlerts(string $todayDate, array $stockHealth): array
    {
        $sevenDaysAgo = Carbon::parse($todayDate, 'Asia/Makassar')->subDays(6)->toDateString();

        $salesByDate = DB::table('sales')
            ->whereBetween('sale_date', [$sevenDaysAgo, $todayDate])
            ->select('sale_date', DB::raw('SUM(total) as total_pengeluaran'))
            ->groupBy('sale_date')
            ->havingRaw('SUM(total) > 0')
            ->orderBy('sale_date', 'desc')
            ->get();

        $recordedLabaDates = DB::table('laba')
            ->whereBetween('tanggal', [$sevenDaysAgo, $todayDate])
            ->pluck('tanggal')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->flip()
            ->all();

        $unrecordedLabaDates = [];
        foreach ($salesByDate as $saleRow) {
            $dateStr = Carbon::parse($saleRow->sale_date)->toDateString();
            if (!isset($recordedLabaDates[$dateStr])) {
                $unrecordedLabaDates[] = [
                    'date' => $dateStr,
                    'label' => Carbon::parse($dateStr, 'Asia/Makassar')->isoFormat('D MMM YYYY'),
                    'total_pengeluaran' => (float) $saleRow->total_pengeluaran,
                ];
            }
            if (count($unrecordedLabaDates) >= 5) {
                break;
            }
        }

        return [
            'unrecorded_laba_dates' => $unrecordedLabaDates,
            'low_stock_count' => (int) ($stockHealth['out_count'] + $stockHealth['low_count']),
        ];
    }

    private function buildCashflowChart(string $period, Carbon $start, Carbon $end, Carbon $now, ?int $warehouseId): array
    {
        if ($period === 'today' || $period === '7d') {
            $chartStart = $now->copy()->subDays(6)->startOfDay();
            $chartEnd = $now->copy()->endOfDay();
            $title = 'Grafik Mingguan Keluar Masuk (Nilai Rupiah)';
        } else {
            $chartStart = $start->copy();
            $chartEnd = $end->greaterThan($now) && $start->isSameMonth($now) ? $now->copy()->endOfDay() : $end->copy();
            $title = 'Grafik Keluar Masuk ' . $start->copy()->isoFormat('MMMM YYYY') . ' (Nilai Rupiah)';
        }

        $chartStartDate = $chartStart->toDateString();
        $chartEndDate = $chartEnd->toDateString();

        $purchasesByDate = DB::table('purchases')
            ->whereBetween('date', [$chartStartDate, $chartEndDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->select('date', DB::raw('SUM(total_amount) as total_pemasukan'))
            ->groupBy('date')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->date)->toDateString());

        $salesByDate = DB::table('sales')
            ->whereBetween('sale_date', [$chartStartDate, $chartEndDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->select('sale_date', DB::raw('SUM(total) as total_pengeluaran'))
            ->groupBy('sale_date')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->sale_date)->toDateString());

        $categories = [];
        $pemasukanSeries = [];
        $pengeluaranSeries = [];

        foreach (CarbonPeriod::create($chartStartDate, $chartEndDate) as $day) {
            $dateStr = $day->toDateString();
            $categories[] = ($period === 'today' || $period === '7d')
                ? $day->copy()->locale('id')->isoFormat('ddd D')
                : $day->format('d');

            $purchaseRow = $purchasesByDate->get($dateStr);
            $saleRow = $salesByDate->get($dateStr);

            $pemasukanSeries[] = $purchaseRow ? (float) $purchaseRow->total_pemasukan : 0.0;
            $pengeluaranSeries[] = $saleRow ? (float) $saleRow->total_pengeluaran : 0.0;
        }

        return [
            'title' => $title,
            'categories' => $categories,
            'series' => [
                'pemasukan' => $pemasukanSeries,
                'pengeluaran' => $pengeluaranSeries,
            ],
        ];
    }

    private function buildFinancialChart(string $period, Carbon $start, Carbon $end, Carbon $now): array
    {
        if ($period === 'today') {
            $chartStart = $now->copy()->subDays(6)->startOfDay();
            $chartEnd = $now->copy()->endOfDay();
            $title = 'Tren Keuangan 7 Hari Terakhir';
        } elseif ($period === '7d') {
            $chartStart = $start->copy();
            $chartEnd = $end->copy();
            $title = 'Tren Keuangan 7 Hari Terakhir';
        } else {
            $chartStart = $start->copy();
            $chartEnd = $end->greaterThan($now) && $start->isSameMonth($now) ? $now->copy()->endOfDay() : $end->copy();
            $title = 'Tren Keuangan ' . $start->copy()->isoFormat('MMMM YYYY');
        }

        $chartStartDate = $chartStart->toDateString();
        $chartEndDate = $chartEnd->toDateString();

        $labaRows = DB::table('laba')
            ->whereBetween('tanggal', [$chartStartDate, $chartEndDate])
            ->select('tanggal', 'penjualan', 'pengeluaran', 'laba')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->tanggal)->toDateString());

        $salesByDate = DB::table('sales')
            ->whereBetween('sale_date', [$chartStartDate, $chartEndDate])
            ->select('sale_date', DB::raw('SUM(total) as total_pengeluaran'))
            ->groupBy('sale_date')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->sale_date)->toDateString());

        $categories = [];
        $penjualanSeries = [];
        $pengeluaranSeries = [];
        $labaSeries = [];

        foreach (CarbonPeriod::create($chartStartDate, $chartEndDate) as $day) {
            $dateStr = $day->toDateString();
            $categories[] = $period === 'today' || $period === '7d'
                ? $day->copy()->locale('id')->isoFormat('D MMM')
                : $day->format('d');

            $labaRow = $labaRows->get($dateStr);
            $saleRow = $salesByDate->get($dateStr);

            if ($labaRow) {
                $penjualanSeries[] = (float) $labaRow->penjualan;
                $pengeluaranSeries[] = (float) $labaRow->pengeluaran;
                $labaSeries[] = (float) $labaRow->laba;
            } else {
                $penjualanSeries[] = 0.0;
                $pengeluaranSeries[] = $saleRow ? (float) $saleRow->total_pengeluaran : 0.0;
                $labaSeries[] = 0.0;
            }
        }

        return [
            'title' => $title,
            'categories' => $categories,
            'series' => [
                'penjualan' => $penjualanSeries,
                'pengeluaran' => $pengeluaranSeries,
                'laba' => $labaSeries,
            ],
        ];
    }

    private function buildWarehouseBreakdown(string $startDate, string $endDate): array
    {
        $purchasesSub = DB::table('purchases')
            ->whereBetween('date', [$startDate, $endDate])
            ->select('warehouse_id', DB::raw('SUM(total_amount) as total_purchase'))
            ->groupBy('warehouse_id');

        $salesSub = DB::table('sales')
            ->whereBetween('sale_date', [$startDate, $endDate])
            ->select('warehouse_id', DB::raw('SUM(total) as total_sale'))
            ->groupBy('warehouse_id');

        $reductionsSub = DB::table('stock_reduction_details as srd')
            ->join('stock_reductions as sr', 'srd.stock_reduction_id', '=', 'sr.id')
            ->whereBetween('sr.stock_reduction_date', [$startDate, $endDate])
            ->select('sr.warehouse_id', DB::raw('SUM(srd.quantity) as total_reduction_qty'))
            ->groupBy('sr.warehouse_id');

        $rows = DB::table('warehouses as w')
            ->leftJoinSub($purchasesSub, 'p', fn ($join) => $join->on('w.id', '=', 'p.warehouse_id'))
            ->leftJoinSub($salesSub, 's', fn ($join) => $join->on('w.id', '=', 's.warehouse_id'))
            ->leftJoinSub($reductionsSub, 'r', fn ($join) => $join->on('w.id', '=', 'r.warehouse_id'))
            ->select(
                'w.id',
                'w.name',
                DB::raw('COALESCE(p.total_purchase, 0) as total_purchase'),
                DB::raw('COALESCE(s.total_sale, 0) as total_sale'),
                DB::raw('COALESCE(r.total_reduction_qty, 0) as total_reduction_qty')
            )
            ->orderByDesc('total_sale')
            ->orderBy('w.name')
            ->get();

        return $rows->map(fn ($row) => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'total_purchase' => (float) $row->total_purchase,
            'total_sale' => (float) $row->total_sale,
            'total_reduction_qty' => round((float) $row->total_reduction_qty, 2),
        ])->values()->all();
    }

    private function buildTopProducts(string $startDate, string $endDate, ?int $warehouseId): array
    {
        $fastMoving = DB::table('sale_details as sd')
            ->join('sales as s', 'sd.sale_id', '=', 's.id')
            ->join('products as p', 'sd.product_id', '=', 'p.id')
            ->whereBetween('s.sale_date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('s.warehouse_id', $warehouseId))
            ->select(
                'sd.product_id',
                'p.name',
                'p.unit',
                DB::raw('SUM(sd.quantity) as total_qty'),
                DB::raw('SUM(sd.total) as total_amount')
            )
            ->groupBy('sd.product_id', 'p.name', 'p.unit')
            ->orderByDesc('total_qty')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'product_id' => (int) $row->product_id,
                'name' => $row->name,
                'unit' => $row->unit,
                'total_qty' => round((float) $row->total_qty, 2),
                'total_amount' => (float) $row->total_amount,
            ])
            ->values()
            ->all();

        $latestPurchaseIds = DB::table('purchase_details')
            ->select(DB::raw('MAX(id) as max_id'))
            ->groupBy('product_id');

        $latestUnitCostSubQuery = DB::table('purchase_details as pd')
            ->joinSub($latestPurchaseIds, 'latest', function ($join) {
                $join->on('pd.id', '=', 'latest.max_id');
            })
            ->select('pd.product_id', 'pd.unitcost');

        $topReductionRows = DB::table('stock_reduction_details as srd')
            ->join('stock_reductions as sr', 'srd.stock_reduction_id', '=', 'sr.id')
            ->join('products as p', 'srd.product_id', '=', 'p.id')
            ->leftJoinSub($latestUnitCostSubQuery, 'uc', function ($join) {
                $join->on('srd.product_id', '=', 'uc.product_id');
            })
            ->whereBetween('sr.stock_reduction_date', [$startDate, $endDate])
            ->when($warehouseId !== null, fn ($q) => $q->where('sr.warehouse_id', $warehouseId))
            ->select(
                'srd.product_id',
                'p.name',
                'p.unit',
                DB::raw('SUM(srd.quantity) as total_qty'),
                DB::raw('SUM(srd.quantity * COALESCE(uc.unitcost, 0)) as estimated_loss')
            )
            ->groupBy('srd.product_id', 'p.name', 'p.unit')
            ->orderByDesc('total_qty')
            ->limit(5)
            ->get();

        $lastReasons = [];
        $reductionProductIds = $topReductionRows->pluck('product_id')->all();
        if (!empty($reductionProductIds)) {
            $latestReductionIds = DB::table('stock_reduction_details as srd')
                ->join('stock_reductions as sr', 'srd.stock_reduction_id', '=', 'sr.id')
                ->whereIn('srd.product_id', $reductionProductIds)
                ->whereBetween('sr.stock_reduction_date', [$startDate, $endDate])
                ->when($warehouseId !== null, fn ($q) => $q->where('sr.warehouse_id', $warehouseId))
                ->select('srd.product_id', DB::raw('MAX(srd.id) as max_id'))
                ->groupBy('srd.product_id');

            $lastReasons = DB::table('stock_reduction_details as srd')
                ->joinSub($latestReductionIds, 'latest', fn ($join) => $join->on('srd.id', '=', 'latest.max_id'))
                ->pluck('srd.description', 'srd.product_id')
                ->all();
        }

        $topReductions = $topReductionRows->map(fn ($row) => [
            'product_id' => (int) $row->product_id,
            'name' => $row->name,
            'unit' => $row->unit,
            'total_qty' => round((float) $row->total_qty, 2),
            'estimated_loss' => round((float) $row->estimated_loss, 2),
            'last_reason' => $lastReasons[$row->product_id] ?? null,
        ])->values()->all();

        return [
            'fast_moving' => $fastMoving,
            'top_reductions' => $topReductions,
        ];
    }

    private function buildRecentActivities(?int $warehouseId): array
    {
        $purchaseQtySub = DB::table('purchase_details')
            ->select('purchase_id', DB::raw('SUM(quantity) as total_qty'))
            ->groupBy('purchase_id');

        $purchases = DB::table('purchases as p')
            ->leftJoin('warehouses as w', 'p.warehouse_id', '=', 'w.id')
            ->leftJoinSub($purchaseQtySub, 'pq', fn ($join) => $join->on('p.id', '=', 'pq.purchase_id'))
            ->when($warehouseId !== null, fn ($q) => $q->where('p.warehouse_id', $warehouseId))
            ->select(
                'p.id',
                'p.date as tx_date',
                'p.total_amount as amount',
                DB::raw('COALESCE(pq.total_qty, 0) as qty'),
                'p.created_at',
                'w.name as warehouse_name'
            )
            ->orderByDesc('p.date')
            ->orderByDesc('p.id')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'type' => 'purchase',
                'type_label' => 'Pemasukan',
                'date' => Carbon::parse($row->tx_date)->toDateString(),
                'date_label' => Carbon::parse($row->tx_date)->isoFormat('D MMM YYYY'),
                'created_at' => (string) ($row->created_at ?? $row->tx_date),
                'warehouse_name' => $row->warehouse_name ?? '-',
                'amount' => (float) $row->amount,
                'qty' => round((float) $row->qty, 2),
                'route_name' => 'purchases.show',
            ]);

        $sales = DB::table('sales as s')
            ->leftJoin('warehouses as w', 's.warehouse_id', '=', 'w.id')
            ->when($warehouseId !== null, fn ($q) => $q->where('s.warehouse_id', $warehouseId))
            ->select(
                's.id',
                's.sale_date as tx_date',
                's.total as amount',
                's.total_products as qty',
                's.created_at',
                'w.name as warehouse_name'
            )
            ->orderByDesc('s.sale_date')
            ->orderByDesc('s.id')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'type' => 'sale',
                'type_label' => 'Pengeluaran',
                'date' => Carbon::parse($row->tx_date)->toDateString(),
                'date_label' => Carbon::parse($row->tx_date)->isoFormat('D MMM YYYY'),
                'created_at' => (string) ($row->created_at ?? $row->tx_date),
                'warehouse_name' => $row->warehouse_name ?? '-',
                'amount' => (float) $row->amount,
                'qty' => (float) $row->qty,
                'route_name' => 'sales.show',
            ]);

        $reductions = DB::table('stock_reductions as sr')
            ->leftJoin('warehouses as w', 'sr.warehouse_id', '=', 'w.id')
            ->when($warehouseId !== null, fn ($q) => $q->where('sr.warehouse_id', $warehouseId))
            ->select(
                'sr.id',
                'sr.stock_reduction_date as tx_date',
                'sr.total_products as qty',
                'sr.created_at',
                'w.name as warehouse_name'
            )
            ->orderByDesc('sr.stock_reduction_date')
            ->orderByDesc('sr.id')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'type' => 'reduction',
                'type_label' => 'Penyusutan',
                'date' => Carbon::parse($row->tx_date)->toDateString(),
                'date_label' => Carbon::parse($row->tx_date)->isoFormat('D MMM YYYY'),
                'created_at' => (string) ($row->created_at ?? $row->tx_date),
                'warehouse_name' => $row->warehouse_name ?? '-',
                'amount' => null,
                'qty' => (float) $row->qty,
                'route_name' => 'stock-reduction.show',
            ]);

        return collect()
            ->merge($purchases)
            ->merge($sales)
            ->merge($reductions)
            ->sort(function ($a, $b) {
                $dateCmp = strcmp($b['date'], $a['date']);
                if ($dateCmp !== 0) {
                    return $dateCmp;
                }
                $createdCmp = strcmp($b['created_at'], $a['created_at']);
                if ($createdCmp !== 0) {
                    return $createdCmp;
                }

                return $b['id'] <=> $a['id'];
            })
            ->take(8)
            ->map(function ($item) {
                unset($item['created_at']);

                return $item;
            })
            ->values()
            ->all();
    }
}
