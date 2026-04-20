<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds unit_price_values (JSON, 12-element array of per-month unit prices)
 * to all 4 forecast tables.
 *
 * WHY JSON instead of a single decimal:
 *   By-service projections allow the unit price to vary month-to-month
 *   (e.g. a price increase in July). Storing a 12-element array mirrors the
 *   existing quantity_values pattern and lets Revenue = qty[m] × price[m].
 *
 * The old approach tried to add a single `unit_price` column, which was
 * never migrated. This replaces that plan entirely — no `unit_price` column
 * is needed; the array handles every case.
 */
return new class extends Migration
{
    private array $tables = [
        'plan_master_forecasts',
        'plan_q1_forecasts',
        'plan_q2_forecasts',
        'plan_q3_forecasts',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                // 12-element JSON array of per-month unit prices (by_service mode only)
                // Placed after quantity_values for logical grouping
                $table->json('unit_price_values')->nullable()->after('quantity_values');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('unit_price_values');
            });
        }
    }
};