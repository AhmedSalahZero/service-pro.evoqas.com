<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * New customer slots need a slot number so that "New Customer 1" and
     * "New Customer 2" are stored as distinct rows.
     *
     * Changes:
     *  1. plan_master_forecasts / q1 / q2 / q3  — add new_customer_slot tinyint (default 0 = not a new customer)
     *  2. plan_collection_terms                  — add new_customer_slot tinyint
     *  3. plan_customer_direct_expenses          — make customer_id nullable + add new_customer_slot tinyint
     */
    public function up(): void
    {
        // ── Forecast tables ──────────────────────────────────────────
        foreach (['plan_master_forecasts', 'plan_q1_forecasts', 'plan_q2_forecasts', 'plan_q3_forecasts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->unsignedTinyInteger('new_customer_slot')->default(0)->after('is_new_customer');
            });
        }

        // ── Collection terms ─────────────────────────────────────────
        Schema::table('plan_collection_terms', function (Blueprint $table) {
            $table->unsignedTinyInteger('new_customer_slot')->default(0)->after('is_new_customer');
        });

        // ── Direct expenses — customer_id nullable + slot ────────────
        Schema::table('plan_customer_direct_expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable()->change();
            $table->unsignedTinyInteger('new_customer_slot')->default(0)->after('customer_id');
        });
    }

    public function down(): void
    {
        foreach (['plan_master_forecasts', 'plan_q1_forecasts', 'plan_q2_forecasts', 'plan_q3_forecasts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('new_customer_slot');
            });
        }

        Schema::table('plan_collection_terms', function (Blueprint $table) {
            $table->dropColumn('new_customer_slot');
        });

        Schema::table('plan_customer_direct_expenses', function (Blueprint $table) {
            $table->dropColumn('new_customer_slot');
            $table->unsignedBigInteger('customer_id')->nullable(false)->change();
        });
    }
};