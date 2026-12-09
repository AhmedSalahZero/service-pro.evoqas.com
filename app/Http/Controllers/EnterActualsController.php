<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Jobs\RecalculateAllocationsJob;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanActual;
use App\Models\PlanSelectedCustomer;
use App\Models\PlanSelectedServiceItem;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * EnterActualsController
 *
 * Renders Enter Actuals as a full financial statement mirror of FinancialResults.
 *
 * The page has 3 tabs:
 *   1. P&L        — Revenue (editable) + Expenses/Manpower (read-only from plan, locked)
 *                   + auto-calculated profitability levels
 *   2. Cash       — Collections (editable) + other cash lines (editable)
 *   3. Balance Sheet — Balance sheet positions (editable)
 *
 * WHAT IS EDITABLE vs READ-ONLY:
 *   ✏️  Editable  — all revenue rows (by customer or by service item)
 *                   manpower rows (actual net salary per dept per month)
 *                   expense rows (actual amounts per category per month)
 *                   cash collection rows (actual cash received per entity per month)
 *                   balance sheet positions (end-of-month actuals)
 *   🔒  Calculated — all profitability levels (gross profit, ebitda, ebit, ebt, net income)
 *                    totals and subtotals (auto-summed in Vue)
 *
 * SAVE:
 *   Revenue actuals → plan_actuals (existing table, existing logic)
 *   All other actuals → plan_actuals with a section discriminator field
 *
 * APPROACH for non-revenue sections:
 *   We add a `section` field to plan_actuals rows so the same table holds
 *   manpower actuals, expense actuals, cash actuals, and BS actuals.
 *   section values: 'revenue' | 'manpower' | 'expense' | 'cash' | 'balance_sheet'
 *   The entity key (customer_id / service_item_id) identifies the row within the section.
 *   For manpower: customer_id = null, service_item_id = null, entity_key = dept name (stored in new_customer_name)
 *   For expense:  entity_key = expense category name (stored in new_customer_name)
 *   For cash:     entity_key = cash line key (stored in new_customer_name)
 *   For BS:       entity_key = bs line key (stored in new_customer_name)
 *
 * NOTE: This approach avoids any new migrations. We reuse:
 *   - new_customer_name  →  entity_key (label)
 *   - new_customer_slot  →  section_id (0 = revenue, 1 = manpower, 2 = expense, 3 = cash, 4 = bs)
 *   - customer_id        →  null for non-revenue
 *   - service_item_id    →  null for non-revenue
 *   - quantity           →  0 for non-revenue
 *   - value              →  the actual value
 *
 * Routes:
 *   GET  /companies/{company}/plans/{plan}/actuals  → company.plans.actuals
 *   POST /companies/{company}/plans/{plan}/actuals  → company.plans.actuals.save
 */
class EnterActualsController extends Controller
{
    use PlanHelpers;

    // Section ID constants — stored in new_customer_slot to avoid migrations
    const SECTION_REVENUE      = 0;
    const SECTION_MANPOWER     = 10;
    const SECTION_EXPENSE      = 20;
    const SECTION_CASH         = 30;
    const SECTION_BALANCE_SHEET= 40;

    // ─────────────────────────────────────────────────────────────────
    // INDEX
    // ─────────────────────────────────────────────────────────────────

    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // There is ONE actuals form per plan family and it belongs to the master plan.
        // A link that points at a Modified plan (for example the Dashboard, when the active
        // plan is a Modified one) is sent to the master's form instead of opening an empty one.
        if ($plan->parent_plan_id !== null) {
            $root = $plan;
            while ($root->parent_plan_id !== null && ($parent = FinancialAnnualPlan::find($root->parent_plan_id))) {
                $root = $parent;
            }
            if ($root->id !== $plan->id) {
                return redirect()->route('company.plans.actuals', [$company->id, $root->id]);
            }
        }

        $monthLabels = $this->buildMonthLabels($plan);

        // ── Revenue rows (existing logic) ──────────────────────────
        $existingRevenue = $this->loadExistingActuals($plan->id, self::SECTION_REVENUE);

        if ($plan->plan_basis === 'by_customer') {
            $revenueRows = $this->buildByCustomerRows($plan, $existingRevenue);
        } else {
            $revenueRows = $this->buildByServiceRows($plan, $existingRevenue);
        }

        // ── Manpower rows (from plan_manpower_rows — what was planned) ──
        $existingManpower = $this->loadSectionActuals($plan->id, self::SECTION_MANPOWER);
        $manpowerRows     = $this->buildManpowerRows($plan, $existingManpower);

        // ── Expense rows (from plan_expense_rows, excludes employee_bonus tab) ──
        $existingExpense = $this->loadSectionActuals($plan->id, self::SECTION_EXPENSE);
        $expenseRows     = $this->buildExpenseRows($plan, $existingExpense);

        // ── Bonus rows (employee_bonus tab — separate from expense rows) ────
        $bonusRows = $this->buildBonusRows($plan, $existingExpense);

        // ── Other revenue rows (from plan_other_revenues) ──────────
        $existingOtherRev     = $this->loadSectionActuals($plan->id, self::SECTION_CASH);
        $otherRevRows         = $this->buildOtherRevenueRows($plan, $existingOtherRev);

        // ── Other revenue cost rows (from plan_other_revenue_costs) ──
        $existingOtherRevCost = $this->loadSectionActuals($plan->id, self::SECTION_EXPENSE);
        $otherRevCostRows     = $this->buildOtherRevenueCostRows($plan, $existingOtherRevCost);

        // ── Cash rows (fixed line items) ────────────────────────────
        $cashRows = $this->buildCashRows($plan, $existingOtherRev);

        // ── Balance sheet rows (fixed line items) ───────────────────
        $existingBS = $this->loadSectionActuals($plan->id, self::SECTION_BALANCE_SHEET);
        $bsRows     = $this->buildBalanceSheetRows($plan, $existingBS);

