<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fixed Assets loans now run on the Loan Calculator engine, which supports monthly, quarterly and
 * semi-annual installments.
 *  - plan_fixed_asset_rows.installment_interval : monthly | quarterly | semi_annual
 *  - plan_fixed_asset_calculations.loan_interest_accrued : the 12 monthly interest EXPENSE amounts (P&L).
 *    loan_interest_m1..12 keeps meaning interest PAID in cash. They differ for quarterly / semi-annual loans.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('plan_fixed_asset_rows', 'installment_interval')) {
            Schema::table('plan_fixed_asset_rows', function (Blueprint $table) {
                $table->string('installment_interval', 15)->default('monthly');
            });
        }
        if (! Schema::hasColumn('plan_fixed_asset_calculations', 'loan_interest_accrued')) {
            Schema::table('plan_fixed_asset_calculations', function (Blueprint $table) {
                $table->json('loan_interest_accrued')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('plan_fixed_asset_calculations', 'loan_interest_accrued')) {
            Schema::table('plan_fixed_asset_calculations', fn (Blueprint $t) => $t->dropColumn('loan_interest_accrued'));
        }
        if (Schema::hasColumn('plan_fixed_asset_rows', 'installment_interval')) {
            Schema::table('plan_fixed_asset_rows', fn (Blueprint $t) => $t->dropColumn('installment_interval'));
        }
    }
};
