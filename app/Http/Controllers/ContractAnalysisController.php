<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\ContractFieldMapping;
use App\Models\ContractUpload;
use App\Models\ContractData;
use App\Models\ContractReport;
use App\Models\Company;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ContractTemplateExport;
use App\Imports\ContractDataImport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

class ContractAnalysisController extends Controller
{
    public const FIELDS = [
        // Customer
        'customer_name'               => 'Customer Name',
        'customer_business_sector'    => 'Customer Business Sector',
        // Contract identity
        'contract_name'               => 'Contract Name',
        'contract_code'               => 'Contract Code',
        // Dates & duration
        'contract_start_date'         => 'Contract Start Date',
        'contract_end_date'           => 'Contract End Date',
        'contract_duration_months'    => 'Contract Duration (Months)',
        // Sales info
        'sales_order_number'          => 'Sales Order Number',
        'sales_rep'                   => 'Sales Rep',
        // Classification
        'contract_nature'             => 'Contract Nature',
        'service_category'            => 'Service Category',
        'service_subcategory'         => 'Service Sub-Category',
        'service_name'                => 'Service Name',
        // Financials
        'value'                       => 'Value',
        'currency'                    => 'Currency',
        'fx_rate'                     => 'FX Rate @ Main Currency',
        'value_main_currency'         => 'Value in Main Currency',
        // Terms
        'invoicing_cycle'             => 'Invoicing Cycle',
        'expected_gross_margin_rate'  => 'Expected Gross Margin Rate (%)',
        // Renewal
        'renewal_flag'                => 'Renewal Flag',
        'renewal_count'               => 'Renewal Count',
        // Status
        'contract_status'             => 'Contract Status',
    ];

    // Numeric fields that can be used as measurable metrics (SUM / AVG)
    private const METRIC_FIELDS = [
        'value', 'value_main_currency',
        'expected_gross_margin_rate',
        'contract_duration_months',
        'renewal_count',
    ];

    // Fields that cannot meaningfully act as group-by dimensions
    private const NON_DIMENSION_FIELDS = [
        'value', 'value_main_currency',
        'fx_rate', 'expected_gross_margin_rate',
        'contract_duration_months', 'renewal_count',
        'contract_start_date', 'contract_end_date',
    ];

    // ── Helpers ────────────────────────────────────────────────

    private function getActiveFields($companyId): array
    {
        $active = ContractFieldMapping::where('company_id', $companyId)
            ->where('is_active', true)->orderBy('sort_order')
            ->pluck('field_key')->toArray();
        return empty($active) ? array_keys(self::FIELDS) : $active;
    }

    private function getActiveDimensionFields($companyId): array
    {
        $active = $this->getActiveFields($companyId);
        return array_filter($active, fn($k) => !in_array($k, self::NON_DIMENSION_FIELDS));
    }

    private function getActiveMetricFields($companyId): array
    {
        $active = $this->getActiveFields($companyId);
        return array_filter($active, fn($k) => in_array($k, self::METRIC_FIELDS));
    }

    /**
     * Return the correct SQL aggregate function for a given metric.
     * Rate, duration and count fields use AVG; monetary totals use SUM.
     */
    private function getAggFunction(string $metric): string
    {
        $avgFields = ['expected_gross_margin_rate', 'contract_duration_months', 'fx_rate', 'renewal_count'];
        return in_array($metric, $avgFields) ? 'AVG' : 'SUM';
    }

    // ── Period Expressions ─────────────────────────────────────
    // Returns [label_expr, sort_expr] based on contract_start_date
    private function getPeriodExpressions(string $period): array
    {
        return match($period) {
            'monthly' => [
                "DATE_FORMAT(`contract_start_date`, '%Y-%b')",
                "DATE_FORMAT(`contract_start_date`, '%Y%m') + 0",
            ],
            'quarterly' => [
                "CONCAT(YEAR(`contract_start_date`), '-Q', QUARTER(`contract_start_date`))",
                "YEAR(`contract_start_date`) * 10 + QUARTER(`contract_start_date`)",
            ],
            'semi_annually' => [
                "CONCAT(YEAR(`contract_start_date`), '-H', IF(MONTH(`contract_start_date`) <= 6, 1, 2))",
                "YEAR(`contract_start_date`) * 10 + IF(MONTH(`contract_start_date`) <= 6, 1, 2)",
            ],
            'annually' => [
                "DATE_FORMAT(`contract_start_date`, '%Y')",
                "YEAR(`contract_start_date`)",
            ],
            default => [
                "DATE_FORMAT(`contract_start_date`, '%Y-%b')",
                "DATE_FORMAT(`contract_start_date`, '%Y%m') + 0",
            ],
        };
    }

    // ── Field Mapping ──────────────────────────────────────────

