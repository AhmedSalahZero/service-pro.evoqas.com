<?php

namespace App\Exports;

use App\Models\CustomerCreditSession;
use App\Models\Company;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerCreditRatingExporter
{
    private Spreadsheet $spreadsheet;
    private CustomerCreditSession $session;
    private Company $company;

    // Grade → hex fill colours
    private array $gradeColors = [
        'AAA' => 'D1FAE5', 'AA' => 'A7F3D0', 'A'   => 'BBF7D0',
        'BBB' => 'FEF08A', 'BB' => 'FED7AA', 'B'   => 'FCA5A5',
        'D'   => 'FCA5A5',
    ];

    public function __construct(CustomerCreditSession $session, Company $company)
    {
        $this->session     = $session;
        $this->company     = $company;
        $this->spreadsheet = new Spreadsheet();
    }

    public function download(): StreamedResponse
    {
        $this->buildSummarySheet();
        $this->buildScorecardSheet();
        $this->buildKpiSheet();

        $this->spreadsheet->setActiveSheetIndex(0);

        $filename = 'Customer_Credit_Rating_'
            . str_replace(' ', '_', $this->session->session_name)
            . '_' . now()->format('Ymd')
            . '.xlsx';

        $writer = new Xlsx($this->spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    // ── Sheet 1: Summary ──────────────────────────────────────────────
    private function buildSummarySheet(): void
    {
        $ws = $this->spreadsheet->getActiveSheet();
        $ws->setTitle('Summary');

        $ws->getColumnDimension('A')->setWidth(30);
        $ws->getColumnDimension('B')->setWidth(40);

        $session = $this->session;
        $gradeColor = $this->gradeColors[$session->overall_grade] ?? 'FFFFFF';

        // Header
        $ws->setCellValue('A1', 'Customer Credit Rating Report');
        $ws->mergeCells('A1:B1');
        $ws->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '1E3A5F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $rows = [
            ['Company',         $this->company->name],
            ['Session Name',    $session->session_name],
            ['Product',         ucwords(str_replace('_', ' ', $session->product_type))],
            ['Assessed By',     $session->user?->name ?? 'N/A'],
            ['Assessment Date', $session->created_at->format('d M Y, H:i')],
            [''],
            ['Overall Score',   number_format($session->overall_score, 1) . ' / 100'],
            ['Credit Grade',    $session->overall_grade],
            ['Recommendation',  $session->recommendation],
            ['Red Flags',       $session->red_flags_count . ' KPI(s) failed'],
        ];

        $r = 2;
        foreach ($rows as $row) {
            if (count($row) === 0 || (count($row) === 1 && $row[0] === '')) { $r++; continue; }
            $ws->setCellValue("A{$r}", $row[0]);
            $ws->setCellValue("B{$r}", $row[1]);
            $ws->getStyle("A{$r}")->getFont()->setBold(true);
            $r++;
        }

        // Highlight grade cell
        $gradeRow = 8; // "Credit Grade" row
        $ws->getStyle("B{$gradeRow}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $gradeColor]],
            'font' => ['bold' => true],
        ]);
    }

    // ── Sheet 2: Scorecard ───────────────────────────────────────────
    private function buildScorecardSheet(): void
    {
        $ws = $this->spreadsheet->createSheet();
        $ws->setTitle('Scorecard');

        $ws->getColumnDimension('A')->setWidth(8);
        $ws->getColumnDimension('B')->setWidth(30);
        $ws->getColumnDimension('C')->setWidth(12);
        $ws->getColumnDimension('D')->setWidth(12);
        $ws->getColumnDimension('E')->setWidth(16);
        $ws->getColumnDimension('F')->setWidth(40);

        // Header row
        foreach (['#', 'Criterion', 'Layer', 'Weight %', 'Score (1-5)', 'Notes'] as $col => $h) {
            $cell = chr(65 + $col) . '1';
            $ws->setCellValue($cell, $h);
        }
        $ws->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A5F']],
        ]);

        $r = 2;
        foreach ($this->session->criterionScores as $i => $cs) {
            $ws->setCellValue("A{$r}", $i + 1);
            $ws->setCellValue("B{$r}", $cs->criterion_key);
            $ws->setCellValue("C{$r}", ucfirst($cs->layer));
            // weight not stored per row in DB — mark as custom
            $ws->setCellValue("D{$r}", '—');
            $ws->setCellValue("E{$r}", $cs->score . ' / 5');
            $ws->setCellValue("F{$r}", $cs->notes ?? '');

            // Colour score cell
            $scoreColor = match(true) {
                $cs->score >= 4 => 'D1FAE5',
                $cs->score == 3 => 'FEF08A',
                default         => 'FCA5A5',
            };
            $ws->getStyle("E{$r}")->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB($scoreColor);

            $r++;
        }

        // Overall row
        $ws->setCellValue("A{$r}", '');
        $ws->setCellValue("B{$r}", 'OVERALL SCORE');
        $ws->setCellValue("E{$r}", number_format($this->session->overall_score, 1) . ' / 100');
        $ws->getStyle("A{$r}:F{$r}")->getFont()->setBold(true);
    }

    // ── Sheet 3: KPI Policy Checks ───────────────────────────────────
    private function buildKpiSheet(): void
    {
        $ws = $this->spreadsheet->createSheet();
        $ws->setTitle('KPI Policy Checks');

        $ws->getColumnDimension('A')->setWidth(30);
        $ws->getColumnDimension('B')->setWidth(15);
        $ws->getColumnDimension('C')->setWidth(18);
        $ws->getColumnDimension('D')->setWidth(15);
        $ws->getColumnDimension('E')->setWidth(12);

        foreach (['KPI', 'Operator', 'Threshold', 'Actual', 'Result'] as $col => $h) {
            $cell = chr(65 + $col) . '1';
            $ws->setCellValue($cell, $h);
        }
        $ws->getStyle('A1:E1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A5F']],
        ]);

        $r = 2;
        foreach ($this->session->kpiChecks as $kpi) {
            $op = $kpi->threshold_operator === 'gte' ? '≥' : '≤';
            $result = $kpi->actual_value === null ? 'N/A'
                    : ($kpi->passed ? '✅ Pass' : '❌ Fail');

            $ws->setCellValue("A{$r}", ucwords(str_replace('_', ' ', $kpi->kpi_key)));
            $ws->setCellValue("B{$r}", $op);
            $ws->setCellValue("C{$r}", number_format($kpi->threshold_value, 2) . ($kpi->threshold_overridden ? ' *' : ''));
            $ws->setCellValue("D{$r}", $kpi->actual_value !== null ? number_format($kpi->actual_value, 2) : '—');
            $ws->setCellValue("E{$r}", $result);

            if ($kpi->actual_value !== null) {
                $fillColor = $kpi->passed ? 'D1FAE5' : 'FCA5A5';
                $ws->getStyle("E{$r}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB($fillColor);
            }
            $r++;
        }

        $ws->setCellValue("A{$r}", '* Threshold overridden from company default in this session');
        $ws->getStyle("A{$r}")->getFont()->setItalic(true)->setSize(9);
    }
}