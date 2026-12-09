<?php

namespace App\Services\BusinessPlan;

use App\Models\BusinessPlan;
use Illuminate\Support\Facades\DB;

/**
 * BpCashCollectionsBuilder
 *
 * Business Plan version of CashCollectionsBuilder.
 *
 * KEY DIFFERENCES from annual plan:
 *   - 60 months (5 years × 12) — indexed 0..59
 *   - Always by_service mode (no by_customer)
 *   - Reads from bp_collection_terms (keyed by service_item_id)
 *   - Collection term offsets capped at 59 (not 11)
 *   - Returns year_totals[0..4] for cash collected
 *
 * Accounting rules (unchanged):
 *   Gross invoice = Net Revenue + VAT
 *   Cash received = Gross cleared − WHT
 *   AR = cumulative gross invoiced − cumulative gross cleared
 *   WHT → Balance Sheet asset (WHT Receivable / Deferred Tax)
 *   VAT → Balance Sheet liability (VAT Payable)
 */
class BpCashCollectionsBuilder
{
    private const MONTHS = 60;

    private BusinessPlan $plan;
    private array $netRevenue;
    private array $revenueTree;
    private array $vatMonthly;
    private array $whtMonthly;
    private float $obAR;
    private array $obARSchedule;
    private array $obNRSchedule;

    public function __construct(
        BusinessPlan $plan,
        array        $netRevenue,
        array        $revenueTree,
        array        $vatMonthly   = [],
        array        $whtMonthly   = [],
        float        $obAR         = 0.0,
        array        $obARSchedule = [],
        array        $obNRSchedule = []
    ) {
        $this->plan         = $plan;
        $this->netRevenue   = $netRevenue;
        $this->revenueTree  = $revenueTree;
        $this->vatMonthly   = $vatMonthly   ?: array_fill(0, self::MONTHS, 0.0);
        $this->whtMonthly   = $whtMonthly   ?: array_fill(0, self::MONTHS, 0.0);
        $this->obAR         = max(0.0, (float) $obAR);
        $this->obARSchedule = $obARSchedule;
        $this->obNRSchedule = $obNRSchedule;
    }