        return Inertia::render('FinancialPlan/EnterActuals', [
            'company'          => $company->only('id', 'name'),
            'plan'             => array_merge(
                $plan->only('id', 'name', 'plan_basis', 'start_date', 'plan_year',
                            'study_currency', 'new_customer_count', 'has_actuals',
                            'corporate_tax_rate'),
                ['corporate_tax_rate' => (float) ($plan->corporate_tax_rate ?? 0)]
            ),
            'monthLabels'      => $monthLabels,
            'revenueRows'      => $revenueRows,
            'manpowerRows'     => $manpowerRows,
            'expenseRows'      => $expenseRows,
            'bonusRows'        => $bonusRows,
            'otherRevRows'     => $otherRevRows,
            'otherRevCostRows' => $otherRevCostRows,   // NEW
            'cashRows'         => $cashRows,
            'bsRows'           => $bsRows,
            'openMonths'       => $this->endedMonthIndexes($plan),
            // Rows for ROU amortization / lease interest only appear when the company has such items
            'hasRouAssets'     => $this->openingBalanceHasItems($plan, 'rou_assets'),
            'hasLeases'        => $this->openingBalanceHasItems($plan, 'lease_rent_liabilities'),
            'planNav'          => $this->buildPlanNav($company, $plan, 'actuals'),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // SAVE
    // ─────────────────────────────────────────────────────────────────

    public function save(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $request->validate([
            // Revenue entries (existing shape)
            'revenue'                          => 'nullable|array',
            'revenue.*.service_item_id'        => 'required_with:revenue|integer|exists:service_items,id',
            'revenue.*.customer_id'            => 'nullable|integer',
            'revenue.*.is_new_customer'        => 'required_with:revenue|boolean',
            'revenue.*.new_customer_slot'      => 'required_with:revenue|integer|min:0',
            'revenue.*.new_customer_name'      => 'nullable|string|max:255',
            'revenue.*.months'                 => 'required_with:revenue|array|size:12',
            'revenue.*.months.*.quantity'      => 'required|numeric|min:0',
            'revenue.*.months.*.value'         => 'required|numeric|min:0',

            // Generic section entries (manpower, expense, cash, bs)
            'sections'                         => 'nullable|array',
            'sections.*.section_id'            => 'required_with:sections|integer',
            'sections.*.entity_key'            => 'required_with:sections|string|max:255',
            'sections.*.months'                => 'required_with:sections|array|size:12',
            'sections.*.months.*'              => 'required|numeric',
        ]);

        // A month that has not ended yet cannot receive actuals. Zeros for such months
        // (the screen always sends all 12) are simply ignored; a real number is refused.
        $ended  = $this->endedMonthIndexes($plan);
        $errors = [];
        foreach ($request->input('revenue', []) as $ri => $entry) {
            foreach ($entry['months'] ?? [] as $mi => $data) {
                if (in_array($mi, $ended, true)) continue;
                if ((float) ($data['value'] ?? 0) != 0.0 || (float) ($data['quantity'] ?? 0) != 0.0) {
                    $errors["revenue.$ri.months.$mi"] = $this->monthNotEndedMessage($plan, (int) $mi);
                }
            }
        }
        foreach ($request->input('sections', []) as $si => $entry) {
            foreach ($entry['months'] ?? [] as $mi => $value) {
                if (in_array($mi, $ended, true)) continue;
                if ((float) $value != 0.0) {
                    $errors["sections.$si.months.$mi"] = $this->monthNotEndedMessage($plan, (int) $mi);
                }
            }
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($request, $plan, $ended) {

            // ── 1. Revenue actuals (existing logic) ──────────────────
            foreach ($request->input('revenue', []) as $entry) {
                $customerId    = $entry['customer_id'] ? (int) $entry['customer_id'] : null;
                $serviceItemId = (int) $entry['service_item_id'];
                $isNew         = (bool) $entry['is_new_customer'];
                $slot          = (int) $entry['new_customer_slot'];
                $newName       = $entry['new_customer_name'] ?? null;

                foreach ($entry['months'] as $monthIndex => $data) {
                    if (!in_array($monthIndex, $ended, true)) continue;   // month not ended — nothing to save
                    PlanActual::updateOrCreate(
                        [
                            'plan_id'           => $plan->id,
                            'customer_id'       => $customerId,
                            'service_item_id'   => $serviceItemId,
                            'is_new_customer'   => $isNew,
                            'new_customer_slot' => $slot,
                            'month'             => $monthIndex + 1,
                        ],
                        [
                            'new_customer_name' => $newName,
                            'quantity'          => (float) ($data['quantity'] ?? 0),
                            'value'             => (float) ($data['value']    ?? 0),
                        ]
                    );
                }
            }

            // ── 2. Generic section actuals ───────────────────────────
            // Stored with: is_new_customer = false, customer_id = null,
            //              service_item_id = null, new_customer_slot = section_id,
            //              new_customer_name = entity_key
            foreach ($request->input('sections', []) as $entry) {
                $sectionId = (int) $entry['section_id'];
                $entityKey = $entry['entity_key'];

                foreach ($entry['months'] as $monthIndex => $value) {
                    if (!in_array($monthIndex, $ended, true)) continue;   // month not ended — nothing to save
                    PlanActual::updateOrCreate(
                        [
                            'plan_id'           => $plan->id,
                            'customer_id'       => null,
                            'service_item_id'   => null,
                            'is_new_customer'   => false,
                            'new_customer_slot' => $sectionId,
                            'month'             => $monthIndex + 1,
                            'new_customer_name' => $entityKey,
                        ],
                        [
                            'quantity' => 0,
                            'value'    => (float) $value,
                        ]
                    );
                }
            }

            $plan->update(['has_actuals' => true]);
        });

        RecalculateAllocationsJob::dispatch($plan->id);

        return redirect()
            ->route('company.plans.actuals', [$company->id, $plan->id])
            ->with('success', 'Actuals saved successfully.');
    }

    public function downloadTemplate(Company $company, FinancialAnnualPlan $plan): StreamedResponse
    {
        $this->authorizePlan($company, $plan);

        $monthLabels = $this->buildMonthLabels($plan, 'M Y');
        $rows        = $this->buildImportableActualRows($plan);
        $spreadsheet = $this->buildActualsTemplateWorkbook($company, $plan, $monthLabels, $rows);
        $filename    = $this->templateFilename($company, $plan);

        $response = new StreamedResponse(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$filename}\"");
        $response->headers->set('Cache-Control', 'max-age=0');

        return $response;
    }

    public function importTemplate(Request $request, Company $company, FinancialAnnualPlan $plan): JsonResponse
    {
        $this->authorizePlan($company, $plan);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
        ]);

        $monthCount     = count($this->buildMonthLabels($plan));
        $metadataStart  = $monthCount + 2;
        $spreadsheet    = IOFactory::load($request->file('file')->getRealPath());
        $sheet          = $spreadsheet->getSheetByName('Actuals Template') ?? $spreadsheet->getActiveSheet();
        $highestRow     = $sheet->getHighestDataRow();
        $errors         = [];
        $parsedRows     = [];
        $endedMonths    = $this->endedMonthIndexes($plan);

