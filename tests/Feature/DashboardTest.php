<?php

namespace Tests\Feature;

use App\Models\Laba;
use App\Models\Nilai;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseDetails;
use App\Models\Sale;
use App\Models\SaleDetails;
use App\Models\StockReduction;
use App\Models\StockReductionDetails;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_dashboard_returns_all_metrics_and_respects_filters(): void
    {
        $now = Carbon::create(2026, 12, 18, 10, 0, 0, 'Asia/Makassar');
        Carbon::setTestNow($now);

        $user = User::factory()->create();

        Nilai::create([
            'persen_pemilik' => 60,
            'persen_karyawan' => 40,
        ]);

        $whA = Warehouse::create(['name' => 'Gudang Utama', 'address' => 'Makassar']);
        $whB = Warehouse::create(['name' => 'Gudang Cabang', 'address' => 'Gowa']);

        $prod1 = Product::create(['name' => 'Pakan Ikan', 'unit' => 'kg', 'min_stock' => 10]);
        $prod2 = Product::create(['name' => 'Obat Kolam', 'unit' => 'botol', 'min_stock' => 3]);
        $prod3 = Product::create(['name' => 'Jaring', 'unit' => 'pcs', 'min_stock' => 2]);

        // Purchase in whA today: prod1 = 20 @ 15000, prod2 = 5 @ 50000
        $p1 = Purchase::create([
            'warehouse_id' => $whA->id,
            'date' => '2026-12-18',
            'total_amount' => 550000,
        ]);
        PurchaseDetails::create([
            'purchase_id' => $p1->id,
            'product_id' => $prod1->id,
            'quantity' => 20,
            'unitcost' => 15000,
            'total' => 300000,
        ]);
        PurchaseDetails::create([
            'purchase_id' => $p1->id,
            'product_id' => $prod2->id,
            'quantity' => 5,
            'unitcost' => 50000,
            'total' => 250000,
        ]);

        // Purchase in whB earlier this month: prod3 = 10 @ 20000
        $p2 = Purchase::create([
            'warehouse_id' => $whB->id,
            'date' => '2026-12-10',
            'total_amount' => 200000,
        ]);
        PurchaseDetails::create([
            'purchase_id' => $p2->id,
            'product_id' => $prod3->id,
            'quantity' => 10,
            'unitcost' => 20000,
            'total' => 200000,
        ]);

        // Sale in whA today: prod1 = 12 @ 15000 = 180000 (stock left for prod1 = 8 <= min_stock 10 -> low)
        $s1 = Sale::create([
            'warehouse_id' => $whA->id,
            'sale_date' => '2026-12-18',
            'total_products' => 12,
            'total' => 180000,
        ]);
        SaleDetails::create([
            'sale_id' => $s1->id,
            'product_id' => $prod1->id,
            'quantity' => 12,
            'unitcost' => 15000,
            'total' => 180000,
        ]);

        // Sale in whA 2 days ago without Laba record -> triggers unrecorded_laba_dates alert
        $s2 = Sale::create([
            'warehouse_id' => $whA->id,
            'sale_date' => '2026-12-16',
            'total_products' => 5,
            'total' => 250000,
        ]);
        SaleDetails::create([
            'sale_id' => $s2->id,
            'product_id' => $prod2->id,
            'quantity' => 5,
            'unitcost' => 50000,
            'total' => 250000,
        ]);
        // prod2 stock is now 0 -> out!

        // Stock reduction in whB today: prod3 = 2 (rusak) -> stock left 8 > 2 (safe)
        $sr1 = StockReduction::create([
            'warehouse_id' => $whB->id,
            'stock_reduction_date' => '2026-12-18',
            'total_products' => 2,
        ]);
        StockReductionDetails::create([
            'stock_reduction_id' => $sr1->id,
            'product_id' => $prod3->id,
            'quantity' => 2,
            'description' => 'Sobek',
        ]);

        // Laba recorded today and last month (for growth comparison)
        Laba::create([
            'tanggal' => '2026-12-18',
            'penjualan' => 1000000,
            'pengeluaran' => 180000,
            'laba' => 820000,
            'persen_pemilik' => 60,
            'persen_karyawan' => 40,
            'laba_pemilik' => 492000,
            'laba_karyawan' => 328000,
        ]);

        Laba::create([
            'tanggal' => '2026-11-15',
            'penjualan' => 500000,
            'pengeluaran' => 100000,
            'laba' => 400000,
            'persen_pemilik' => 60,
            'persen_karyawan' => 40,
            'laba_pemilik' => 240000,
            'laba_karyawan' => 160000,
        ]);

        // 1. Default month view (all warehouses)
        $response = $this->actingAs($user)->get('/dashboard');
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('filters.period', 'month')
            ->where('financial.penjualan', 1000000)
            ->where('financial.pengeluaran', 180000)
            ->where('financial.laba', 820000)
            ->where('financial.laba_pemilik', 492000)
            ->where('financial.laba_karyawan', 328000)
            ->where('financial.penjualan_growth_pct', 100)
            ->where('warehouse_summary.purchase_total', 750000)
            ->where('warehouse_summary.purchase_products_period', 3)
            ->where('warehouse_summary.sale_total', 430000)
            ->where('warehouse_summary.sale_products_period', 2)
            ->where('warehouse_summary.reduction_qty', 2)
            ->where('warehouse_summary.reduction_products_period', 1)
            ->where('warehouse_summary.reduction_loss_estimate', 40000)
            // Asset: prod1 (8 * 15000 = 120000) + prod2 (0) + prod3 (8 * 20000 = 160000) = 280000
            ->where('warehouse_summary.stock_asset_value', 280000)
            ->where('warehouse_summary.stock_health.safe_count', 1)
            ->where('warehouse_summary.stock_health.low_count', 1)
            ->where('warehouse_summary.stock_health.out_count', 1)
            ->has('low_stock_products', 2)
            ->where('low_stock_products.0.name', 'Obat Kolam')
            ->where('low_stock_products.0.status', 'out')
            ->where('low_stock_products.1.name', 'Pakan Ikan')
            ->where('low_stock_products.1.status', 'low')
            ->has('alerts.unrecorded_laba_dates', 1)
            ->where('alerts.unrecorded_laba_dates.0.date', '2026-12-16')
            ->has('cashflow_chart.categories', 18)
            ->where('cashflow_chart.series.pemasukan.17', 550000)
            ->where('cashflow_chart.series.pengeluaran.17', 180000)
            ->has('top_products.fast_moving', 2)
            ->has('top_products.top_reductions', 1)
            ->where('top_products.top_reductions.0.last_reason', 'Sobek')
            ->has('warehouse_breakdown', 2)
            ->has('recent_activities', 5)
            ->where('recent_activities.4.type', 'purchase')
            ->where('recent_activities.4.qty', 10)
        );

        // 2. Filter by warehouse B and period = today
        $whBResponse = $this->actingAs($user)->get("/dashboard?period=today&warehouse_id={$whB->id}");
        $whBResponse->assertOk();
        $whBResponse->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('filters.period', 'today')
            ->where('filters.warehouse_id', $whB->id)
            ->where('warehouse_summary.purchase_total', 0)
            ->where('warehouse_summary.sale_total', 0)
            ->where('warehouse_summary.reduction_qty', 2)
            ->where('warehouse_summary.stock_asset_value', 160000)
            ->where('warehouse_summary.stock_health.total_products', 1)
            ->where('warehouse_summary.stock_health.safe_count', 1)
        );

        // 3. Filter custom month (11/2026)
        $customResponse = $this->actingAs($user)->get('/dashboard?period=custom&month_year=11/2026');
        $customResponse->assertOk();
        $customResponse->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('filters.period', 'custom')
            ->where('filters.month_year', '11/2026')
            ->where('financial.penjualan', 500000)
            ->where('financial.laba', 400000)
        );
    }

    public function test_product_store_and_update_persists_min_stock(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('products.store'), [
                'name' => 'Pelet Lele',
                'unit' => 'sak',
                'min_stock' => 12.5,
                'description' => 'Stok pakan utama',
            ])
            ->assertSessionHasNoErrors();

        $product = Product::where('name', 'Pelet Lele')->firstOrFail();
        $this->assertEquals(12.5, (float) $product->min_stock);

        $this->actingAs($user)
            ->put(route('products.update', $product->id), [
                'name' => 'Pelet Lele Super',
                'unit' => 'sak',
                'min_stock' => 8,
                'description' => 'Updated',
            ])
            ->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame('Pelet Lele Super', $product->name);
        $this->assertEquals(8.0, (float) $product->min_stock);
    }
}