    // ─────────────────────────────────────────────────────────────────
    //  PUBLIC ENTRY POINT
    // ─────────────────────────────────────────────────────────────────
    public function build(): array
    {
        // Load all collection terms for this plan (by_service only)
        $terms = DB::table('bp_collection_terms')
            ->where('plan_id', $this->plan->id)
            ->get()
            ->keyBy(fn($t) => 's_' . $t->service_item_id);

        $cashCollected    = array_fill(0, self::MONTHS, 0.0);
        $whtDeducted      = array_fill(0, self::MONTHS, 0.0);
        $collectionDetail = [];

        // Opening Balance AR settlement (kept separate — CashFlowBuilder adds separately)
        $obCollected = array_fill(0, self::MONTHS, 0.0);
        foreach ($this->obARSchedule as $entry) {
            $mi = (int) ($entry['month_index'] ?? -1);
            if ($mi >= 0 && $mi < self::MONTHS) {
                $obCollected[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }

        // Opening Balance NR settlement (kept separate)
        $nrCollected = array_fill(0, self::MONTHS, 0.0);
        foreach ($this->obNRSchedule as $entry) {
            $mi = (int) ($entry['month_index'] ?? -1);
            if ($mi >= 0 && $mi < self::MONTHS) {
                $nrCollected[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }

        // By service — one collection term per service item
        foreach ($this->revenueTree as $svc) {
            $termKey = 's_' . $svc['id'];
            $term    = $terms[$termKey] ?? null;

            $vatPct = (float) ($svc['vat_pct'] ?? 0);
            $whtPct = (float) ($svc['wht_pct'] ?? 0);

            // Gross monthly invoiced = Revenue + VAT
            $grossMonthly = [];
            for ($m = 0; $m < self::MONTHS; $m++) {
                $rev = (float) ($svc['monthly'][$m] ?? 0);
                $grossMonthly[$m] = round($rev + ($rev * $vatPct / 100), 4);
            }

            $grossCleared   = $this->applyTerm($grossMonthly, $term);
            $netCashMonthly = array_fill(0, self::MONTHS, 0.0);
            $whtMonthly     = array_fill(0, self::MONTHS, 0.0);

            for ($m = 0; $m < self::MONTHS; $m++) {
                $gc = $grossCleared[$m];
                if ($gc <= 0) continue;

                $revCleared = ($vatPct > 0) ? $gc / (1 + $vatPct / 100) : $gc;

                $whtThisMonth       = round($revCleared * $whtPct / 100, 4);
                $whtMonthly[$m]     = $whtThisMonth;
                $netCashMonthly[$m] = round($gc - $whtThisMonth, 4);

                $whtDeducted[$m]   += $whtThisMonth;
                $cashCollected[$m] += $netCashMonthly[$m];
            }

            $collectionDetail[] = [
                'label'     => $svc['name'],
                'due'       => $grossMonthly,
                'collected' => $netCashMonthly,
                'wht'       => $whtMonthly,
                'term_type' => $term->term_type ?? 'cash',
            ];
        }

        // ── AR running balance (60 months) ────────────────────────────
        $arOpening          = array_fill(0, self::MONTHS, 0.0);
        $arClosing          = array_fill(0, self::MONTHS, 0.0);
        $grossInvoiced      = array_fill(0, self::MONTHS, 0.0);
        $grossCleared       = array_fill(0, self::MONTHS, 0.0);
        $cashReceivedByMonth = array_fill(0, self::MONTHS, 0.0);

        foreach ($collectionDetail as $detail) {
            for ($m = 0; $m < self::MONTHS; $m++) {
                $grossInvoiced[$m]       += (float) ($detail['due'][$m]       ?? 0);
                $grossCleared[$m]        += (float) ($detail['collected'][$m] ?? 0)
                                          + (float) ($detail['wht'][$m]       ?? 0);
                $cashReceivedByMonth[$m] += (float) ($detail['collected'][$m] ?? 0)
                                          + (float) ($detail['wht'][$m]       ?? 0);
            }
        }

        $inAdvanceTypes   = ['quarterly', 'semi_annually', 'annually', 'advance'];
        $hasInAdvanceTerm = $terms->contains(fn($t) => in_array($t->term_type ?? '', $inAdvanceTypes));

        $running = $this->obAR;
        if ($hasInAdvanceTerm) {
            for ($m = 0; $m < self::MONTHS; $m++) {
                $arOpening[$m]  = round($running, 2);
                $running       += $grossInvoiced[$m];
                $running       -= $cashReceivedByMonth[$m];
                $running       -= $obCollected[$m];
                $arClosing[$m]  = round($running, 2);
                $running        = $arClosing[$m];
            }
        } else {
            for ($m = 0; $m < self::MONTHS; $m++) {
                $arOpening[$m] = round($running, 2);
                $running      += $grossInvoiced[$m];
                $running      -= ($grossCleared[$m] + $obCollected[$m]);
                $arClosing[$m] = round($running, 2);
                $running       = $arClosing[$m];
            }
        }

        foreach ($collectionDetail as &$detail) {
            $detail['collected'] = array_map(fn($v) => round($v, 2), $detail['collected']);
            $detail['due']       = array_map(fn($v) => round($v, 2), $detail['due']);
            $detail['wht']       = array_map(fn($v) => round($v, 2), $detail['wht']);
        }
        unset($detail);

        // Year totals
        $yearCash = [];
        for ($y = 0; $y < 5; $y++) {
            $yearCash[$y] = round(array_sum(array_slice($cashCollected, $y * 12, 12)), 2);
        }

        return [
            'cash_collected'        => array_map(fn($v) => round($v, 2), $cashCollected),
            'wht_deducted'          => array_map(fn($v) => round($v, 2), $whtDeducted),
            'ob_ar_collected'       => array_map(fn($v) => round($v, 2), $obCollected),
            'nr_collected'          => array_map(fn($v) => round($v, 2), $nrCollected),
            'ar_opening'            => $arOpening,
            'ar_closing'            => $arClosing,
            'collection_detail'     => $collectionDetail,
            'annual_cash_collected' => round(array_sum($cashCollected), 2),
            'annual_wht_deducted'   => round(array_sum($whtDeducted), 2),
            'year_cash'             => $yearCash,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  APPLY TERM TO A MONTHLY ARRAY → cleared[0..59]
    //  Offsets capped at MONTHS−1 for the 5-year window.
    // ─────────────────────────────────────────────────────────────────
    private function applyTerm(array $monthly, ?object $term): array
    {
        if (!$term) {
            return $monthly; // default: cash (same month)
        }

        $cleared      = array_fill(0, self::MONTHS, 0.0);
        $type         = $term->term_type ?? 'cash';
        $advancePct   = (float) ($term->advance_pct ?? 0);
        $customSplits = json_decode($term->custom_splits ?? $term->custom_split ?? '[]', true) ?: [];
        $maxM         = self::MONTHS - 1;

        if (in_array($type, ['quarterly', 'semi_annually', 'annually'])) {
            $periodSize = match ($type) {
                'quarterly'     => 3,
                'semi_annually' => 6,
                'annually'      => 12,
            };
            for ($m = 0; $m < self::MONTHS; $m++) {
                if ($monthly[$m] == 0) continue;
                $periodStart = (int) floor($m / $periodSize) * $periodSize;
                $cleared[$periodStart] += $monthly[$m];
            }
            return $cleared;
        }

        for ($m = 0; $m < self::MONTHS; $m++) {
            $due = $monthly[$m];
            if ($due == 0) continue;

            switch ($type) {
                case 'cash':
                case 'monthly':
                    $cleared[$m] += $due;
                    break;

                case 'advance':
                    $advAmt  = ($advancePct > 0) ? round($due * $advancePct / 100, 2) : 0;
                    $balance = round($due - $advAmt, 4);
                    if ($advAmt > 0) $cleared[max(0, $m - 1)] += $advAmt;
                    if ($balance > 0) $cleared[$m]            += $balance;
                    break;

                case 'net30': $cleared[min($m + 1, $maxM)] += $due; break;
                case 'net60': $cleared[min($m + 2, $maxM)] += $due; break;
                case 'net90': $cleared[min($m + 3, $maxM)] += $due; break;

                case 'custom':
                    foreach ($customSplits as $split) {
                        $offset  = (int) round(($split['days'] ?? $split['month_offset'] ?? 0) / 30);
                        $pct     = (float) ($split['pct'] ?? 0);
                        $targetM = min($m + $offset, $maxM);
                        if ($pct > 0) $cleared[$targetM] += round($due * $pct / 100, 2);
                    }
                    break;

                default:
                    $cleared[$m] += $due;
            }
        }

        return $cleared;
    }
}