        for ($rowNumber = 5; $rowNumber <= $highestRow; $rowNumber++) {
            $rowType = (string) $sheet->getCellByColumnAndRow($metadataStart, $rowNumber)->getValue();

            if ($rowType === '') {
                continue;
            }

            $values = [];
            for ($monthIndex = 0; $monthIndex < $monthCount; $monthIndex++) {
                $cellValue = $sheet->getCellByColumnAndRow($monthIndex + 2, $rowNumber)->getCalculatedValue();

                if ($cellValue === null || $cellValue === '') {
                    $cellValue = 0;
                }

                if (!is_numeric($cellValue) || (float) $cellValue < 0) {
                    $errors[] = "Row {$rowNumber}, {$sheet->getCellByColumnAndRow($monthIndex + 2, 4)->getValue()} must be a number greater than or equal to 0.";
                    continue 2;
                }

                if ((float) $cellValue != 0.0 && !in_array($monthIndex, $endedMonths, true)) {
                    $errors[] = "Row {$rowNumber}: " . $this->monthNotEndedMessage($plan, $monthIndex);
                    continue 2;
                }

                $values[] = (float) $cellValue;
            }

            $parsedRows[] = [
                'row_number' => $rowNumber,
                'row_type'   => $rowType,
                'values'     => $values,
            ];
        }

        if ($errors !== []) {
            return response()->json([
                'message' => 'Import failed. Please fix the highlighted workbook values and try again.',
                'errors'  => $errors,
            ], 422);
        }

        DB::transaction(function () use ($sheet, $metadataStart, $plan, $parsedRows) {
            foreach ($parsedRows as $parsedRow) {
                if ($parsedRow['row_type'] === 'revenue') {
                    $this->persistRevenueImportRow($sheet, $parsedRow['row_number'], $metadataStart, $plan, $parsedRow['values']);
                } elseif ($parsedRow['row_type'] === 'section') {
                    $this->persistSectionImportRow($sheet, $parsedRow['row_number'], $metadataStart, $plan, $parsedRow['values']);
                }
            }

            $plan->update(['has_actuals' => true]);
        });

        RecalculateAllocationsJob::dispatch($plan->id);

