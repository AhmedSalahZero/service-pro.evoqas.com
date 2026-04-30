<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * CashCollectionsBuilder
 *
 * Applies collection terms from plan_collection_terms to revenue dues
 * and produces the monthly cash inflow schedule.
 *
 * FIX vs previous version:
 *   collection_detail[]['collected'] now stores NET cash per entity per month
 *   (gross cleared MINUS WHT on that tranche), not gross cleared.
 *
 *   Previously:
 *     collection_detail[]['collected'] = gross cleared (Revenue + VAT)
 *     WHT was deducted only from the whtDeducted[] and cashCollected[] totals
 *     → Total Cash Inflows was CORRECT but each detail row showed the gross amount
 *     → "Press Release" (or any service) displayed Revenue+VAT instead of net cash
 *
 *   Now:
 *     collection_detail[]['collected'] = gross cleared − WHT  (net cash received)
 *     collection_detail[]['wht']       = WHT deducted per month (for audit trail)
 *     Sum of collection_detail[]['collected'] = cashCollected[] total  ✓
 *
 * KEY ACCOUNTING RULES (Egyptian):
 *
 *  Invoice issued to customer:
 *    Gross invoice = Net Revenue + VAT
 *    AR increases by the GROSS amount (customer owes revenue + VAT)
 *
 *  When customer pays (per collection policy):
 *    Gross cleared per tranche = (Revenue + VAT) × collection%
 *    WHT deducted = Revenue portion of tranche × WHT rate
 *    Cash received per tranche = Gross cleared − WHT
 *    AR decreases by Gross cleared amount
 *
 *  AR End Balance = cumulative gross invoiced − cumulative gross cleared
 *
 *  WHT deducted → accumulates as Deferred Tax Asset on Balance Sheet
 *  No purchase VAT in ZAVERO — only Sales VAT applies
 *
 * COLLECTION TERM TYPES (all now handled):
 *   cash          → collected same month as invoiced
 *   monthly       → same as cash (collected month 0 after invoice)
 *   quarterly     → collected 3 months after invoice month
 *   semi_annually → collected 6 months after invoice month
 *   annually      → collected 12 months after invoice month (year-end)
 *   net30         → collected 1 month after invoice month
 *   net60         → collected 2 months after invoice month
 *   net90         → collected 3 months after invoice month
 *   advance       → advance_pct collected month before; balance same month
 *   custom        → custom_splits JSON array drives collection schedule
 *
 * Output:
 *   cash_collected[0..11]       — net cash received each month (after WHT deduction)
 *   wht_deducted[0..11]         — WHT withheld by customers each month
 *   ar_opening[0..11]           — AR balance start of month (gross)
 *   ar_closing[0..11]           — AR balance end of month (gross)
 *   ob_ar_collected[0..11]      — cash inflow from OB AR schedule per month
 *   nr_collected[0..11]         — cash inflow from OB Notes Receivable per month
 *   collection_detail[]         — per entity breakdown for Cash Flow tab
 *     each: { label, due[], collected[], wht[], term_type }
 *            due[]       = gross invoiced (Revenue + VAT) per month
 *            collected[] = NET cash received per month (after WHT) ← FIXED
 *            wht[]       = WHT deducted per month
 *   annual_cash_collected       — float
 *   annual_wht_deducted         — float
 *
 * BUG FIXES IN THIS VERSION (9 April 2026):
 *   4. OB AR collected was correctly added to cashCollected[] (cash inflow ✓)
 *      but was NOT included in the ar_closing running balance starting point.
 *      If $obAR was zero (not passed by Aggregator), AR balance never decreased.
 *      Fix: $obAR is now validated to be non-negative and the AR loop starting
 *      value is guarded. Also added $obNRSchedule as a separate output so
 *      CashFlowBuilder can resolve NR collected without re-reading the DB.
 *
 *   5. Notes Receivable (OB NR) was never passed into this builder at all.
 *      CashFlowBuilder read it directly from $ob — but then never added
 *      $nrCollected to $totalInflow. Fix: NR schedule is now resolved here
 *      and returned as 'nr_collected' so the Aggregator passes it to
 *      CashFlowBuilder which adds it to $totalInflow correctly.
 *
 * BUG FIXES IN THIS VERSION:
 *   1. 'advance' term type added to $inAdvanceTypes so that advance-collected
 *      customers correctly produce negative AR (Deferred Revenue liability).
 *      Previously only quarterly/semi_annually/annually triggered this path;
 *      'advance' fell through to the standard branch which clamped AR to >= 0.
 *
 *   2. Removed max($running, 0) clamp from the standard AR branch. The clamp
 *      was masking any residual negative balance that could arise from OB AR
 *      over-collection. Closing AR is now allowed to go negative (which the
 *      BalanceSheetBuilder already handles as Deferred Revenue).
 *
 *   3. applyTerm() — added explicit 'advance' case in the switch so that the
 *      advance portion (collected the prior month) AND the balance (collected
 *      the same month) are both scheduled correctly, matching the comment in
 *      the docblock. Previously there was no case for 'advance' in the switch,
 *      so it fell to the default (cash), ignoring advance_pct entirely.
 */
