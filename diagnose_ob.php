<?php
/**
 * ZAVERO — Opening Balance Diagnostic Script
 * Run from your Laravel root:
 *   php artisan tinker --execute="require 'diagnose_ob.php';"
 *
 * OR paste directly into tinker:
 *   php artisan tinker
 *   >>> require base_path('diagnose_ob.php');
 *
 * CHANGE THIS: set your plan ID
 */

$planId = 26; // ← CHANGE THIS TO YOUR ACTUAL PLAN ID

$ob = DB::table('plan_opening_balances')
    ->where('plan_id', $planId)
    ->first();

if (! $ob) {
    echo "\n❌  No opening balance record found for plan_id = $planId\n";
    echo "    Check the plan ID and that opening balances were saved.\n\n";
    return;
}

echo "\n========================================================\n";
echo "  Opening Balance Record — plan_id = $planId\n";
echo "========================================================\n\n";

echo "cash_bank   : " . $ob->cash_bank . "\n";
echo "oda_amount  : " . $ob->oda_amount . "\n\n";

// ── Helper: decode and display a JSON field ──────────────────────────
$show = function(string $label, ?string $raw) {
    echo "─────────────────────────────────────────────────────\n";
    echo "FIELD: $label\n";
    echo "RAW  : " . ($raw ?? 'NULL') . "\n";

    if ($raw === null) {
        echo "DECODED: (null — field not set)\n\n";
        return;
    }

    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        echo "DECODED: ❌ JSON PARSE ERROR — " . json_last_error_msg() . "\n\n";
        return;
    }

    echo "DECODED:\n";

    // Show amount
    if (isset($decoded['amount'])) {
        echo "  amount              : " . $decoded['amount'] . "\n";
    }

    // Show settlement_schedule
    if (isset($decoded['settlement_schedule'])) {
        $sched = $decoded['settlement_schedule'];
        if (is_string($sched)) {
            // Double-encoded — THIS IS THE BUG
            echo "  settlement_schedule : ⚠️  DOUBLE-ENCODED STRING — needs json_decode again\n";
            echo "  raw schedule value  : " . $sched . "\n";
            $inner = json_decode($sched, true);
            if (is_array($inner)) {
                echo "  after 2nd decode    : " . count($inner) . " entries\n";
                foreach ($inner as $i => $entry) {
                    echo "    [$i] month_index=" . ($entry['month_index'] ?? '?')
                       . "  amount=" . ($entry['amount'] ?? '?') . "\n";
                }
            }
        } elseif (is_array($sched)) {
            echo "  settlement_schedule : ✅ ARRAY — " . count($sched) . " entries\n";
            foreach ($sched as $i => $entry) {
                echo "    [$i] month_index=" . ($entry['month_index'] ?? '?')
                   . "  amount=" . ($entry['amount'] ?? '?') . "\n";
            }
        } else {
            echo "  settlement_schedule : ❓ UNEXPECTED TYPE — " . gettype($sched) . "\n";
        }
    } else {
        echo "  settlement_schedule : ❌ KEY MISSING — no settlement schedule in this JSON\n";
    }

    echo "\n";
};

$show('accounts_receivable',  $ob->accounts_receivable);
$show('notes_receivable',     $ob->notes_receivable);
$show('accounts_payable',     $ob->accounts_payable);
$show('notes_payable',        $ob->notes_payable);

// ── Also check other fields ──────────────────────────────────────────
$showSimple = function(string $label, ?string $raw) {
    echo "─────────────────────────────────────────────────────\n";
    echo "FIELD: $label\n";
    if ($raw === null) {
        echo "VALUE: NULL\n\n";
        return;
    }
    $decoded = json_decode($raw, true);
    echo "VALUE: " . print_r($decoded, true) . "\n";
};

$showSimple('other_debtors',         $ob->other_debtors);
$showSimple('other_creditors',       $ob->other_creditors);
$showSimple('lt_bank_loans',         $ob->lt_bank_loans);
$showSimple('lease_rent_liabilities',$ob->lease_rent_liabilities);

echo "========================================================\n";
echo "  Diagnostic complete.\n";
echo "  Look for:\n";
echo "  ✅  settlement_schedule is ARRAY with entries\n";
echo "  ⚠️  settlement_schedule is DOUBLE-ENCODED STRING\n";
echo "  ❌  KEY MISSING — schedule was never saved\n";
echo "========================================================\n\n";
