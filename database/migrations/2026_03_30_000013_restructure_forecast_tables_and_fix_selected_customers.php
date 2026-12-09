<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restructure forecast tables from one-row-per-month design
 * to a single-row-per-entity design with month1–month12 columns.
 *
 * Old design: one row per (plan_id, customer_id, service_item_id, month)
 * New design: one row per (plan_id, customer_id, service_item_id)
 *             with columns month1–month12 for quantity and unit_price
 *
 * Also adds is_new_customer to plan_selected_customers (missing column).
 */
return new class extends Migration
{
    private array $forecastTables = [
        'plan_master_forecasts',
        'plan_q1_forecasts',
        'plan_q2_forecasts',
        'plan_q3_forecasts',
    ];

    public function up(): void
    {
        // ── 1. Restructure all 4 forecast tables ─────────────────────
        foreach ($this->forecastTables as $tableName) {
            // Drop the old month column (no longer needed — month is now encoded
            // in month1–month12 columns on a single row per entity)
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('month');
                $table->dropColumn('quantity');
                $table->dropColumn('unit_price');
            });

            // Add 12-column month grid for quantity and unit_price
            Schema::table($tableName, function (Blueprint $table) {
                for ($m = 1; $m <= 12; $m++) {
                    $table->decimal("month{$m}", 15, 4)->default(0)->after('is_new_customer');
                }
                // unit_price is now a single retainer reference price (monthly amount)
                // kept as a scalar — already added in the contract fields migration above
                // quantity is now spread across month1–month12
            });
        }

        // ── 2. Add is_new_customer to plan_selected_customers ────────
        Schema::table('plan_selected_customers', function (Blueprint $table) {
            $table->boolean('is_new_customer')->default(false)->after('sort_order');

            // customer_id must allow NULL for new-customer rows
            $table->unsignedBigInteger('customer_id')->nullable()->change();
            $table->unsignedBigInteger('service_item_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // ── 1. Restore old month-row design ──────────────────────────
        foreach ($this->forecastTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                // Drop the 12 month columns
                $cols = [];
                for ($m = 1; $m <= 12; $m++) {
                    $cols[] = "month{$m}";
                }
                $table->dropColumn($cols);

                // Restore original columns
                $table->tinyInteger('month')->unsigned()->after('is_new_customer');
                $table->decimal('quantity', 15, 4)->default(0)->after('month');
                $table->decimal('unit_price', 15, 4)->default(0)->after('quantity');
            });
        }

        // ── 2. Restore plan_selected_customers ───────────────────────
        Schema::table('plan_selected_customers', function (Blueprint $table) {
            $table->dropColumn('is_new_customer');
            $table->unsignedBigInteger('customer_id')->nullable(false)->change();
            $table->unsignedBigInteger('service_item_id')->nullable(false)->change();
        });
    }
};