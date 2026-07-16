<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // ─────────────────────────────────────────────────────────────────────────
    // FIX 1 — plan_collection_terms.term_type
    //
    //   Problem : 'cash' was never added to the enum.
    //             The controller saves 'cash' as the default preset,
    //             MySQL rejects it → "Data truncated for column 'term_type'"
    //
    //   Fix     : Add 'cash' to the enum and make it the DEFAULT.
    //             Old default was 'monthly' — changing to 'cash' matches
    //             the controller fallback: $terms['preset'] ?? 'cash'
    //
    // FIX 2 — plan_*_forecasts: uc_contract_amount, renewal_duration_months,
    //                            renewal_increase_pct
    //
    //   Problem : These columns are NOT NULL (with a DEFAULT), but Eloquent's
    //             updateOrCreate() passes an explicit NULL in the $fill array
    //             for the contract type that does not use them:
    //               - retainer     → uc_contract_amount explicitly set to null
    //               - upon_completion → renewal_duration_months / renewal_increase_pct
    //                                  explicitly set to null
    //             An explicit NULL beats the column DEFAULT in MySQL and is
    //             rejected by the NOT NULL constraint →
    //             "Column 'uc_contract_amount' cannot be null"
    //
    //   Fix     : Make all three columns nullable on all 4 forecast tables.
    //             They are contract-type-specific — null is a valid state.
    //
    //   Tables  : plan_master_forecasts · plan_q1_forecasts ·
    //             plan_q2_forecasts    · plan_q3_forecasts
    // ─────────────────────────────────────────────────────────────────────────

    private array $forecastTables = [
        'plan_master_forecasts',
        'plan_q1_forecasts',
        'plan_q2_forecasts',
        'plan_q3_forecasts',
    ];

    public function up(): void
    {
        // ── FIX 1 ────────────────────────────────────────────────────────────
        DB::statement("
            ALTER TABLE plan_collection_terms
            MODIFY COLUMN term_type
                ENUM('cash','monthly','quarterly','semi_annually','annually','custom')
                NOT NULL DEFAULT 'cash'
        ");

        // ── FIX 2 ────────────────────────────────────────────────────────────
        foreach ($this->forecastTables as $table) {
            // uc_contract_amount — only set for upon_completion contracts
            DB::statement("
                ALTER TABLE `{$table}`
                MODIFY COLUMN `uc_contract_amount`
                    DECIMAL(15,2) NULL DEFAULT NULL
            ");

            // renewal_duration_months — only set for retainer contracts
            DB::statement("
                ALTER TABLE `{$table}`
                MODIFY COLUMN `renewal_duration_months`
                    SMALLINT NULL DEFAULT NULL
            ");

            // renewal_increase_pct — only set for retainer contracts
            DB::statement("
                ALTER TABLE `{$table}`
                MODIFY COLUMN `renewal_increase_pct`
                    DECIMAL(6,2) NULL DEFAULT NULL
            ");
        }
    }

    public function down(): void
    {
        // ── Revert FIX 1 ─────────────────────────────────────────────────────
        // Rows with term_type = 'cash' must be updated before removing the value
        DB::statement("
            UPDATE plan_collection_terms
            SET term_type = 'monthly'
            WHERE term_type = 'cash'
        ");

        DB::statement("
            ALTER TABLE plan_collection_terms
            MODIFY COLUMN term_type
                ENUM('monthly','quarterly','semi_annually','annually','custom')
                NOT NULL DEFAULT 'monthly'
        ");

        // ── Revert FIX 2 ─────────────────────────────────────────────────────
        // Restore NOT NULL with the original defaults.
        // Any existing NULLs are coerced to the default value first.
        foreach ($this->forecastTables as $table) {
            DB::statement("UPDATE `{$table}` SET `uc_contract_amount`      = 0    WHERE `uc_contract_amount`      IS NULL");
            DB::statement("UPDATE `{$table}` SET `renewal_duration_months` = 12   WHERE `renewal_duration_months` IS NULL");
            DB::statement("UPDATE `{$table}` SET `renewal_increase_pct`    = 0.00 WHERE `renewal_increase_pct`    IS NULL");

            DB::statement("
                ALTER TABLE `{$table}`
                MODIFY COLUMN `uc_contract_amount`
                    DECIMAL(15,2) NOT NULL DEFAULT '0.00'
            ");
            DB::statement("
                ALTER TABLE `{$table}`
                MODIFY COLUMN `renewal_duration_months`
                    SMALLINT NOT NULL DEFAULT '12'
            ");
            DB::statement("
                ALTER TABLE `{$table}`
                MODIFY COLUMN `renewal_increase_pct`
                    DECIMAL(6,2) NOT NULL DEFAULT '0.00'
            ");
        }
    }
};