    public function fieldMapping($companyId)
    {
        $company = Company::findOrFail($companyId);
        $saved   = ContractFieldMapping::where('company_id', $companyId)
            ->pluck('is_active', 'field_key')->toArray();

        $fields = collect(self::FIELDS)->map(function ($label, $key) use ($saved) {
            return [
                'key'       => $key,
                'label'     => $label,
                'is_active' => isset($saved[$key]) ? (bool) $saved[$key] : true,
            ];
        })->values();

        return Inertia::render('Contracts/FieldMapping', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'fields'  => $fields,
        ]);
    }

    public function saveFieldMapping(Request $request, $companyId)
    {
        $request->validate([
            'fields'          => ['required', 'array'],
            'fields.*.key'    => ['required', 'string'],
            'fields.*.active' => ['required', 'boolean'],
        ]);

        foreach ($request->fields as $item) {
            ContractFieldMapping::updateOrCreate(
                ['company_id' => $companyId, 'field_key' => $item['key']],
                ['is_active' => $item['active'], 'sort_order' => array_search($item['key'], array_keys(self::FIELDS))]
            );
        }

        return back()->with('success', 'Field mapping saved successfully.');
    }

    // ── Download Template ──────────────────────────────────────

    public function downloadTemplate($companyId)
    {
        $activeFields = $this->getActiveFields($companyId);
        $headers      = array_map(fn($key) => self::FIELDS[$key] ?? $key, $activeFields);
        return Excel::download(new ContractTemplateExport($headers), 'contract_analysis_template.xlsx');
    }

    // ── Upload Page ────────────────────────────────────────────

    public function uploadPage($companyId)
    {
        $company = Company::findOrFail($companyId);
        $uploads = ContractUpload::where('company_id', $companyId)
            ->with('uploadedBy')->orderByDesc('created_at')->take(10)->get()
            ->map(fn($u) => [
                'id'               => $u->id,
                'original_filename'=> $u->original_filename,
                'period_from'      => $u->period_from?->format('Y-m-d'),
                'period_to'        => $u->period_to?->format('Y-m-d'),
                'date_format'      => $u->date_format,
                'row_count'        => $u->row_count,
                'status'           => $u->status,
                'note'             => $u->status === 'done' ? $u->error_message : null,   // e.g. rows skipped
                'error_message'    => $u->status === 'failed' ? $u->error_message : null,
                'uploaded_by'      => $u->uploadedBy?->name,
                'created_at'       => $u->created_at?->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Contracts/Upload', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'uploads' => $uploads,
        ]);
    }

    // ── Process Upload ─────────────────────────────────────────

    public function processUpload(Request $request, $companyId)
    {
        $request->validate([
            'file'        => ['required', 'file', 'mimes:xlsx,xls', 'max:51200'],
            'period_from' => ['required', 'date'],
            'period_to'   => ['required', 'date', 'after_or_equal:period_from'],
            'date_format' => ['required', 'in:DD/MM/YYYY,MM/DD/YYYY,YYYY/MM/DD,DD-MM-YYYY,MM-DD-YYYY,YYYY-MM-DD'],
            'confirm_replace' => ['nullable', 'boolean'],
        ]);

        // A new upload replaces earlier uploads whose period overlaps it, so re-sending a period
        // (a retry or a correction) never doubles the contracts. Same rule as Sales and Expenses.
        $overlapRows = ContractUpload::where('company_id', $companyId)
            ->where('period_from', '<=', $request->period_to)
            ->where('period_to',   '>=', $request->period_from)
            ->get();
        $overlapping = $overlapRows->pluck('id');

        // Replacing real data is never silent: ask first. (A failed upload has no data, so no question.)
        $real = $overlapRows->where('status', '!=', 'failed');
        if ($real->isNotEmpty() && !$request->boolean('confirm_replace')) {
            return back()->with('replace_warning', $real->map(fn($u) => [
                'id'          => $u->id,
                'period_from' => $u->period_from?->format('Y-m-d'),
                'period_to'   => $u->period_to?->format('Y-m-d'),
                'row_count'   => (int) $u->row_count,
                'created_at'  => $u->created_at?->format('Y-m-d H:i'),
            ])->values()->all());
        }

        if ($overlapping->isNotEmpty()) {
            ContractData::where('company_id', $companyId)->whereIn('upload_id', $overlapping)->delete();
            ContractUpload::whereIn('id', $overlapping)->delete();
        }

        $file     = $request->file('file');
        $stored   = $file->store('contract-uploads', 'local');

        $upload = ContractUpload::create([
            'company_id'        => $companyId,
            'uploaded_by'       => Auth::id(),
            'original_filename' => $file->getClientOriginalName(),
            'stored_filename'   => $stored,
            'period_from'       => $request->period_from,
            'period_to'         => $request->period_to,
            'date_format'       => $request->date_format,
            'status'            => 'processing',
        ]);

        dispatch(new \App\Jobs\ProcessContractUpload($upload->id));

        return back()->with('flash', [
            'success' => 'Processing in background — refresh in a moment to see status.'
        ]);
    }

    public function deleteUpload(Company $company, $upload)
    {
        $uploadRecord = ContractUpload::where('company_id', $company->id)->findOrFail($upload);
        ContractData::where('company_id', $company->id)->where('upload_id', $upload)->delete();
        $uploadRecord->delete();
        return response()->json(['success' => true]);
    }

    // ── Update Contract Status ─────────────────────────────────
    // Called when user manually changes a contract's status.
    // Sets status_overridden = true so auto-logic won't flip it back.

    public function updateStatus(Request $request, Company $company, $contractId)
    {
        $request->validate([
            'contract_status' => ['required', 'in:active,completed,on_hold'],
        ]);

        $contract = ContractData::where('company_id', $company->id)->findOrFail($contractId);
        $contract->update([
            'contract_status'  => $request->contract_status,
            'status_overridden' => true,
        ]);

        return response()->json(['success' => true]);
    }

    // ── Reports Page ───────────────────────────────────────────

    public function reportsPage($companyId)
    {
        $company      = Company::findOrFail($companyId);
        $hasData      = ContractData::where('company_id', $companyId)->exists();

        $activeKeys      = $this->getActiveFields($companyId);
        $activeFields    = array_intersect_key(self::FIELDS, array_flip($activeKeys));

        $dimensionKeys   = $this->getActiveDimensionFields($companyId);
        $dimensionFields = array_intersect_key(self::FIELDS, array_flip($dimensionKeys));

        $metricKeys      = $this->getActiveMetricFields($companyId);
        $metricFields    = array_intersect_key(self::FIELDS, array_flip($metricKeys));
        if (empty($metricFields)) {
            $metricFields = ['value_main_currency' => 'Value in Main Currency'];
        }

        return Inertia::render('Contracts/Reports', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'hasData'         => $hasData,
            'fields'          => $activeFields,
            'dimensionFields' => $dimensionFields,
            'metricFields'    => $metricFields,
            'reportTypes'     => $this->getReportTypes(),
        ]);
    }

    // ── Run Report ─────────────────────────────────────────────

    public function runReport(Request $request, $companyId)
    {
        $request->validate([
            'report_type' => ['required', 'string'],
            'date_from'   => ['required', 'date'],
            'date_to'     => ['required', 'date'],
            'period'      => ['nullable', 'in:monthly,quarterly,semi_annually,annually'],
            'dimension1'  => ['nullable', 'string', 'in:' . implode(',', array_keys(self::FIELDS))],
            'dimension2'  => ['nullable', 'string', 'in:' . implode(',', array_keys(self::FIELDS))],
            'metric'      => ['nullable', 'string', 'in:' . implode(',', array_keys(self::FIELDS))],
            'top_n'       => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        // Filter by contract_start_date within the chosen range
        $query = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$request->date_from, $request->date_to]);

        $result = match($request->report_type) {
            'single_dimension'  => $this->runSingleDimension($query, $request),
            'matrix'            => $this->runMatrix($query, $request),
            'ranking'           => $this->runRanking($query, $request),
            'customer_nature'   => $this->runCustomerNature($companyId, $request),
            'period_comparison' => $this->runPeriodComparison($companyId, $request),
            'trend'             => $this->runTrend($query, $request),
            'two_factors_trend' => $this->runTwoFactorsTrend($query, $request),
            default             => ['error' => 'Unknown report type'],
        };

        return response()->json($result);
    }

    // ── Export Report to Excel ─────────────────────────────────

    public function exportReport(Request $request, $companyId)
    {
        $request->validate([
            'report_type' => ['required', 'string', 'in:single_dimension,matrix,ranking,customer_nature,period_comparison,trend,two_factors_trend'],
            'date_from'   => ['required', 'date'],
            'date_to'     => ['required', 'date'],
            'period'      => ['nullable', 'in:monthly,quarterly,semi_annually,annually'],
            'dimension1'  => ['nullable', 'string', 'in:' . implode(',', array_keys(self::FIELDS))],
            'dimension2'  => ['nullable', 'string', 'in:' . implode(',', array_keys(self::FIELDS))],
            'metric'      => ['nullable', 'string', 'in:' . implode(',', array_keys(self::FIELDS))],
            'top_n'       => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $company = Company::findOrFail($companyId);

        $query = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$request->date_from, $request->date_to]);

        $result = match($request->report_type) {
            'single_dimension'  => $this->runSingleDimension($query, $request),
            'matrix'            => $this->runMatrix($query, $request),
            'ranking'           => $this->runRanking($query, $request),
            'customer_nature'   => $this->runCustomerNature($companyId, $request),
            'period_comparison' => $this->runPeriodComparison($companyId, $request),
            'trend'             => $this->runTrend($query, $request),
            'two_factors_trend' => $this->runTwoFactorsTrend($query, $request),
            default             => [],
        };

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // ── Style helpers ──
        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e3a5f']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '2d5a9e']]],
        ];
        $totalStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0f2040']],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '2d5a9e']]],
        ];
        $altStyle = [
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'f8fafc']],
        ];
        $numberFormat = '#,##0.00';

        $metricLabel = self::FIELDS[$request->metric ?? 'value_main_currency'] ?? ($request->metric ?? 'Contract Value');
        $reportTypes = $this->getReportTypes();
        $reportLabel = collect($reportTypes)->firstWhere('key', $request->report_type)['label'] ?? $request->report_type;

        // ── Title rows ──
        $sheet->setCellValue('A1', $company->name . ' — ' . $reportLabel);
        $sheet->setCellValue('A2', 'Period: ' . $request->date_from . ' to ' . $request->date_to);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('1e3a5f');
        $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setRGB('6b7280');
        $sheet->mergeCells('A1:F1');
        $sheet->mergeCells('A2:F2');

        $row = 4;

        if ($result['type'] === 'single_dimension') {
            $dimLabel = self::FIELDS[$result['dimension']] ?? $result['dimension'];
            $sheet->fromArray([$dimLabel, $metricLabel, 'Contracts', '% Share'], null, "A$row");
            $sheet->getStyle("A$row:D$row")->applyFromArray($headerStyle);
            $row++;
            $rows  = collect($result['rows']);
            $total = $rows->sum(fn($r) => floatval($r['value'] ?? 0));
            foreach ($rows as $i => $r) {
                $share = $total > 0 ? round(floatval($r['value']) / $total * 100, 2) : 0;
                $sheet->fromArray([$r['label'], floatval($r['value']), intval($r['transactions']), $share . '%'], null, "A$row");
                $sheet->getStyle("B$row")->getNumberFormat()->setFormatCode($numberFormat);
                if ($i % 2 === 1) $sheet->getStyle("A$row:D$row")->applyFromArray($altStyle);
                $row++;
            }
            $sheet->fromArray(['Total', $total, $rows->sum(fn($r) => intval($r['transactions'])), '100%'], null, "A$row");
            $sheet->getStyle("A$row:D$row")->applyFromArray($totalStyle);
            $sheet->getStyle("B$row")->getNumberFormat()->setFormatCode($numberFormat);
            foreach (['A','B','C','D'] as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        } elseif ($result['type'] === 'matrix') {
            $dim1Label = self::FIELDS[$result['dim1']] ?? $result['dim1'];
            $columns   = $result['columns'];
            $headers   = array_merge([$dim1Label], $columns, ['Total']);
            $sheet->fromArray($headers, null, "A$row");
            $sheet->getStyle("A$row:" . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers)) . $row)->applyFromArray($headerStyle);
            $row++;
            foreach ($result['rows'] as $i => $r) {
                $rowData  = [$r['label']];
                $rowTotal = 0;
                foreach ($columns as $col) { $v = $r[$col] ?? 0; $rowData[] = $v; $rowTotal += $v; }
                $rowData[] = $rowTotal;
                $sheet->fromArray($rowData, null, "A$row");
                if ($i % 2 === 1) $sheet->getStyle("A$row:" . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers)) . $row)->applyFromArray($altStyle);
                $row++;
            }
            foreach (range(1, count($headers)) as $ci) $sheet->getColumnDimensionByColumn($ci)->setAutoSize(true);

        } elseif ($result['type'] === 'trend') {
            $sheet->fromArray(['Period', $metricLabel, 'vs Previous %'], null, "A$row");
            $sheet->getStyle("A$row:C$row")->applyFromArray($headerStyle);
            $row++;
            $rows  = $result['rows'];
            $total = 0;
            foreach ($rows as $i => $r) {
                $prev = $i > 0 ? floatval($rows[$i-1]['value']) : null;
                $gr   = ($prev && $prev > 0) ? round((floatval($r['value']) - $prev) / $prev * 100, 2) : null;
                $sheet->fromArray([$r['period'], floatval($r['value']), $gr !== null ? $gr . '%' : '—'], null, "A$row");
                $sheet->getStyle("B$row")->getNumberFormat()->setFormatCode($numberFormat);
                if ($i % 2 === 1) $sheet->getStyle("A$row:C$row")->applyFromArray($altStyle);
                $total += floatval($r['value']);
                $row++;
            }
            $sheet->fromArray(['Total', $total, ''], null, "A$row");
            $sheet->getStyle("A$row:C$row")->applyFromArray($totalStyle);
            foreach (['A','B','C'] as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        } elseif ($result['type'] === 'period_comparison') {
            $p1 = $result['period1']['from'] . ' → ' . $result['period1']['to'];
            $p2 = $result['period2']['from'] . ' → ' . $result['period2']['to'];
            $sheet->fromArray(['Label', 'Period 1 (' . $p1 . ')', 'Period 2 (' . $p2 . ')', 'Change %'], null, "A$row");
            $sheet->getStyle("A$row:D$row")->applyFromArray($headerStyle);
            $row++;
            foreach (collect($result['rows']) as $i => $r) {
                $sheet->fromArray([$r['label'], floatval($r['period1']), floatval($r['period2']), $r['change'] !== null ? $r['change'] . '%' : 'N/A'], null, "A$row");
                $sheet->getStyle("B$row:C$row")->getNumberFormat()->setFormatCode($numberFormat);
                if ($i % 2 === 1) $sheet->getStyle("A$row:D$row")->applyFromArray($altStyle);
                $row++;
            }
            foreach (['A','B','C','D'] as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        } elseif ($result['type'] === 'customer_nature') {
            $sheet->fromArray(['Customer Category', 'Count', 'Total Contract Value'], null, "A$row");
            $sheet->getStyle("A$row:C$row")->applyFromArray($headerStyle);
            $row++;
            $catLabels = [
                'new'              => 'New Customers',
                'repeating'        => 'Repeating',
                'active'           => 'Active (3+ yrs)',
                'stop'             => 'Stop',
                'dead'             => 'Dead',
                'stop_reactivated' => 'Stop Reactivated',
            ];
            foreach ($result['categories'] as $cat) {
                $sheet->fromArray([$catLabels[$cat['label']] ?? $cat['label'], $cat['count'], floatval($cat['total_sales'])], null, "A$row");
                $sheet->getStyle("C$row")->getNumberFormat()->setFormatCode($numberFormat);
                $row++;
            }
            foreach ($result['categories'] as $cat) {
                if (empty($cat['customers'])) continue;
                $catLabel    = $catLabels[$cat['label']] ?? $cat['label'];
                $detailSheet = $spreadsheet->createSheet();
                $detailSheet->setTitle(substr($catLabel, 0, 31));
                $detailSheet->fromArray(['Customer Name', 'Contract Value', '% of Total'], null, 'A1');
                $detailSheet->getStyle('A1:C1')->applyFromArray($headerStyle);
                foreach ($cat['customers'] as $i => $c) {
                    $detailSheet->fromArray([$c['name'], floatval($c['sales']), $c['percentage'] . '%'], null, 'A' . ($i + 2));
                    $detailSheet->getStyle('B' . ($i + 2))->getNumberFormat()->setFormatCode($numberFormat);
                }
                foreach (['A','B','C'] as $col) $detailSheet->getColumnDimension($col)->setAutoSize(true);
            }
            $spreadsheet->setActiveSheetIndex(0);
            foreach (['A','B','C'] as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        } elseif ($result['type'] === 'two_factors_trend') {
            $dim1Label = self::FIELDS[$result['dim1']] ?? $result['dim1'];
            $dim2Label = self::FIELDS[$result['dim2']] ?? $result['dim2'];
            $periods   = $result['periods'];
            $headers   = array_merge(["$dim1Label / $dim2Label"], $periods->toArray(), ['Total']);
            $sheet->fromArray($headers, null, "A$row");
            $maxCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
            $sheet->getStyle("A$row:{$maxCol}$row")->applyFromArray($headerStyle);
            $row++;
            foreach ($result['rows'] as $parent) {
                $parentData = [$parent['label']];
                foreach ($periods as $p) $parentData[] = $parent['cells'][$p]['value'] ?? 0;
                $parentData[] = $parent['total'];
                $sheet->fromArray($parentData, null, "A$row");
                $sheet->getStyle("A$row:{$maxCol}$row")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1e40af']],
                ]);
                $row++;
                foreach ($parent['children'] as $child) {
                    $childData = ['  ' . $child['label']];
                    foreach ($periods as $p) $childData[] = $child['cells'][$p]['value'] ?? 0;
                    $childData[] = $child['total'];
                    $sheet->fromArray($childData, null, "A$row");
                    $row++;
                }
            }
            for ($ci = 1; $ci <= count($headers); $ci++) $sheet->getColumnDimensionByColumn($ci)->setAutoSize(true);

        } elseif ($result['type'] === 'ranking') {
            $sheet->fromArray(['Sales Rep / Category', 'Rank', 'Service / Item', 'Contract Value'], null, "A$row");
            $sheet->getStyle("A$row:D$row")->applyFromArray($headerStyle);
            $row++;
            foreach ($result['rows'] as $repRow) {
                for ($r = 1; $r <= $result['num_ranks']; $r++) {
                    $rankData = $repRow['ranks'][$r] ?? ['count' => 0, 'products' => []];
                    foreach ($rankData['products'] as $prod) {
                        $sheet->fromArray([$repRow['branch'], 'Rank ' . $r, $prod['product'], floatval($prod['value'])], null, "A$row");
                        $sheet->getStyle("D$row")->getNumberFormat()->setFormatCode($numberFormat);
                        $row++;
                    }
                }
            }
            foreach (['A','B','C','D'] as $col) $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->setTitle(substr($reportLabel, 0, 31));

        $writer   = new Xlsx($spreadsheet);
        $filename = $company->name . '_' . $reportLabel . '_' . $request->date_from . '_' . $request->date_to . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    // ── Single Dimension ───────────────────────────────────────

    private function runSingleDimension($query, $request)
    {
        $dimension = $request->dimension1 ?? 'service_category';
        $metric    = $request->metric ?? 'value_main_currency';
        $topN      = $request->top_n ?? 50;

        $agg  = $this->getAggFunction($metric);
        $rows = $query->whereNotNull($dimension)->where($dimension, '!=', '')
            ->selectRaw("`$dimension` as label, $agg(`$metric`) as value, COUNT(*) as transactions")
            ->groupBy($dimension)->orderByDesc('value')->limit($topN)->get();

        return ['type' => 'single_dimension', 'dimension' => $dimension, 'metric' => $metric, 'rows' => $rows];
    }

    // ── Matrix ─────────────────────────────────────────────────

    private function runMatrix($query, $request)
    {
        $dim1   = $request->dimension1 ?? 'service_category';
        $dim2   = $request->dimension2 ?? 'contract_nature';
        $metric = $request->metric ?? 'value_main_currency';

        $agg  = $this->getAggFunction($metric);
        $rows = $query->whereNotNull($dim1)->whereNotNull($dim2)
            ->where($dim1, '!=', '')->where($dim2, '!=', '')
            ->selectRaw("`$dim1` as dim1, `$dim2` as dim2, $agg(`$metric`) as value")
            ->groupBy($dim1, $dim2)->orderBy($dim1)->orderBy($dim2)->get();

        $dim1Values = $rows->pluck('dim1')->unique()->values();
        $dim2Values = $rows->pluck('dim2')->unique()->sort()->values();

        $matrix = [];
        foreach ($dim1Values as $d1) {
            $row = ['label' => $d1];
            foreach ($dim2Values as $d2) {
                $found    = $rows->first(fn($r) => $r->dim1 === $d1 && $r->dim2 === $d2);
                $row[$d2] = $found ? (float) $found->value : 0;
            }
            $matrix[] = $row;
        }

        return ['type' => 'matrix', 'dim1' => $dim1, 'dim2' => $dim2, 'metric' => $metric, 'columns' => $dim2Values, 'rows' => $matrix];
    }

    // ── Ranking ────────────────────────────────────────────────
    // Ranks sales reps per service category

    private function runRanking($query, $request)
    {
        $metric = $request->metric ?? 'value_main_currency';
        $dim    = $request->dimension1 ?? 'service_category';
        if ($dim === 'sales_rep') $dim = 'service_category';

        $agg  = $this->getAggFunction($metric);
        $data = $query->whereNotNull('sales_rep')->whereNotNull($dim)
            ->where('sales_rep', '!=', '')->where($dim, '!=', '')
            ->selectRaw("`sales_rep` as branch, `$dim` as product_dim, $agg(`$metric`) as value")
            ->groupBy('sales_rep', $dim)->get();

        $branches    = $data->pluck('branch')->unique()->sort()->values();
        $products    = $data->pluck('product_dim')->unique()->values();
        $numBranches = $branches->count();

        $rankMap = [];
        foreach ($products as $product) {
            $productRows = $data->where('product_dim', $product)->sortByDesc('value')->values();
            foreach ($productRows as $i => $row) {
                $rank   = $i + 1;
                $branch = $row->branch;
                if (!isset($rankMap[$branch][$rank])) $rankMap[$branch][$rank] = [];
                $rankMap[$branch][$rank][] = ['product' => $product, 'value' => (float) $row->value];
            }
        }

        $rows = [];
        foreach ($branches as $branch) {
            $rankCells = [];
            for ($r = 1; $r <= $numBranches; $r++) {
                $items         = $rankMap[$branch][$r] ?? [];
                $rankCells[$r] = ['count' => count($items), 'products' => $items, 'total' => array_sum(array_column($items, 'value'))];
            }
            $rows[] = ['branch' => $branch, 'ranks' => $rankCells];
        }

        return ['type' => 'ranking', 'metric' => $metric, 'dimension' => $dim, 'num_ranks' => $numBranches, 'branches' => $branches->values(), 'rows' => $rows];
    }

    // ── Customer Nature ────────────────────────────────────────

    private function runCustomerNature($companyId, $request)
    {
        $currentYear = date('Y', strtotime($request->date_to));
        $lastYear    = $currentYear - 1;
        $twoYearsAgo = $currentYear - 2;
        $metric      = $request->metric ?? 'value_main_currency';

        $thisYear = ContractData::where('company_id', $companyId)
            ->whereYear('contract_start_date', $currentYear)->whereNotNull('customer_name')
            ->pluck('customer_name')->unique();

        $prevYear = ContractData::where('company_id', $companyId)
            ->whereYear('contract_start_date', $lastYear)->whereNotNull('customer_name')
            ->pluck('customer_name')->unique();

        $twoYears = ContractData::where('company_id', $companyId)
            ->whereYear('contract_start_date', $twoYearsAgo)->whereNotNull('customer_name')
            ->pluck('customer_name')->unique();

        $active = ContractData::where('company_id', $companyId)
            ->whereNotNull('customer_name')
            ->selectRaw('customer_name, COUNT(DISTINCT YEAR(`contract_start_date`)) as year_count')
            ->groupBy('customer_name')->having('year_count', '>=', 3)
            ->pluck('customer_name')->unique();

        $buckets = [
            'new'              => $thisYear->diff($prevYear)->diff($twoYears)->values(),
            'repeating'        => $thisYear->intersect($prevYear)->diff($twoYears)->values(),
            'active'           => $thisYear->intersect($active)->values(),
            'stop'             => $prevYear->diff($thisYear)->values(),
            'dead'             => $twoYears->diff($prevYear)->diff($thisYear)->values(),
            'stop_reactivated' => $thisYear->intersect($twoYears)->diff($prevYear)->values(),
        ];

        $salesByCustomer = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$request->date_from, $request->date_to])
            ->whereNotNull('customer_name')->where('customer_name', '!=', '')
            ->selectRaw("customer_name, SUM(`$metric`) as total_sales")
            ->groupBy('customer_name')->get()->keyBy('customer_name');

        $grandTotal = $salesByCustomer->sum('total_sales');

        $categories = collect($buckets)->map(function ($customers, $key) use ($salesByCustomer, $grandTotal) {
            $rows = $customers->map(function ($name) use ($salesByCustomer, $grandTotal) {
                $sales = (float)($salesByCustomer[$name]->total_sales ?? 0);
                return [
                    'name'       => $name,
                    'sales'      => $sales,
                    'percentage' => $grandTotal > 0 ? round($sales / $grandTotal * 100, 2) : 0,
                ];
            })->sortByDesc('sales')->values();

            return [
                'label'       => $key,
                'count'       => $customers->count(),
                'total_sales' => $rows->sum('sales'),
                'customers'   => $rows,
            ];
        });

        return [
            'type'        => 'customer_nature',
            'year'        => $currentYear,
            'grand_total' => (float) $grandTotal,
            'metric'      => $metric,
            'categories'  => $categories,
        ];
    }

    // ── Period Comparison ──────────────────────────────────────

    private function runPeriodComparison($companyId, $request)
    {
        $metric = $request->metric ?? 'value_main_currency';
        $dim    = $request->dimension1 ?? 'service_category';
        $agg    = $this->getAggFunction($metric);

        $period1 = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$request->date_from, $request->date_to])
            ->whereNotNull($dim)->where($dim, '!=', '')
            ->selectRaw("`$dim` as label, $agg(`$metric`) as value")
            ->groupBy($dim)->get()->keyBy('label');

        $period2 = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$request->compare_from, $request->compare_to])
            ->whereNotNull($dim)->where($dim, '!=', '')
            ->selectRaw("`$dim` as label, $agg(`$metric`) as value")
            ->groupBy($dim)->get()->keyBy('label');

        $allLabels = $period1->keys()->merge($period2->keys())->unique()->values();

        $rows = $allLabels->map(function ($label) use ($period1, $period2) {
            $v1 = (float)($period1[$label]->value ?? 0);
            $v2 = (float)($period2[$label]->value ?? 0);
            return [
                'label'   => $label,
                'period1' => $v1,
                'period2' => $v2,
                'change'  => $v1 > 0 ? round(($v2 - $v1) / $v1 * 100, 2) : null,
            ];
        });

        return [
            'type'    => 'period_comparison',
            'period1' => ['from' => $request->date_from,    'to' => $request->date_to],
            'period2' => ['from' => $request->compare_from, 'to' => $request->compare_to],
            'metric'  => $metric,
            'rows'    => $rows,
        ];
    }

    // ── Trend Over Time ────────────────────────────────────────

    private function runTrend($query, $request)
    {
        $metric = $request->metric ?? 'value_main_currency';
        $period = $request->period ?? 'monthly';
        $rows   = $this->buildTrendRows($query, $metric, $period);
        return ['type' => 'trend', 'metric' => $metric, 'period' => $period, 'rows' => $rows];
    }

    // ── Two Factors Trend ──────────────────────────────────────

    private function runTwoFactorsTrend($query, $request)
    {
        $dim1   = $request->dimension1 ?? 'service_category';
        $dim2   = $request->dimension2 ?? 'contract_nature';
        $metric = $request->metric ?? 'value_main_currency';
        $period = $request->period ?? 'monthly';

        $agg    = $this->getAggFunction($metric);
        [$labelExpr, $sortExpr] = $this->getPeriodExpressions($period);

        $data = $query
            ->whereNotNull($dim1)->where($dim1, '!=', '')
            ->whereNotNull($dim2)->where($dim2, '!=', '')
            ->selectRaw("
                `$dim1`     as dim1,
                `$dim2`     as dim2,
                $labelExpr  as period_label,
                $sortExpr   as sort_key,
                $agg(`$metric`) as value
            ")
            ->groupBy('dim1', 'dim2', 'period_label', 'sort_key')
            ->orderBy('dim1')->orderBy('dim2')->orderBy('sort_key')
            ->get();

        $periods = $data->sortBy('sort_key')->pluck('period_label')->unique()->values();

        $grouped = [];
        foreach ($data as $row) {
            $grouped[$row->dim1][$row->dim2][$row->period_label] = (float)$row->value;
        }

        $resultRows = [];
        foreach ($grouped as $d1 => $dim2Groups) {
            $parentTotals = [];
            foreach ($periods as $p) {
                $parentTotals[$p] = collect($dim2Groups)->sum(fn($d2Data) => $d2Data[$p] ?? 0);
            }

            $subRows = [];
            foreach ($dim2Groups as $d2 => $periodData) {
                $cells = [];
                $prevValue = null;
                foreach ($periods as $p) {
                    $val       = $periodData[$p] ?? 0;
                    $gr        = ($prevValue !== null && $prevValue > 0) ? round(($val - $prevValue) / $prevValue * 100, 1) : 0;
                    $cells[$p] = ['value' => $val, 'gr' => $gr];
                    $prevValue = $val;
                }
                $subRows[] = ['label' => $d2, 'cells' => $cells, 'total' => array_sum(array_column($cells, 'value'))];
            }

            $parentCells = [];
            $prevParent  = null;
            foreach ($periods as $p) {
                $val              = $parentTotals[$p];
                $gr               = ($prevParent !== null && $prevParent > 0) ? round(($val - $prevParent) / $prevParent * 100, 1) : 0;
                $parentCells[$p]  = ['value' => $val, 'gr' => $gr];
                $prevParent       = $val;
            }

            $resultRows[] = [
                'label'    => $d1,
                'cells'    => $parentCells,
                'total'    => array_sum(array_column($parentCells, 'value')),
                'children' => $subRows,
            ];
        }

        return ['type' => 'two_factors_trend', 'dim1' => $dim1, 'dim2' => $dim2, 'metric' => $metric, 'period' => $period, 'periods' => $periods, 'rows' => $resultRows];
    }

    // ── Shared Trend Row Builder ───────────────────────────────

    private function buildTrendRows($query, string $metric, string $period): array
    {
        [$labelExpr, $sortExpr] = $this->getPeriodExpressions($period);
        $agg = $this->getAggFunction($metric);

        $raw = $query
            ->selectRaw("$labelExpr as period_label, $sortExpr as sort_key, $agg(`$metric`) as value")
            ->groupBy('period_label', 'sort_key')
            ->orderBy('sort_key')
            ->get();

        return $raw->map(fn($r) => [
            'period' => $r->period_label,
            'value'  => (float) $r->value,
        ])->values()->toArray();
    }

    // ── Report Types ───────────────────────────────────────────

    private function getReportTypes(): array
    {
        return [
            ['key' => 'single_dimension',  'label' => 'Single Dimension',    'description' => 'Contract value by one dimension e.g. Service Category, Sales Rep'],
            ['key' => 'matrix',            'label' => 'Matrix (2D)',          'description' => 'Two dimensions cross-tabulated e.g. Service Category × Contract Nature'],
            ['key' => 'ranking',           'label' => 'Sales Rep Ranking',    'description' => 'Ranks sales reps per service category with drill-down'],
            ['key' => 'customer_nature',   'label' => 'Customer Nature',      'description' => 'New, Repeating, Active, Stop, Dead, Reactivated'],
            ['key' => 'period_comparison', 'label' => 'Period Comparison',    'description' => 'Compare two date ranges side by side with % change'],
            ['key' => 'trend',             'label' => 'Trend Over Time',      'description' => 'Monthly, quarterly or annual contract value trend'],
            ['key' => 'two_factors_trend', 'label' => 'Two Factors Trend',    'description' => 'e.g. Service Category vs Contract Nature trend with GR% per period'],
        ];
    }
}