        return response()->json([
            'message'         => 'Actuals imported successfully.',
            'imported_rows'   => count($parsedRows),
            'imported_values' => count($parsedRows) * $monthCount,
        ]);
    }

    private function buildActualsTemplateWorkbook(Company $company, FinancialAnnualPlan $plan, array $monthLabels, array $rows): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('ZAVERO Service Pro')
            ->setCompany($company->name)
            ->setTitle("Actuals Template - {$plan->name}");

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Actuals Template');

        $visibleLastColumn = Coordinate::stringFromColumnIndex(count($monthLabels) + 1);
        $metadataStart     = count($monthLabels) + 2;
        $metadataHeaders   = [
            'row_type', 'section_id', 'entity_key', 'customer_id', 'service_item_id',
            'is_new_customer', 'new_customer_slot', 'new_customer_name',
        ];
        $metadataLastColumn = Coordinate::stringFromColumnIndex($metadataStart + count($metadataHeaders) - 1);

        $sheet->mergeCells("A1:{$visibleLastColumn}1");
        $sheet->mergeCells("A2:{$visibleLastColumn}2");
        $sheet->setCellValue('A1', $company->name);
        $sheet->setCellValue('A2', $plan->name);
        $sheet->setCellValue('A4', 'Row Name');

        foreach ($monthLabels as $index => $label) {
            $sheet->setCellValueByColumnAndRow($index + 2, 4, $label);
        }

        foreach ($metadataHeaders as $index => $header) {
            $sheet->setCellValueByColumnAndRow($metadataStart + $index, 4, $header);
        }

        $bodyStartRow = 5;
        foreach ($rows as $index => $row) {
            $excelRow = $bodyStartRow + $index;
            $sheet->setCellValueByColumnAndRow(1, $excelRow, $row['label']);

            foreach ($monthLabels as $monthIndex => $unused) {
                $sheet->setCellValueByColumnAndRow(
                    $monthIndex + 2,
                    $excelRow,
                    (float) ($row['values'][$monthIndex] ?? 0)
                );
            }

            $metadata = [
                $row['row_type'],
                $row['section_id'] ?? '',
                $row['entity_key'] ?? '',
                $row['customer_id'] ?? '',
                $row['service_item_id'] ?? '',
                !empty($row['is_new_customer']) ? 1 : 0,
                $row['new_customer_slot'] ?? 0,
                $row['new_customer_name'] ?? '',
            ];

            foreach ($metadata as $metaIndex => $value) {
                $sheet->setCellValueByColumnAndRow($metadataStart + $metaIndex, $excelRow, $value);
            }
        }

        $lastRow = max($bodyStartRow, $bodyStartRow + count($rows) - 1);

        $sheet->getStyle("A1:{$visibleLastColumn}2")->applyFromArray([
            'font' => ['bold' => true, 'size' => 15, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0C447C']],
        ]);
        $sheet->getStyle("A4:{$visibleLastColumn}4")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1490A8']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']]],
        ]);
        $sheet->getStyle("A5:A{$lastRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FF475569']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE5E7EB']],
            'protection' => ['locked' => Protection::PROTECTION_PROTECTED],
        ]);
        $sheet->getStyle("B5:{$visibleLastColumn}{$lastRow}")->applyFromArray([
            'font' => ['color' => ['argb' => 'FF0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
            'numberFormat' => ['formatCode' => '#,##0.00'],
            'protection' => ['locked' => Protection::PROTECTION_UNPROTECTED],
        ]);
        $sheet->getStyle("A4:{$visibleLastColumn}{$lastRow}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFCBD5E1']]],
        ]);

        for ($row = $bodyStartRow; $row <= $lastRow; $row++) {
            if ($row % 2 === 0) {
                $sheet->getStyle("B{$row}:{$visibleLastColumn}{$row}")
                    ->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setARGB('FFF8FAFC');
            }

            for ($column = 2; $column <= count($monthLabels) + 1; $column++) {
                $validation = $sheet->getCellByColumnAndRow($column, $row)->getDataValidation();
                $validation->setType(DataValidation::TYPE_DECIMAL);
                $validation->setErrorStyle(DataValidation::STYLE_STOP);
                $validation->setAllowBlank(false);
                $validation->setShowInputMessage(true);
                $validation->setShowErrorMessage(true);
                $validation->setErrorTitle('Invalid actual value');
                $validation->setError('Please enter a number greater than or equal to 0.');
                $validation->setPromptTitle('Actual value');
                $validation->setPrompt('Enter a number greater than or equal to 0.');
                $validation->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL);
                $validation->setFormula1('0');
            }
        }

        $sheet->getColumnDimension('A')->setWidth(42);
        for ($column = 2; $column <= count($monthLabels) + 1; $column++) {
            $sheet->getColumnDimensionByColumn($column)->setWidth(14);
        }
        for ($column = $metadataStart; $column < $metadataStart + count($metadataHeaders); $column++) {
            $sheet->getColumnDimensionByColumn($column)->setVisible(false);
        }

        $metadataStartColumn = Coordinate::stringFromColumnIndex($metadataStart);
        $sheet->freezePane('B5');
        $sheet->getProtection()->setSheet(true);
        $sheet->getProtection()->setSort(true);
        $sheet->getProtection()->setInsertRows(true);
        $sheet->getProtection()->setFormatCells(true);
        $sheet->getStyle("{$metadataStartColumn}1:{$metadataLastColumn}{$lastRow}")
            ->getProtection()
            ->setLocked(Protection::PROTECTION_PROTECTED);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function buildImportableActualRows(FinancialAnnualPlan $plan): array
    {
        $existingRevenue = $this->loadExistingActuals($plan->id, self::SECTION_REVENUE);
        $revenueRows = $plan->plan_basis === 'by_customer'
            ? $this->buildByCustomerRows($plan, $existingRevenue)
            : $this->buildByServiceRows($plan, $existingRevenue);

        $rows = [];

        foreach ($revenueRows as $row) {
            if (!in_array($row['type'] ?? null, ['customer', 'service_item'], true)) {
                continue;
            }

            $rows[] = [
                'row_type'          => 'revenue',
                'label'             => $this->revenueImportLabel($row, $plan),
                // The template starts from what is already saved, so importing a partly filled
                // workbook never wipes the months that were not touched (ZSP-023).
                'values'            => $this->numericMonths($row['months'] ?? null),
                'customer_id'       => $row['customer_id'] ?? null,
                'service_item_id'   => $row['service_item_id'],
                'is_new_customer'   => (bool) ($row['is_new_customer'] ?? false),
                'new_customer_slot' => (int) ($row['new_customer_slot'] ?? 0),
                'new_customer_name' => $row['new_customer_name'] ?? null,
            ];
        }

        $sectionGroups = [
            [$this->buildManpowerRows($plan, $this->loadSectionActuals($plan->id, self::SECTION_MANPOWER)), self::SECTION_MANPOWER],
            [$this->buildExpenseRows($plan, $this->loadSectionActuals($plan->id, self::SECTION_EXPENSE)), self::SECTION_EXPENSE],
            [$this->buildBonusRows($plan, $this->loadSectionActuals($plan->id, self::SECTION_EXPENSE)), self::SECTION_EXPENSE],
            [$this->buildOtherRevenueCostRows($plan, $this->loadSectionActuals($plan->id, self::SECTION_EXPENSE)), self::SECTION_EXPENSE],
            [$this->withSyntheticSectionRows(
                $this->buildOtherRevenueRows($plan, $this->loadSectionActuals($plan->id, self::SECTION_CASH)),
                $this->loadSectionActuals($plan->id, self::SECTION_CASH),
                self::SECTION_CASH,
                ['cash_lt_dividends' => 'LT Investment Dividends / (Loss)']
            ), self::SECTION_CASH],
            [$this->buildCashRows($plan, $this->loadSectionActuals($plan->id, self::SECTION_CASH)), self::SECTION_CASH],
            [$this->buildBalanceSheetRows($plan, $this->loadSectionActuals($plan->id, self::SECTION_BALANCE_SHEET)), self::SECTION_BALANCE_SHEET],
        ];

        $seenSectionKeys = [];
        foreach ($sectionGroups as [$groupRows, $sectionId]) {
            foreach ($groupRows as $row) {
                if (empty($row['entity_key']) || isset($seenSectionKeys[$sectionId . ':' . $row['entity_key']])) {
                    continue;
                }

                $seenSectionKeys[$sectionId . ':' . $row['entity_key']] = true;
                $rows[] = [
                    'row_type'   => 'section',
                    'section_id' => $sectionId,
                    'entity_key' => $row['entity_key'],
                    'label'      => $row['label'] ?? $row['entity_key'],
                    'values'     => $this->numericMonths($row['months'] ?? null),
                ];
            }
        }

        return $rows;
    }

    /** Twelve numbers from a saved months array (missing or blank = 0). */
    private function numericMonths($months): array
    {
        $out = [];
        for ($i = 0; $i < 12; $i++) {
            $v = $months[$i] ?? 0;
            // Revenue months are saved as {quantity, value}; the workbook carries the value.
            if (is_array($v)) {
                $v = $v['value'] ?? 0;
            }
            $out[] = round((float) $v, 4);
        }

        return $out;
    }

    private function withSyntheticSectionRows(array $rows, array $actuals, int $sectionId, array $labelsByKey): array
    {
        $existing = collect($rows)->pluck('entity_key')->flip();

        foreach ($labelsByKey as $key => $label) {
            if ($existing->has($key)) {
                continue;
            }

            $rows[] = [
                'entity_key' => $key,
                'label'      => $label,
                'months'     => $actuals[$key] ?? array_fill(0, 12, 0.0),
            ];
        }

        return $rows;
    }

    private function revenueImportLabel(array $row, FinancialAnnualPlan $plan): string
    {
        if ($plan->plan_basis === 'by_service') {
            return trim(($row['category_name'] ? $row['category_name'] . ' - ' : '') . $row['service_item_name']);
        }

        $customer = $row['customer_name'] ?? ('New Customer ' . ($row['new_customer_slot'] ?? ''));
        $service  = $row['service_item_name'] ?? null;

        return $service ? "{$customer} - {$service}" : $customer;
    }

    private function persistRevenueImportRow($sheet, int $rowNumber, int $metadataStart, FinancialAnnualPlan $plan, array $values): void
    {
        $customerId       = $sheet->getCellByColumnAndRow($metadataStart + 3, $rowNumber)->getValue();
        $serviceItemId    = (int) $sheet->getCellByColumnAndRow($metadataStart + 4, $rowNumber)->getValue();
        $isNewCustomer    = (bool) $sheet->getCellByColumnAndRow($metadataStart + 5, $rowNumber)->getValue();
        $newCustomerSlot  = (int) $sheet->getCellByColumnAndRow($metadataStart + 6, $rowNumber)->getValue();
        $newCustomerName  = $sheet->getCellByColumnAndRow($metadataStart + 7, $rowNumber)->getValue() ?: null;
        $customerId       = is_numeric($customerId) && (int) $customerId > 0 ? (int) $customerId : null;

        $ended = $this->endedMonthIndexes($plan);
        foreach ($values as $monthIndex => $value) {
            if (!in_array($monthIndex, $ended, true)) continue;   // month not ended
            // The workbook carries revenue only. A quantity already saved on the screen is kept (ZSP-022).
            $actual = PlanActual::firstOrNew([
                'plan_id'           => $plan->id,
                'customer_id'       => $customerId,
                'service_item_id'   => $serviceItemId,
                'is_new_customer'   => $isNewCustomer,
                'new_customer_slot' => $newCustomerSlot,
                'month'             => $monthIndex + 1,
            ]);
            if (! $actual->exists) {
                $actual->quantity = 0;
            }
            $actual->new_customer_name = $newCustomerName;
            $actual->value             = $value;
            $actual->save();
        }
    }

    private function persistSectionImportRow($sheet, int $rowNumber, int $metadataStart, FinancialAnnualPlan $plan, array $values): void
    {
        $sectionId = (int) $sheet->getCellByColumnAndRow($metadataStart + 1, $rowNumber)->getValue();
        $entityKey = (string) $sheet->getCellByColumnAndRow($metadataStart + 2, $rowNumber)->getValue();

        if ($entityKey === '') {
            return;
        }

        $ended = $this->endedMonthIndexes($plan);
        foreach ($values as $monthIndex => $value) {
            if (!in_array($monthIndex, $ended, true)) continue;   // month not ended
            PlanActual::updateOrCreate(
                [
                    'plan_id'           => $plan->id,
                    'customer_id'       => null,
                    'service_item_id'   => null,
                    'is_new_customer'   => false,
                    'new_customer_slot' => $sectionId,
                    'month'             => $monthIndex + 1,
                    'new_customer_name' => $entityKey,
                ],
                [
                    'quantity' => 0,
                    'value'    => $value,
                ]
            );
        }
    }

    private function templateFilename(Company $company, FinancialAnnualPlan $plan): string
    {
        $base = Str::of($company->name . '_' . $plan->name . '_actuals_template')
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_');

        return "{$base}.xlsx";
    }

    // ─────────────────────────────────────────────────────────────────
    // REVENUE ROWS — existing logic preserved exactly
    // ─────────────────────────────────────────────────────────────────

    private function buildByCustomerRows(FinancialAnnualPlan $plan, array $existing): array
    {
        $selected = PlanSelectedCustomer::where('plan_id', $plan->id)
            ->with(['customer', 'serviceItem.category'])
            ->orderBy('sort_order')
            ->get();

        $byService = $selected
            ->filter(fn($r) => !$r->is_new_customer)
            ->groupBy('service_item_id');

        $rows = [];

        foreach ($byService as $serviceItemId => $serviceRows) {
            $serviceItem = $serviceRows->first()->serviceItem;

            $rows[] = [
                'type'              => 'service_header',
                'service_item_id'   => $serviceItemId,
                'service_item_name' => $serviceItem?->item_name,
                'category_name'     => $serviceItem?->category?->category_name,
            ];

            foreach ($serviceRows->groupBy('customer_id') as $customerId => $custRows) {
                $customer = $custRows->first()->customer;
                $key      = "c_{$customerId}_s_{$serviceItemId}";

                $rows[] = [
                    'type'              => 'customer',
                    'customer_id'       => $customerId,
                    'service_item_id'   => $serviceItemId,
                    'customer_name'     => $customer?->customer_name,
                    'is_new_customer'   => false,
                    'new_customer_slot' => 0,
                    'new_customer_name' => null,
                    'months'            => $existing[$key] ?? $this->emptyMonths(),
                ];
            }
        }

        if ($plan->new_customer_count > 0) {
            $newCustomerServices = PlanSelectedCustomer::where('plan_id', $plan->id)
                ->where('is_new_customer', true)
                ->with('serviceItem.category')
                ->orderBy('sort_order')
                ->get();

            if ($newCustomerServices->isNotEmpty()) {
                $byNewService = $newCustomerServices->groupBy('service_item_id');

                for ($slot = 1; $slot <= $plan->new_customer_count; $slot++) {
                    $assignedName = $this->resolveNewCustomerName($plan->id, $slot, $existing);

                    foreach ($byNewService as $serviceItemId => $svcRows) {
                        $serviceItem = $svcRows->first()->serviceItem;

                        if ($serviceItemId === $byNewService->keys()->first()) {
                            $rows[] = [
                                'type'                   => 'service_header',
                                'service_item_id'        => null,
                                'service_item_name'      => "New Customer {$slot}",
                                'category_name'          => 'New Customer',
                                'is_new_customer_header' => true,
                                'slot'                   => $slot,
                            ];
                        }

                        $key = "new_{$slot}_s_{$serviceItemId}";

                        $rows[] = [
                            'type'              => 'customer',
                            'customer_id'       => null,
                            'service_item_id'   => $serviceItemId,
                            'service_item_name' => $serviceItem?->item_name,
                            'customer_name'     => $assignedName ?? "New Customer {$slot}",
                            'is_new_customer'   => true,
                            'new_customer_slot' => $slot,
                            'new_customer_name' => $assignedName,
                            'months'            => $existing[$key] ?? $this->emptyMonths(),
                        ];
                    }
                }
            }
        }

        return $rows;
    }

    private function buildByServiceRows(FinancialAnnualPlan $plan, array $existing): array
    {
        $selected = PlanSelectedServiceItem::where('plan_id', $plan->id)
            ->with('serviceItem.category')
            ->orderBy('sort_order')
            ->get();

        return $selected->map(function ($row) use ($existing) {
            $sid = $row->service_item_id;
            $key = "si_{$sid}";

            return [
                'type'              => 'service_item',
                'service_item_id'   => $sid,
                'service_item_name' => $row->serviceItem?->item_name,
                'category_name'     => $row->serviceItem?->category?->category_name,
                'customer_id'       => null,
                'is_new_customer'   => false,
                'new_customer_slot' => 0,
                'new_customer_name' => null,
                'months'            => $existing[$key] ?? $this->emptyMonths(),
            ];
        })->values()->toArray();
    }

    // ─────────────────────────────────────────────────────────────────
    // MANPOWER ROWS
    // One editable row per department — actual gross salary per month
    // ─────────────────────────────────────────────────────────────────

    private function buildManpowerRows(FinancialAnnualPlan $plan, array $existing): array
    {
        $rows = DB::table('plan_manpower_rows as r')
            ->join('manpower_departments as d', 'd.id', '=', 'r.manpower_department_id')
            ->where('r.plan_id', $plan->id)
            ->select('r.id', 'r.department_name', 'r.title_name', 'r.net_salary',
                     'r.salary_taxes_pct', 'r.social_insurance_pct', 'r.monthly_count',
                     'd.cost_center')
            ->orderBy('r.row_order')
            ->get();

        // Group by department. The planned figure is the SUM of every title in the
        // department, on the same basis as the plan's own salary cost (ZSP-021).
        $byDept = [];
        foreach ($rows as $row) {
            $dept = $row->department_name;
            if (!isset($byDept[$dept])) {
                $byDept[$dept] = [
                    'department_name' => $dept,
                    'cost_center'     => $row->cost_center,
                    'planned'         => array_fill(0, 12, 0.0),
                ];
            }
            foreach ($this->computeManpowerPlannedMonthly($row) as $m => $v) {
                $byDept[$dept]['planned'][$m] = round($byDept[$dept]['planned'][$m] + $v, 2);
            }
        }

        $result = [];
        foreach ($byDept as $dept => $info) {
            $key = 'mp_' . md5($dept);
            $result[] = [
                'entity_key'      => $key,
                'label'           => $dept,
                'cost_center'     => $info['cost_center'],
                'planned'         => $info['planned'],         // [0..11] — shown as placeholder
                'months'          => $existing[$key] ?? array_fill(0, 12, 0.0),
            ];
        }

        return $result;
    }

    private function computeManpowerPlannedMonthly(object $row): array
    {
        $monthly = array_fill(0, 12, 0.0);
        $counts  = json_decode($row->monthly_count ?? '[]', true) ?: [];
        $net     = (float) $row->net_salary;
        $taxPct  = (float) $row->salary_taxes_pct / 100;
        $socPct  = (float) $row->social_insurance_pct / 100;
        // Same rule as the Manpower page: the net salary is grossed UP for salary tax and
        // social insurance:  gross = net / (1 - tax% - insurance%).  (ZSP-021)
        $divisor = 1 - $taxPct - $socPct;
        $gross   = $divisor > 0 ? $net / $divisor : 0.0;

        for ($m = 0; $m < 12; $m++) {
            $count       = (float) ($counts[$m] ?? 0);
            $monthly[$m] = round($gross * $count, 2);
        }
        return $monthly;
    }

    // ─────────────────────────────────────────────────────────────────
    // EXPENSE ROWS
    // One editable row per named expense row from plan_expense_rows
    // ─────────────────────────────────────────────────────────────────

    private function buildExpenseRows(FinancialAnnualPlan $plan, array $existing): array
    {
        $rows = DB::table('plan_expense_rows as er')
            ->leftJoin('expense_categories as ec', 'ec.id', '=', 'er.expense_category_id')
            ->leftJoin('expense_items as ei', 'ei.id', '=', 'er.expense_item_id')
            ->where('er.plan_id', $plan->id)
            ->where('er.tab_type', '!=', 'employee_bonus')  // bonus rows handled separately
            ->select('er.id', 'er.tab_type', 'er.row_order',
                     'er.department_name', 'er.title_name',
                     'ec.category_name', 'ec.cost_center',
                     'ei.item_name')
            ->orderBy('ec.cost_center')
            ->orderBy('er.row_order')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            // Label priority: expense item name → category name → department+title → fallback
            $label = $row->item_name
                  ?? $row->category_name
                  ?? ($row->department_name && $row->title_name
                      ? $row->department_name . ' — ' . $row->title_name
                      : ($row->department_name ?? $row->title_name ?? 'Expense'));
            $costCenter = $row->cost_center ?? 'admin_general';
            $key        = 'exp_' . $row->id;

            $result[] = [
                'entity_key'  => $key,
                'label'       => $label,
                'cost_center' => $costCenter,
                'tab_type'    => $row->tab_type,
                'months'      => $existing[$key] ?? array_fill(0, 12, 0.0),
            ];
        }

        // income_tax is a manual P&L input saved under SECTION_EXPENSE (section_id=20).
        // It is not in plan_expense_rows — append it here so Vue can pre-fill it on reload.
        // IMPORTANT: cost_center must NOT be any real group key (cost_of_service /
        // sales_marketing / admin_general) — it would get pulled into that group's
        // subtotal and rendered twice. 'income_tax' is a sentinel that no group filter
        // will ever match. The row is rendered directly by calcKey in the Vue.
        $result[] = [
            'entity_key'  => 'income_tax',
            'label'       => 'Corporate Income Tax',
            'cost_center' => 'income_tax',
            'tab_type'    => null,
            'months'      => $existing['income_tax'] ?? array_fill(0, 12, 0.0),
        ];

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────
    // BONUS ROWS
    // One editable row per employee_bonus plan_expense_row.
    // Saved under SECTION_EXPENSE (section_id=20) using key 'exp_{id}'.
    // ─────────────────────────────────────────────────────────────────

    private function buildBonusRows(FinancialAnnualPlan $plan, array $existing): array
    {
        $rows = DB::table('plan_expense_rows as er')
            ->leftJoin('manpower_departments as d', 'd.id', '=', 'er.manpower_department_id')
            ->leftJoin('manpower_titles as t', 't.id', '=', 'er.manpower_title_id')
            ->where('er.plan_id', $plan->id)
            ->where('er.tab_type', 'employee_bonus')
            ->select('er.id', 'er.row_order', 'er.department_name', 'er.title_name',
                     'd.business_unit_name')
            ->orderBy('er.row_order')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $key   = 'exp_' . $row->id;
            $label = ($row->department_name ?? '')
                   . ($row->title_name ? ' — ' . $row->title_name : '');

            $result[] = [
                'entity_key'      => $key,
                'label'           => $label ?: 'Employee Bonus',
                'department_name' => $row->department_name ?? '',
                'title_name'      => $row->title_name ?? '',
                'business_unit'   => $row->business_unit_name ?? '',
                'tab_type'        => 'employee_bonus',
                'months'          => $existing[$key] ?? array_fill(0, 12, 0.0),
            ];
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────
    // OTHER REVENUE ROWS
    // ─────────────────────────────────────────────────────────────────

    private function buildOtherRevenueRows(FinancialAnnualPlan $plan, array $existing): array
    {
        $rows = DB::table('plan_other_revenues')
            ->where('plan_id', $plan->id)
            ->orderBy('sort_order')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $key = 'orev_' . $row->id;
            $result[] = [
                'entity_key' => $key,
                'label'      => $row->name,
                'months'     => $existing[$key] ?? array_fill(0, 12, 0.0),
            ];
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────
    // OTHER REVENUE COST ROWS
    // One editable row per cost row under each other revenue.
    // These appear inside Cost of Service on the P&L.
    // ─────────────────────────────────────────────────────────────────

    private function buildOtherRevenueCostRows(FinancialAnnualPlan $plan, array $existing): array
    {
        $costRows = DB::table('plan_other_revenue_costs as c')
            ->join('plan_other_revenues as r', 'r.id', '=', 'c.plan_other_revenue_id')
            ->where('c.plan_id', $plan->id)
            ->orderBy('r.sort_order')
            ->orderBy('c.sort_order')
            ->select('c.id', 'c.name', 'r.name as revenue_name')
            ->get();

        $result = [];
        foreach ($costRows as $row) {
            $key = 'orev_cost_' . $row->id;
            $result[] = [
                'entity_key'  => $key,
                'label'       => $row->revenue_name . ' — ' . $row->name,
                'cost_center' => 'cost_of_service',
                'months'      => $existing[$key] ?? array_fill(0, 12, 0.0),
            ];
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────
    // CASH ROWS
    // Fixed cash line items that map to the cash flow statement
    // ─────────────────────────────────────────────────────────────────

    /** True when the master plan's Opening Balance holds at least one item in the given JSON column. */
    private function openingBalanceHasItems(FinancialAnnualPlan $plan, string $column): bool
    {
        $root = $plan;
        while ($root->parent_plan_id !== null) {
            $parent = FinancialAnnualPlan::find($root->parent_plan_id);
            if (!$parent) break;
            $root = $parent;
        }
        $raw   = DB::table('plan_opening_balances')->where('plan_id', $root->id)->value($column);
        $items = is_string($raw) ? json_decode($raw, true) : $raw;
        return is_array($items) && count($items) > 0;
    }

    private function buildCashRows(FinancialAnnualPlan $plan, array $existing): array
    {
        // Fixed set of cash actuals lines — mirrors FinancialResults cash flow exactly
        $lines = [
            // ── Inflows ──────────────────────────────────────────────
            ['key' => 'cash_collections',    'label' => 'Cash Collected from Services'],
            ['key' => 'ob_ar_collected',     'label' => 'AR Collection — Opening Balance'],
            ['key' => 'nr_collected',        'label' => 'Notes Receivable — Opening Balance'],
            ['key' => 'other_rev_cash',      'label' => 'Other Revenue Cash Collected'],
            ['key' => 'lt_dividends_received',  'label' => 'Dividends from LT Investments'],
            ['key' => 'lt_settlement_received', 'label' => 'LT Investment Settlement Proceeds'],
            ['key' => 'fa_loan_drawn',       'label' => 'Loan Withdrawal — Fixed Assets'],
            ['key' => 'oda_drawdown',        'label' => 'ODA / Overdraft Drawdown'],
            ['key' => 'extra_equity',        'label' => 'Extra Equity Injection'],
            // ── Outflows ─────────────────────────────────────────────
            ['key' => 'net_salary_paid',     'label' => 'Net Salary Payment'],
            ['key' => 'bonus_paid',          'label' => 'Employee Bonus Payment'],
            ['key' => 'expenses_paid',       'label' => 'Operating Expenses Paid'],
            ['key' => 'other_rev_cost_paid', 'label' => 'Other Revenue Cost Payments'],
            ['key' => 'salary_tax_paid',     'label' => 'Salary Taxes Payment'],
            ['key' => 'social_ins_paid',     'label' => 'Social Insurance Payment'],
            ['key' => 'vat_paid',            'label' => 'VAT Payment'],
            ['key' => 'corp_tax_paid',       'label' => 'Corporate Tax Payment'],
            ['key' => 'fa_payment',          'label' => 'Fixed Assets — Supplier Payment'],
            ['key' => 'fa_loan_principal',   'label' => 'FA Loan — Principal Installment'],
            ['key' => 'fa_loan_interest',    'label' => 'FA Loan — Interest Payment'],
            ['key' => 'oda_settlement',      'label' => 'ODA Settlement'],
            ['key' => 'oda_interest',        'label' => 'ODA Interest Payment'],
            ['key' => 'ap_paid',             'label' => 'Accounts Payable — Opening Balance'],
            ['key' => 'np_paid',             'label' => 'Notes Payable — Opening Balance'],
            ['key' => 'lease_rent_paid',     'label' => 'Lease Rent Payments (IFRS 16)'],
            ['key' => 'lease_interest',      'label' => 'Lease Interest Payment (IFRS 16)'],
            ['key' => 'other_creditors_paid','label' => 'Other Creditors — Opening Balance'],
            ['key' => 'ob_loans_paid',       'label' => 'Loan Installment — Opening Balance'],
            ['key' => 'ob_other_lt_paid',    'label' => 'Other LT Liabilities — Opening Balance'],
        ];

        // Other Debtors collected (opening balance) — only when the plan has such items
        $obDebtorsRaw = DB::table('plan_opening_balances')->where('plan_id', $plan->id)->value('other_debtors');
        $obDebtors    = is_string($obDebtorsRaw) ? json_decode($obDebtorsRaw, true) : $obDebtorsRaw;
        if (is_array($obDebtors) && count($obDebtors) > 0) {
            $pos = array_search('nr_collected', array_column($lines, 'key'), true);
            array_splice($lines, $pos + 1, 0, [[
                'key'   => 'other_debtors_collected',
                'label' => 'Other Debtors Collected — Opening Balance',
            ]]);
        }

        if (! $this->openingBalanceHasItems($plan, 'lease_rent_liabilities')) {
            $lines = array_values(array_filter($lines, fn ($l) => ! in_array($l['key'], ['lease_rent_paid', 'lease_interest'], true)));
        }

        $result = [];
        foreach ($lines as $line) {
            $key = 'cash_' . $line['key'];
            $result[] = [
                'entity_key' => $key,
                'label'      => $line['label'],
                'cf_key'     => $line['key'],
                'months'     => $existing[$key] ?? array_fill(0, 12, 0.0),
            ];
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────
    // BALANCE SHEET ROWS
    // ─────────────────────────────────────────────────────────────────

    private function buildBalanceSheetRows(FinancialAnnualPlan $plan, array $existing): array
    {
        $lines = [
            // Assets — non-current (these come from the Opening Balances and were missing here)
            ['key' => 'bs_lt_investments', 'label' => 'Long-Term Investments',         'section' => 'assets'],
            ['key' => 'bs_rou_assets',     'label' => 'Right-of-Use Assets (IFRS 16)', 'section' => 'assets'],
            ['key' => 'bs_other_lt_assets','label' => 'Other Long-Term Assets',        'section' => 'assets'],
            // Assets — fixed + current
            ['key' => 'bs_net_fa',         'label' => 'Net Fixed Assets',             'section' => 'assets'],
            ['key' => 'bs_ar',             'label' => 'Accounts Receivable (Gross)',   'section' => 'assets'],
            ['key' => 'bs_wht_rec',        'label' => 'WHT Receivable (Tax Prepaid)',  'section' => 'assets'],
            ['key' => 'bs_notes_receivable','label' => 'Notes Receivable',             'section' => 'assets'],
            ['key' => 'bs_other_debtors',  'label' => 'Other Debtors',                'section' => 'assets'],   // NEW
            ['key' => 'bs_cash',           'label' => 'Cash & Bank',                   'section' => 'assets'],
            // Liabilities
            ['key' => 'bs_fa_loan',        'label' => 'FA Bank Loan',                  'section' => 'liabilities'],
            ['key' => 'bs_oda',            'label' => 'ODA Balance',                   'section' => 'liabilities'],
            ['key' => 'bs_lease_liability','label' => 'Lease Liability (IFRS 16)',     'section' => 'liabilities'],
            ['key' => 'bs_deferred_rev',   'label' => 'Deferred Revenue',              'section' => 'liabilities'],  // NEW
            ['key' => 'bs_ap',             'label' => 'Accounts Payable',              'section' => 'liabilities'],
            ['key' => 'bs_notes_payable',  'label' => 'Notes Payable',                 'section' => 'liabilities'],
            ['key' => 'bs_vat_payable',    'label' => 'VAT Payable',                   'section' => 'liabilities'],
            ['key' => 'bs_salary_tax_pay', 'label' => 'Salary Taxes Payable',          'section' => 'liabilities'],
            ['key' => 'bs_soc_ins_pay',    'label' => 'Social Insurance Payable',      'section' => 'liabilities'],
            ['key' => 'bs_corp_tax_pay',   'label' => 'Corporate Tax Payable',         'section' => 'liabilities'],
            ['key' => 'bs_other_lt',       'label' => 'Other LT Liabilities',          'section' => 'liabilities'],
            ['key' => 'bs_other_creditors','label' => 'Other Creditors',               'section' => 'liabilities'],  // NEW
            // Equity
            ['key' => 'bs_opening_equity', 'label' => 'Opening Equity',                'section' => 'equity'],
            ['key' => 'bs_extra_equity',   'label' => 'Extra Equity Injection',        'section' => 'equity'],
            ['key' => 'bs_retained',       'label' => 'Retained Earnings',             'section' => 'equity'],
            ['key' => 'bs_profit',         'label' => 'Profit of the Period (Net Income)', 'section' => 'equity'],
        ];

        $result = [];
        foreach ($lines as $line) {
            $key = $line['key'];
            $result[] = [
                'entity_key'     => $key,
                'label'          => $line['label'],
                'bs_section'     => $line['section'],
                'months'         => $existing[$key] ?? array_fill(0, 12, 0.0),
            ];
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────
    // LOAD HELPERS
    // ─────────────────────────────────────────────────────────────────

    /**
     * Load revenue actuals (section_id = 0) — existing keyed format
     */
    private function loadExistingActuals(int $planId, int $sectionId): array
    {
        $actuals = PlanActual::where('plan_id', $planId)
            ->where(function ($q) {
                // Revenue rows: is_new_customer tracks real new customers (slot > 0)
                // OR regular rows (slot = 0, customer_id or service_item_id present)
                $q->whereNotNull('customer_id')
                  ->orWhereNotNull('service_item_id');
            })
            ->get();

        $result = [];

        foreach ($actuals as $actual) {
            $monthIdx = (int) $actual->month - 1;

            if ($actual->is_new_customer) {
                $key = "new_{$actual->new_customer_slot}_s_{$actual->service_item_id}";
            } elseif ($actual->customer_id) {
                $key = "c_{$actual->customer_id}_s_{$actual->service_item_id}";
            } else {
                $key = "si_{$actual->service_item_id}";
            }

            if (!isset($result[$key])) {
                $result[$key] = $this->emptyMonths();
            }

            $result[$key][$monthIdx] = [
                'quantity' => (float) $actual->quantity,
                'value'    => (float) $actual->value,
            ];
        }

        return $result;
    }

    /**
     * Load generic section actuals (manpower, expense, cash, BS)
     * Returns: entity_key => [0..11 => float]
     */
    private function loadSectionActuals(int $planId, int $sectionId): array
    {
        $actuals = PlanActual::where('plan_id', $planId)
            ->where('new_customer_slot', $sectionId)
            ->whereNull('customer_id')
            ->whereNull('service_item_id')
            ->where('is_new_customer', false)
            ->get();

        $result = [];

        foreach ($actuals as $actual) {
            $key      = $actual->new_customer_name; // entity_key stored here
            $monthIdx = (int) $actual->month - 1;

            if (!isset($result[$key])) {
                $result[$key] = array_fill(0, 12, 0.0);
            }

            $result[$key][$monthIdx] = (float) $actual->value;
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────
    // UTILITY
    // ─────────────────────────────────────────────────────────────────

    private function emptyMonths(): array
    {
        return array_fill(0, 12, ['quantity' => 0, 'value' => 0]);
    }

    private function buildMonthLabels(FinancialAnnualPlan $plan, string $format = 'M y'): array
    {
        $labels = [];
        $start  = $plan->start_date
            ? Carbon::parse($plan->start_date)->startOfMonth()
            : Carbon::create($plan->plan_year, 1, 1);

        for ($i = 0; $i < 12; $i++) {
            $labels[] = $start->copy()->addMonths($i)->format($format);
        }

        return $labels;
    }

    /**
     * Indexes (0-11) of the plan months that have ENDED. A month that has not finished
     * yet (for example December while it is still December) cannot receive actuals,
     * nor can any later month.
     */
    private function endedMonthIndexes(FinancialAnnualPlan $plan): array
    {
        $start = $plan->start_date
            ? Carbon::parse($plan->start_date)->startOfMonth()
            : Carbon::create((int) $plan->plan_year, 1, 1)->startOfMonth();
        $today = Carbon::now()->startOfDay();

        $ended = [];
        for ($i = 0; $i < 12; $i++) {
            $lastDay = $start->copy()->addMonths($i)->endOfMonth()->startOfDay();
            if ($today->gt($lastDay)) {
                $ended[] = $i;
            }
        }
        return $ended;
    }

    private function monthNotEndedMessage(FinancialAnnualPlan $plan, int $monthIndex): string
    {
        $label = $this->buildMonthLabels($plan, 'F Y')[$monthIndex] ?? ('month ' . ($monthIndex + 1));
        return "{$label} has not ended yet. Actuals can only be entered for months that have ended.";
    }

    private function resolveNewCustomerName(int $planId, int $slot, array $existing): ?string
    {
        foreach ($existing as $key => $months) {
            if (str_starts_with($key, "new_{$slot}_")) {
                $actual = PlanActual::where('plan_id', $planId)
                    ->where('is_new_customer', true)
                    ->where('new_customer_slot', $slot)
                    ->whereNotNull('new_customer_name')
                    ->first();
                return $actual?->new_customer_name;
            }
        }
        return null;
    }


   public function buildRevenueRowsPublic(Company $company, FinancialAnnualPlan $plan): array
    {
        if ($plan->plan_basis === 'by_customer') {
            return $this->buildByCustomerRows($plan, []);
        }
        return $this->buildByServiceRows($plan, []);
    }

    public function buildManpowerRowsPublic(FinancialAnnualPlan $plan): array
    {
        return $this->buildManpowerRows($plan, []);
    }

     public function buildExpenseRowsPublic(FinancialAnnualPlan $plan): array
    {
        return $this->buildExpenseRows($plan, []);
    }

    public function buildOtherRevRowsPublic(FinancialAnnualPlan $plan): array
    {
        return $this->buildOtherRevenueRows($plan, []);
    }
 
    public function buildOtherRevCostRowsPublic(FinancialAnnualPlan $plan): array
    {
        return $this->buildOtherRevenueCostRows($plan, []);
    }
 
    public function buildBonusRowsPublic(FinancialAnnualPlan $plan): array
    {
        return $this->buildBonusRows($plan, []);
    }

    public function buildCashRowsPublic(FinancialAnnualPlan $plan): array
    {
        return $this->buildCashRows($plan, []);
    }
 
    public function buildBsRowsPublic(FinancialAnnualPlan $plan): array
    {
        return $this->buildBalanceSheetRows($plan, []);
    }


    
}