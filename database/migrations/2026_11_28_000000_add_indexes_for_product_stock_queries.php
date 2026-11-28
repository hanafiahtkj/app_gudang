<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('purchase_details', function (Blueprint $table) {
            $table->index(['product_id', 'id'], 'idx_purchase_details_product_id_id');
            $table->index('purchase_id', 'idx_purchase_details_purchase_id');
        });

        Schema::table('sale_details', function (Blueprint $table) {
            $table->index('product_id', 'idx_sale_details_product_id');
            $table->index('sale_id', 'idx_sale_details_sale_id');
        });

        Schema::table('stock_reduction_details', function (Blueprint $table) {
            $table->index('product_id', 'idx_stock_reduction_details_product_id');
            $table->index('stock_reduction_id', 'idx_stock_reduction_details_reduction_id');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->index('warehouse_id', 'idx_purchases_warehouse_id');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->index('warehouse_id', 'idx_sales_warehouse_id');
        });

        Schema::table('stock_reductions', function (Blueprint $table) {
            $table->index('warehouse_id', 'idx_stock_reductions_warehouse_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_details', function (Blueprint $table) {
            $table->dropIndex('idx_purchase_details_product_id_id');
            $table->dropIndex('idx_purchase_details_purchase_id');
        });

        Schema::table('sale_details', function (Blueprint $table) {
            $table->dropIndex('idx_sale_details_product_id');
            $table->dropIndex('idx_sale_details_sale_id');
        });

        Schema::table('stock_reduction_details', function (Blueprint $table) {
            $table->dropIndex('idx_stock_reduction_details_product_id');
            $table->dropIndex('idx_stock_reduction_details_reduction_id');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex('idx_purchases_warehouse_id');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('idx_sales_warehouse_id');
        });

        Schema::table('stock_reductions', function (Blueprint $table) {
            $table->dropIndex('idx_stock_reductions_warehouse_id');
        });
    }
};