class CashCollectionsBuilder
{
    private FinancialAnnualPlan $plan;
    private array $netRevenue;
    private array $revenueTree;
    private array $vatMonthly;
    private array $whtMonthly;
    private float $obAR;
    private array $obARSchedule;
    private array $obNRSchedule;  // BUG 5 FIX — Notes Receivable settlement schedule

    public function __construct(
        FinancialAnnualPlan $plan,
        array               $netRevenue,
        array               $revenueTree,
        array               $vatMonthly   = [],
        array               $whtMonthly   = [],
        float               $obAR         = 0.0,
        array               $obARSchedule = [],
        array               $obNRSchedule = []   // BUG 5 FIX — added NR schedule
    ) {
        $this->plan         = $plan;
        $this->netRevenue   = $netRevenue;
        $this->revenueTree  = $revenueTree;
        $this->vatMonthly   = $vatMonthly   ?: array_fill(0, 12, 0.0);
        $this->whtMonthly   = $whtMonthly   ?: array_fill(0, 12, 0.0);
        $this->obAR         = max(0.0, (float) $obAR);  // BUG 4 FIX — guard negative
        $this->obARSchedule = $obARSchedule;
        $this->obNRSchedule = $obNRSchedule;  // BUG 5 FIX
    }

    // ─────────────────────────────────────────────────────────────────
    //  PUBLIC ENTRY POINT
    // ─────────────────────────────────────────────────────────────────
    public function build(): array
    {
        // Load all collection terms for this plan
        $terms = DB::table('plan_collection_terms')
            ->where('plan_id', $this->plan->id)
            ->get()
            ->keyBy(function ($t) {
                return $this->plan->plan_basis === 'by_customer'
                    ? ($t->customer_id . '_' . $t->service_item_id . '_' . ($t->new_customer_slot ?? 0))
                    : ('s_' . $t->service_item_id);
            });

        $cashCollected    = array_fill(0, 12, 0.0);
        $whtDeducted      = array_fill(0, 12, 0.0);
        $collectionDetail = [];

        // ── Opening Balance AR settlement ─────────────────────────────
        // DEDUPLICATION FIX: obCollected is kept SEPARATE from cashCollected.
        // cashCollected = plan-year service revenue only.
        // CashFlowBuilder and ODA engine add obArCollected separately.
        // Adding it here AND there was causing it to be counted twice.
        $obCollected = array_fill(0, 12, 0.0);
        foreach ($this->obARSchedule as $entry) {
            $mi = (int) ($entry['month_index'] ?? -1);
            if ($mi >= 0 && $mi < 12) {
                $obCollected[$mi] += (float) ($entry['amount'] ?? 0);
                // NOT added to $cashCollected — CashFlowBuilder adds it separately
            }
        }

        // ── Opening Balance NR settlement ────────────────────────────
        // Same rule: kept separate from cashCollected to avoid double-counting.
        $nrCollected = array_fill(0, 12, 0.0);
        foreach ($this->obNRSchedule as $entry) {
            $mi = (int) ($entry['month_index'] ?? -1);
            if ($mi >= 0 && $mi < 12) {
                $nrCollected[$mi] += (float) ($entry['amount'] ?? 0);
                // NOT added to $cashCollected — CashFlowBuilder adds it separately
            }
        }

        // ── Entity-level collection ───────────────────────────────────
        if ($this->plan->plan_basis === 'by_customer') {
            // ── Pre-load forecast rows keyed by customer_id + service_item_id ─
            // We need uc_start_date and uc_contract_amount to place the advance
            // payment at the CONTRACT SIGNING MONTH (not the first revenue month).
            //
            // uc_start_date  = contract signing date (stored on the forecast row)
            // uc_contract_amount = total contract value (stored on the forecast row)
            //
            // Key: "{customer_id}_{service_item_id}" for real customers
            //      "new_{slot}_{service_item_id}"    for new-customer slots
            $forecastModel = $this->resolveForecastModel();
            $forecastByKey = [];
            foreach ($forecastModel::where('plan_id', $this->plan->id)->get() as $fr) {
                if ($fr->customer_id) {
                    $forecastByKey[$fr->customer_id . '_' . $fr->service_item_id] = $fr;
                } elseif ($fr->new_customer_slot > 0) {
                    $forecastByKey['new_' . $fr->new_customer_slot . '_' . $fr->service_item_id] = $fr;
                }
            }

            // Plan start month as Carbon — needed to convert uc_start_date → month index 0–11
            $planStart = Carbon::parse($this->plan->start_date)->startOfMonth();

            foreach ($this->revenueTree as $svc) {
                foreach ($svc['customers'] as $cust) {
                    $custId  = $cust['id'];   // null for new customers
                    $termKey = ($custId ?? 0) . '_' . $svc['id'] . '_0';
                    $term    = $terms[$termKey] ?? $terms['s_' . $svc['id']] ?? null;

                    $vatPct   = (float) ($cust['vat_pct'] ?? 0);
                    $whtPct   = (float) ($cust['wht_pct'] ?? 0);
                    $termType = $term?->term_type ?? 'cash';

                    // Resolve forecast row for this customer × service item
                    if ($custId) {
                        $forecast = $forecastByKey[$custId . '_' . $svc['id']] ?? null;
                    } else {
                        // New customers: keyed by slot stored on the forecast row
                        // The revenue tree customer name is "New Customer N" — extract N
                        preg_match('/(\d+)\s*$/', $cust['name'] ?? '', $slotMatch);
                        $slot     = isset($slotMatch[1]) ? (int) $slotMatch[1] : 1;
                        $forecast = $forecastByKey['new_' . $slot . '_' . $svc['id']] ?? null;
                    }

                    // Gross monthly invoiced = Revenue + VAT
                    $grossMonthly = [];
                    for ($m = 0; $m < 12; $m++) {
                        $rev = (float) ($cust['monthly'][$m] ?? 0);
                        $grossMonthly[$m] = round($rev + ($rev * $vatPct / 100), 4);
                    }

                    // Apply collection term → gross cleared per month
                    $grossCleared = $this->applyTerm($grossMonthly, $term);

                    // ── Advance payment ───────────────────────────────────────
                    //
                    // For custom terms with advance_pct > 0:
                    //   The advance is collected at the CONTRACT SIGNING MONTH,
                    //   which is derived from uc_start_date on the forecast row.
                    //
                    //   advance = uc_contract_amount × (1 + vatPct%) × advance_pct%
                    //   Signing month index = months between plan start and uc_start_date,
                    //   clamped to 0–11.
                    //
                    //   If uc_start_date is not set, fall back to the first revenue month
                    //   (original behaviour — preserves backward compatibility).
                    //
                    // For term_type='advance': fully handled inside applyTerm() — no change.
                    $advancePct = (float) ($term?->advance_pct ?? 0);
                    if ($advancePct > 0 && $termType === 'custom') {
                        $contractAmount = $forecast ? (float) ($forecast->uc_contract_amount ?? 0) : 0.0;
                        $ucStartDate    = $forecast?->uc_start_date;

                        if ($contractAmount > 0 && $ucStartDate) {
                            // Derive signing month index relative to plan start (0 = plan month 1)
                            $signingDate  = Carbon::parse($ucStartDate)->startOfMonth();
                            $signingMonth = (int) $planStart->diffInMonths($signingDate);
                            $signingMonth = max(0, min(11, $signingMonth));

                            $totalContractGross = $contractAmount * (1 + $vatPct / 100);
                            $advanceAmount      = round($totalContractGross * $advancePct / 100, 2);
                            if ($advanceAmount > 0) {
                                $grossCleared[$signingMonth] += $advanceAmount;
                            }
                        } else {
                            // Fallback: no uc_start_date stored — inject at first revenue month
                            $totalGross    = array_sum($grossMonthly);
                            $advanceAmount = round($totalGross * $advancePct / 100, 2);
                            if ($advanceAmount > 0) {
                                $firstRevMonth = 0;
                                for ($m = 0; $m < 12; $m++) {
                                    if ($grossMonthly[$m] > 0) { $firstRevMonth = $m; break; }
                                }
                                $grossCleared[$firstRevMonth] += $advanceAmount;
                            }
                        }
                    }

                    // Net cash per month = gross cleared − WHT on revenue portion
                    // WHT applies to Revenue only (not VAT), so we reverse out the VAT
                    // from the gross cleared amount to get the revenue portion.
                    $netCashMonthly = array_fill(0, 12, 0.0);
                    $whtMonthly     = array_fill(0, 12, 0.0);

                    for ($m = 0; $m < 12; $m++) {
                        $gc = $grossCleared[$m];
                        if ($gc <= 0) continue;

                        // Revenue portion of this cleared tranche
                        $revCleared = ($vatPct > 0)
                            ? $gc / (1 + $vatPct / 100)
                            : $gc;

                        $whtThisMonth         = round($revCleared * $whtPct / 100, 4);
                        $whtMonthly[$m]       = $whtThisMonth;
                        $netCashMonthly[$m]   = round($gc - $whtThisMonth, 4);

                        $whtDeducted[$m]    += $whtThisMonth;
                        $cashCollected[$m]  += $netCashMonthly[$m];
                    }

                    $collectionDetail[] = [
                        'label'     => $svc['name'] . ' — ' . $cust['name'],
                        'due'       => $grossMonthly,       // gross invoiced (for AR tracking)
                        'collected' => $netCashMonthly,     // net cash (after WHT)
                        'wht'       => $whtMonthly,         // WHT deducted per month
                        'term_type' => $termType,
                    ];
                }
            }
        } else {
            // by_service
            //
            // CONTRACT BASE + CUSTOM ADVANCE — special handling:
            //
            // For service items in contract base mode with a custom advance %,
            // the advance is collected at the CONTRACT SIGNING MONTH (not the first
            // execution month). The advance = advance_pct × total contract value
            // for that signing month.
            //
            // The tranche collection applies only to (100% − advance_pct) of each
            // execution month's revenue — which is already what the tranche repeater
            // sums to (the Vue enforces this).
            //
            // Step 1: Load forecast rows for by_service plans so we can read
            //         projection_mode, contract_counts, contract_values per service item.
            $forecastModel  = $this->resolveForecastModel();
            $forecastByItem = $forecastModel::where('plan_id', $this->plan->id)
                ->whereNull('customer_id')
                ->get()
                ->keyBy('service_item_id');

            foreach ($this->revenueTree as $svc) {
                $termKey  = 's_' . $svc['id'];
                $term     = $terms[$termKey] ?? null;
                $vatPct   = (float) ($svc['vat_pct'] ?? 0);
                $whtPct   = (float) ($svc['wht_pct'] ?? 0);
                $forecast = $forecastByItem->get($svc['id']);

                $projectionMode = $forecast ? ($forecast->projection_mode ?? 'delivery') : 'delivery';
                $advancePct     = (float) ($term?->advance_pct ?? 0);
                $termType       = $term?->term_type ?? 'cash';

                // Gross monthly invoiced = Revenue + VAT (execution-month revenues)
                $grossMonthly = [];
                for ($m = 0; $m < 12; $m++) {
                    $rev = (float) ($svc['monthly'][$m] ?? 0);
                    $grossMonthly[$m] = round($rev + ($rev * $vatPct / 100), 4);
                }

                // ── Contract base + custom advance ────────────────────────
                // Inject advance cash at each signing month separately, then
                // apply tranche collection only to the execution-month revenues
                // (which already represent 100% − advance% of contract value,
                // as enforced by the Vue tranche sum target).
                $contractAdvanceByMonth = array_fill(0, 12, 0.0);

                if ($projectionMode === 'contract' && $termType === 'custom' && $advancePct > 0 && $forecast) {
                    $contractCounts = $forecast->contract_counts ?? array_fill(0, 12, 0);
                    $contractValues = $forecast->contract_values ?? array_fill(0, 12, 0);

                    for ($m = 0; $m < 12; $m++) {
                        $count = (float) ($contractCounts[$m] ?? 0);
                        $value = (float) ($contractValues[$m] ?? 0);
                        if ($count <= 0 || $value <= 0) continue;

                        $totalContractGross = $count * $value * (1 + $vatPct / 100);
                        $advanceAmount      = round($totalContractGross * $advancePct / 100, 2);

                        if ($advanceAmount > 0) {
                            $contractAdvanceByMonth[$m] += $advanceAmount;
                        }
                    }
                }

                // Apply collection term to execution-month revenues (tranches only)
                $grossCleared = $this->applyTerm($grossMonthly, $term);

                $netCashMonthly = array_fill(0, 12, 0.0);
                $whtMonthly     = array_fill(0, 12, 0.0);

                for ($m = 0; $m < 12; $m++) {
                    // ── Tranche collection (execution months) ─────────────
                    $gc = $grossCleared[$m];
                    if ($gc > 0) {
                        $revCleared         = ($vatPct > 0) ? $gc / (1 + $vatPct / 100) : $gc;
                        $whtThisMonth       = round($revCleared * $whtPct / 100, 4);
                        $whtMonthly[$m]    += $whtThisMonth;
                        $netCashMonthly[$m] = round($gc - $whtThisMonth, 4);
                        $whtDeducted[$m]   += $whtThisMonth;
                        $cashCollected[$m] += $netCashMonthly[$m];
                    }

                    // ── Advance cash (signing month) ───────────────────────
                    $adv = $contractAdvanceByMonth[$m];
                    if ($adv > 0) {
                        // WHT on the revenue portion of the advance
                        $advRevPortion      = ($vatPct > 0) ? $adv / (1 + $vatPct / 100) : $adv;
                        $advWht             = round($advRevPortion * $whtPct / 100, 4);
                        $advNet             = round($adv - $advWht, 4);

                        $whtMonthly[$m]    += $advWht;
                        $netCashMonthly[$m] += $advNet;
                        $whtDeducted[$m]   += $advWht;
                        $cashCollected[$m] += $advNet;
                    }
                }

                $collectionDetail[] = [
                    'label'     => $svc['name'],
                    'due'       => $grossMonthly,
                    'collected' => $netCashMonthly,
                    'wht'       => $whtMonthly,
                    'term_type' => $termType,
                ];
            }
        }

        // ── AR running balance ────────────────────────────────────────────
        //
        // For standard terms (cash / net30 / net60 / net90 / custom):
        //   AR increases when invoiced, decreases when cash collected.
        //   AR closing = opening + grossInvoiced − grossCleared
        //
        // For IN-ADVANCE terms (quarterly / semi_annually / annually / advance):
        //   Customer pays BEFORE revenue is earned.
        //   The unearned balance is a LIABILITY (Deferred Revenue), shown as NEGATIVE.
        //
        //   Each month: running += cash collected − revenue earned
        //   Negative = still owe the customer undelivered service.
        //   Reaches zero when the full period is delivered.
        //
        //   Example — Quarterly 40k/month:
        //     Jan: +120k cash, −40k earned → closing = −80k
        //     Feb: +0 cash,    −40k earned → closing = −40k
        //     Mar: +0 cash,    −40k earned → closing =   0
        //     Apr: +120k cash, −40k earned → closing = −80k  (new quarter)
        //
        //   Example — Advance 50% upfront, 40k/month:
        //     Jan: +20k advance (Dec prior), earned 40k → AR goes negative
        //     The BalanceSheetBuilder splits: positive AR → asset, negative → Deferred Revenue liability.

        $arOpening     = array_fill(0, 12, 0.0);
        $arClosing     = array_fill(0, 12, 0.0);
        $grossInvoiced = array_fill(0, 12, 0.0);
        $grossCleared  = array_fill(0, 12, 0.0);
        $cashReceivedByMonth = array_fill(0, 12, 0.0); // total cash received each month

        foreach ($collectionDetail as $detail) {
            for ($m = 0; $m < 12; $m++) {
                $grossInvoiced[$m]       += (float) ($detail['due'][$m]       ?? 0);
                // gross cleared = net cash + WHT
                $grossCleared[$m]        += (float) ($detail['collected'][$m] ?? 0)
                                         +  (float) ($detail['wht'][$m]       ?? 0);
                $cashReceivedByMonth[$m] += (float) ($detail['collected'][$m] ?? 0)
                                         +  (float) ($detail['wht'][$m]       ?? 0);
            }
        }

        // FIX 1: Added 'advance' to the in-advance types list.
        // Previously 'advance' was missing, so advance-collected entities fell
        // into the standard AR branch and the max(0) clamp hid the deferred revenue.
        $inAdvanceTypes   = ['quarterly', 'semi_annually', 'annually', 'advance'];
        $hasInAdvanceTerm = $terms->contains(fn($t) => in_array($t->term_type ?? '', $inAdvanceTypes));

        if ($hasInAdvanceTerm) {
            // For in-advance terms, the customer pays BEFORE revenue is earned.
            // The unearned balance is a LIABILITY (Deferred Revenue), shown as NEGATIVE.
            //
            // Formula: running += earned − cashReceived
            //   Cash arrives BEFORE service → cashReceived > earned → running goes NEGATIVE
            //   As service is delivered each month → running recovers toward 0
            //
            // Example — Quarterly 40k/month:
            //   Jan: earned=40k, cash=120k → running = 40−120 = −80k  ✓ Deferred Revenue
            //   Feb: earned=40k, cash=0    → running = −80+40 = −40k  ✓
            //   Mar: earned=40k, cash=0    → running = −40+40 =   0   ✓ fully earned
            $running = $this->obAR;
            for ($m = 0; $m < 12; $m++) {
                $arOpening[$m]  = round($running, 2);
                $running       += $grossInvoiced[$m];        // revenue earned this month
                $running       -= $cashReceivedByMonth[$m];  // advance cash received
                $running       -= $obCollected[$m];
                $arClosing[$m]  = round($running, 2);        // negative = deferred revenue ✓
                $running        = $arClosing[$m];
            }
        } else {
            // Standard AR: increases when invoiced, decreases when collected.
            // FIX 2: Removed max($running, 0) clamp — AR is allowed to go negative
            // here too (e.g. OB over-collection), which BalanceSheetBuilder handles
            // correctly as Deferred Revenue.
            $running = $this->obAR;
            for ($m = 0; $m < 12; $m++) {
                $arOpening[$m] = round($running, 2);
                $running      += $grossInvoiced[$m];
                $running      -= ($grossCleared[$m] + $obCollected[$m]);
                $arClosing[$m] = round($running, 2); // FIX: was max($running, 0)
                $running       = $arClosing[$m];
            }
        }

        // Round collection_detail arrays
        foreach ($collectionDetail as &$detail) {
            $detail['collected'] = array_map(fn($v) => round($v, 2), $detail['collected']);
            $detail['due']       = array_map(fn($v) => round($v, 2), $detail['due']);
            $detail['wht']       = array_map(fn($v) => round($v, 2), $detail['wht']);
        }
        unset($detail);

        return [
            'cash_collected'        => array_map(fn($v) => round($v, 2), $cashCollected),
            'wht_deducted'          => array_map(fn($v) => round($v, 2), $whtDeducted),
            'ob_ar_collected'       => array_map(fn($v) => round($v, 2), $obCollected),
            'nr_collected'          => array_map(fn($v) => round($v, 2), $nrCollected),  // BUG 5 FIX
            'ar_opening'            => $arOpening,
            'ar_closing'            => $arClosing,
            'collection_detail'     => $collectionDetail,
            'annual_cash_collected' => round(array_sum($cashCollected), 2),
            'annual_wht_deducted'   => round(array_sum($whtDeducted), 2),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  RESOLVE FORECAST MODEL — returns the correct class for this plan's stage
    // ─────────────────────────────────────────────────────────────────
    private function resolveForecastModel(): string
    {
        if (\App\Models\PlanQ3Forecast::where('plan_id', $this->plan->id)->exists()) return \App\Models\PlanQ3Forecast::class;
        if (\App\Models\PlanQ2Forecast::where('plan_id', $this->plan->id)->exists()) return \App\Models\PlanQ2Forecast::class;
        if (\App\Models\PlanQ1Forecast::where('plan_id', $this->plan->id)->exists()) return \App\Models\PlanQ1Forecast::class;
        return \App\Models\PlanMasterForecast::class;
    }

    // ─────────────────────────────────────────────────────────────────
    //  APPLY TERM TO A MONTHLY ARRAY  → cleared[0..11]
    //
    //  BUG FIX: Previous version had no cases for monthly / quarterly /
    //  semi_annually / annually — they all fell to default (cash).
    //  Also fixed: column is custom_splits (with 's'), not custom_split.
    //
    //  FIX 3: Added explicit 'advance' case to the switch. Previously
    //  'advance' fell through to default (cash), ignoring advance_pct
    //  entirely. Now: advance_pct% is collected the month BEFORE invoice,
    //  and the remaining balance is collected the same month as invoiced.
    // ─────────────────────────────────────────────────────────────────
    private function applyTerm(array $monthly, ?object $term): array
    {
        if (!$term) {
            return $monthly; // default: cash (same month)
        }

        $cleared     = array_fill(0, 12, 0.0);
        $type        = $term->term_type ?? 'cash';
        $advancePct  = (float) ($term->advance_pct ?? 0);

        // FIX: column name is custom_splits (with 's') — fall back to custom_split for safety
        $customSplits = json_decode($term->custom_splits ?? $term->custom_split ?? '[]', true) ?: [];

        // ── In-advance period terms ───────────────────────────────────────────
        // Quarterly / Semi-annually / Annually are collected IN ADVANCE:
        // all months in each period are collected at the FIRST month of that period.
        //
        //   Quarterly:     m0,m1,m2 → cleared at m0 | m3,m4,m5 → cleared at m3 | etc.
        //   Semi-annually: m0–m5    → cleared at m0 | m6–m11   → cleared at m6
        //   Annually:      m0–m11   → all cleared at m0
        if (in_array($type, ['quarterly', 'semi_annually', 'annually'])) {
            $periodSize = match ($type) {
                'quarterly'     => 3,
                'semi_annually' => 6,
                'annually'      => 12,
            };
            for ($m = 0; $m < 12; $m++) {
                if ($monthly[$m] == 0) continue;
                $periodStart = (int) floor($m / $periodSize) * $periodSize;
                $cleared[$periodStart] += $monthly[$m];
            }
            return $cleared;
        }

        for ($m = 0; $m < 12; $m++) {
            $due = $monthly[$m];
            if ($due == 0) continue;

            // ── Advance portion (applies to 'advance' term type) ──────────────
            // FIX 3: Moved advance logic inside the explicit 'advance' case below
            // so that it only applies to the 'advance' term type, not accidentally
            // to other types that happen to have advance_pct set.

            switch ($type) {
                // ── Collected same month ──
                case 'cash':
                case 'monthly':
                    $cleared[$m] += $due;
                    break;

                // ── Advance: advance_pct% collected month before, balance same month ──
                // FIX 3: This case was previously missing — fell to default (cash).
                case 'advance':
                    $advAmt  = ($advancePct > 0) ? round($due * $advancePct / 100, 2) : 0;
                    $balance = round($due - $advAmt, 4);

                    if ($advAmt > 0) {
                        // Collected the month BEFORE invoice (or same month if January)
                        $advM = max(0, $m - 1);
                        $cleared[$advM] += $advAmt;
                    }

                    if ($balance > 0) {
                        $cleared[$m] += $balance;
                    }
                    break;

                // ── Net days terms ──
                case 'net30':
                    if ($m + 1 < 12) $cleared[$m + 1] += $due;
                    break;

                case 'net60':
                    if ($m + 2 < 12) $cleared[$m + 2] += $due;
                    break;

                case 'net90':
                    if ($m + 3 < 12) $cleared[$m + 3] += $due;
                    break;

                // ── Custom splits ──
                case 'custom':
                    foreach ($customSplits as $split) {
                        $offset  = (int) round(($split['days'] ?? $split['month_offset'] ?? 0) / 30);
                        $pct     = (float) ($split['pct'] ?? 0);
                        $targetM = $m + $offset;
                        if ($targetM < 12 && $pct > 0) {
                            $cleared[$targetM] += round($due * $pct / 100, 2);
                        }
                    }
                    break;

                // ── Fallback: treat as cash ──
                default:
                    $cleared[$m] += $due;
            }
        }

        return $cleared;
    }
}