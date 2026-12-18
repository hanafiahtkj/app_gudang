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
        Schema::table('purchases', function (Blueprint $table) {
            $table->index('date', 'idx_purchases_date');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->index('sale_date', 'idx_sales_sale_date');
        });

        Schema::table('stock_reductions', function (Blueprint $table) {
            $table->index('stock_reduction_date', 'idx_stock_reductions_date');
        });

        Schema::table('laba', function (Blueprint $table) {
            $table->index('tanggal', 'idx_laba_tanggal');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex('idx_purchases_date');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('idx_sales_sale_date');
        });

        Schema::table('stock_reductions', function (Blueprint $table) {
            $table->dropIndex('idx_stock_reductions_date');
        });

        Schema::table('laba', function (Blueprint $table) {
            $table->dropIndex('idx_laba_tanggal');
        });
    }
};
