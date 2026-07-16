<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add contract base projection columns to all 4 forecast tables.
 *
 * New columns (nullable — existing delivery-base rows are unaffected):
 *
 *   projection_mode             string   'delivery' (default) | 'contract'
 *   contract_counts             json     12 monthly contract counts
 *   contract_values             json     12 monthly contract values (per signing month)
 *   contract_execution_duration integer  number of execution months per contract
 *   contract_execution_rates    json     {signingMonthIndex: [rate0, rate1, ...]}
 *
 * Tables updated:
 *   plan_master_forecasts
 *   plan_q1_forecasts
 *   plan_q2_forecasts
 *   plan_q3_forecasts
 */
return new class extends Migration
{
    private array $tables = [
        'plan_master_forecasts',
        'plan_q1_forecasts',
        'plan_q2_forecasts',
        'plan_q3_forecasts',
    ];

    // ─────────────────────────────────────────────────────────────────
    //  UP
    // ─────────────────────────────────────────────────────────────────
    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $t) {
                // projection_mode — placed after unit_price_values for logical grouping
                $t->string('projection_mode', 20)
                  ->default('delivery')
                  ->nullable()
                  ->after('unit_price_values')
                  ->comment('delivery | contract');

                $t->json('contract_counts')
                  ->nullable()
                  ->after('projection_mode')
                  ->comment('12-element JSON array — contract count per signing month');

                $t->json('contract_values')
                  ->nullable()
                  ->after('contract_counts')
                  ->comment('12-element JSON array — contract value per signing month');

                $t->unsignedSmallInteger('contract_execution_duration')
                  ->nullable()
                  ->after('contract_values')
                  ->comment('Number of months each contract executes over');

                $t->json('contract_execution_rates')
                  ->nullable()
                  ->after('contract_execution_duration')
                  ->comment('Object keyed by signing month index; each value is array of execution rate %');
            });
        }
    }

    // ─────────────────────────────────────────────────────────────────
    //  DOWN
    // ─────────────────────────────────────────────────────────────────
    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn([
                    'projection_mode',
                    'contract_counts',
                    'contract_values',
                    'contract_execution_duration',
                    'contract_execution_rates',
                ]);
            });
        }
    }
};