<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
                // Contract type — determines which set of fields applies
                $table->enum('contract_type', ['retainer', 'upon_completion'])
                      ->default('retainer')
                      ->after('is_new_customer');

                // ── Retainer fields ──────────────────────────────────────
                $table->date('retainer_start_date')->nullable()->after('contract_type');
                $table->date('retainer_end_date')->nullable()->after('retainer_start_date');
                $table->decimal('withholding_pct', 6, 2)->default(0)->after('retainer_end_date');
                $table->boolean('to_be_renewed')->default(false)->after('withholding_pct');
                $table->smallInteger('renewal_duration_months')->default(12)->after('to_be_renewed');
                $table->decimal('renewal_increase_pct', 6, 2)->default(0)->after('renewal_duration_months');

                // ── Upon Completion fields ───────────────────────────────
                $table->date('uc_start_date')->nullable()->after('renewal_increase_pct');
                $table->decimal('uc_contract_amount', 15, 2)->default(0)->after('uc_start_date');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn([
                    'contract_type',
                    'retainer_start_date',
                    'retainer_end_date',
                    'withholding_pct',
                    'to_be_renewed',
                    'renewal_duration_months',
                    'renewal_increase_pct',
                    'uc_start_date',
                    'uc_contract_amount',
                ]);
            });
        }
    }
};