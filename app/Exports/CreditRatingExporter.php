<?php

namespace App\Exports;

use App\Models\CreditRatingSession;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class CreditRatingExporter implements WithMultipleSheets
{
    public function __construct(private CreditRatingSession $session) {}

    public function sheets(): array
    {
        return [
            new Sheets\CreditRatingSummarySheet($this->session),
            new Sheets\CreditRatingDetailSheet($this->session),
        ];
    }

    public function download(string $filename)
    {
        return \Maatwebsite\Excel\Facades\Excel::download($this, $filename);
    }
}


// ─────────────────────────────────────────────────────────────────────────────
// Sheet 1 — Summary
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Exports\Sheets;

use App\Models\CreditRatingSession;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CreditRatingSummarySheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function __construct(private CreditRatingSession $session) {}

    public function title(): string { return 'Summary'; }

    public function columnWidths(): array
    {
        return ['A' => 28, 'B' => 22, 'C' => 18, 'D' => 18, 'E' => 18];
    }

    public function array(): array
    {
        $s = $this->session;
        $rows = [];

        // Header block
        $rows[] = ['FinVero NBFS — Portfolio Credit Rating'];
        $rows[] = ['Session', $s->session_name];
        $rows[] = ['Model', strtoupper($s->model_type)];
        $rows[] = ['Date', $s->created_at->format('d M Y')];
        $rows[] = [];

        // Overall
        $rows[] = ['OVERALL PORTFOLIO RATING'];
        $rows[] = ['Total Portfolio', number_format($s->total_portfolio, 2), '', 'Rating', $s->overall_rating];
        $rows[] = ['Blended ECL %', number_format($s->overall_ecl, 2) . '%'];
        $rows[] = [];

        // Per-stream table
        $rows[] = ['Stream', 'Portfolio Balance', 'Weighted ECL %', 'Rating', 'ECL Range'];
        foreach ($s->streamResults as $r) {
            $rows[] = [
                $r->stream_label,
                number_format($r->portfolio_balance, 2),
                number_format($r->weighted_ecl, 2) . '%',
                $r->rating,
                number_format($r->suggested_ecl_min, 1) . '% – ' . number_format($r->suggested_ecl_max, 1) . '%',
            ];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14]],
            6  => ['font' => ['bold' => true]],
            10 => ['font' => ['bold' => true], 'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1e3a5f'],
            ]],
        ];
    }
}


// ─────────────────────────────────────────────────────────────────────────────
// Sheet 2 — Detail (IFRS9 or NPL depending on model)
// ─────────────────────────────────────────────────────────────────────────────
class CreditRatingDetailSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function __construct(private CreditRatingSession $session) {}

    public function title(): string
    {
        return $this->session->model_type === 'ifrs9' ? 'IFRS 9 Detail' : 'NPL Scorecard Detail';
    }

    public function columnWidths(): array
    {
        return ['A' => 28, 'B' => 20, 'C' => 16, 'D' => 16, 'E' => 16, 'F' => 16];
    }

    public function array(): array
    {
        return $this->session->model_type === 'ifrs9'
            ? $this->ifrs9Rows()
            : $this->nplRows();
    }

    private function ifrs9Rows(): array
    {
        $rows   = [];
        $rows[] = ['Stream', 'Stage', 'Balance', 'ECL Rate %', 'ECL Amount', '% of Portfolio'];

        foreach ($this->session->streamResults as $r) {
            $inputs  = $r->inputs;
            $total   = (float) ($inputs['total_portfolio'] ?? 0);
            $stages  = ['stage1' => 'Stage 1 (0–29 DPD)', 'stage2' => 'Stage 2 (30–89 DPD)', 'stage3' => 'Stage 3 (90+ DPD)'];

            foreach ($stages as $key => $label) {
                $balance = (float) ($inputs["{$key}_balance"]  ?? 0);
                $rate    = (float) ($inputs["{$key}_ecl_rate"] ?? 0);
                $eclAmt  = $balance * ($rate / 100);
                $rows[]  = [
                    $r->stream_label,
                    $label,
                    number_format($balance, 2),
                    number_format($rate, 2) . '%',
                    number_format($eclAmt, 2),
                    $total > 0 ? number_format($balance / $total * 100, 1) . '%' : '0%',
                ];
            }
            $rows[] = ['', 'TOTAL / BLENDED ECL', number_format($total, 2), '', '', number_format($r->weighted_ecl, 2) . '%'];
            $rows[] = [];
        }

        return $rows;
    }

    private function nplRows(): array
    {
        $indicators = [
            'npl_ratio'            => 'NPL Ratio (30%)',
            'days_past_due'        => 'Days Past Due Distribution (20%)',
            'collateral_coverage'  => 'Collateral Coverage (15%)',
            'client_concentration' => 'Client Concentration (15%)',
            'portfolio_vintage'    => 'Portfolio Vintage (10%)',
            'sector_concentration' => 'Sector Concentration (10%)',
        ];
        $weights = [
            'npl_ratio' => 0.30, 'days_past_due' => 0.20,
            'collateral_coverage' => 0.15, 'client_concentration' => 0.15,
            'portfolio_vintage' => 0.10, 'sector_concentration' => 0.10,
        ];

        $rows   = [];
        $rows[] = ['Stream', 'Indicator', 'Score (1–5)', 'Weight', 'Weighted Score', 'Final Rating'];

        foreach ($this->session->streamResults as $r) {
            $inputs        = $r->inputs;
            $weightedScore = 0;
            $first         = true;

            foreach ($indicators as $key => $label) {
                $score          = (float) ($inputs[$key] ?? 1);
                $weight         = $weights[$key];
                $contribution   = $score * $weight;
                $weightedScore += $contribution;

                $rows[] = [
                    $first ? $r->stream_label : '',
                    $label,
                    number_format($score, 1),
                    ($weight * 100) . '%',
                    number_format($contribution, 3),
                    $first ? $r->rating : '',
                ];
                $first = false;
            }
            $rows[] = ['', 'TOTAL WEIGHTED SCORE', '', '', number_format($weightedScore, 3), ''];
            $rows[] = ['', 'SUGGESTED ECL RANGE', '', '', $r->suggested_ecl_min . '% – ' . $r->suggested_ecl_max . '%', ''];
            $rows[] = [];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true], 'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1e3a5f'],
            ]],
        ];
    }
}