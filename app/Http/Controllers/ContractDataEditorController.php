<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\ContractData;
use App\Models\ContractFieldMapping;
use App\Models\Company;
use Carbon\Carbon;

class ContractDataEditorController extends Controller
{
    // All fields — mirrors ContractAnalysisController::FIELDS exactly
    private const FIELD_LABELS = [
        'customer_name'               => 'Customer Name',
        'customer_business_sector'    => 'Customer Business Sector',
        'contract_name'               => 'Contract Name',
        'contract_code'               => 'Contract Code',
        'contract_start_date'         => 'Contract Start Date',
        'contract_end_date'           => 'Contract End Date',
        'contract_duration_months'    => 'Duration (Months)',
        'sales_order_number'          => 'Sales Order Number',
        'sales_rep'                   => 'Sales Rep',
        'contract_nature'             => 'Contract Nature',
        'service_category'            => 'Service Category',
        'service_subcategory'         => 'Service Sub-Category',
        'service_name'                => 'Service Name',
        'value'                       => 'Value',
        'currency'                    => 'Currency',
        'fx_rate'                     => 'FX Rate',
        'value_main_currency'         => 'Value (Main Currency)',
        'invoicing_cycle'             => 'Invoicing Cycle',
        'expected_gross_margin_rate'  => 'Gross Margin Rate (%)',
        'renewal_flag'                => 'Renewal Flag',
        'renewal_count'               => 'Renewal Count',
        'contract_status'             => 'Contract Status',
    ];

    private const NUMERIC_FIELDS = [
        'contract_duration_months',
        'value',
        'fx_rate',
        'value_main_currency',
        'expected_gross_margin_rate',
        'renewal_count',
    ];

    private const DATE_FIELDS = [
        'contract_start_date',
        'contract_end_date',
    ];

    // ── INDEX ──────────────────────────────────────────────────────────
    // GET /companies/{company}/contracts/edit-data
    // Respects field mapping — only shows active fields.
    // Default filter: last 6 months by contract_start_date.

    public function index(Request $request, $companyId)
    {
        $company = Company::findOrFail($companyId);

        $dateTo   = $request->filled('date_to')
            ? Carbon::parse($request->date_to)->endOfDay()
            : Carbon::now()->endOfDay();

        $dateFrom = $request->filled('date_from')
            ? Carbon::parse($request->date_from)->startOfDay()
            : Carbon::now()->subMonths(6)->startOfDay();

        // Respect active field mapping
        $activeKeys = ContractFieldMapping::where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('field_key')
            ->toArray();

        if (empty($activeKeys)) {
            $activeKeys = array_keys(self::FIELD_LABELS);
        }

        // Build label map for active fields only
        $activeFields = [];
        foreach ($activeKeys as $key) {
            if (isset(self::FIELD_LABELS[$key])) {
                $activeFields[$key] = self::FIELD_LABELS[$key];
            }
        }

        $selectColumns = array_merge(['id', 'upload_id'], $activeKeys);

        $rows = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
            ->orderBy('contract_start_date', 'desc')
            ->orderBy('id', 'desc')
            ->select($selectColumns)
            ->paginate(100)
            ->through(fn($row) => $row->toArray())
            ->withQueryString();

        return Inertia::render('Contracts/EditData', [
            'company'       => ['id' => $company->id, 'name' => $company->name],
            'rows'          => $rows,
            'activeFields'  => $activeFields,
            'numericFields' => self::NUMERIC_FIELDS,
            'dateFields'    => self::DATE_FIELDS,
            'dateFrom'      => $dateFrom->format('Y-m-d'),
            'dateTo'        => $dateTo->format('Y-m-d'),
            'totalCount'    => ContractData::where('company_id', $companyId)
                                ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
                                ->count(),
        ]);
    }

    // ── UPDATE ─────────────────────────────────────────────────────────
    // PATCH /companies/{company}/contracts/edit-data/{row}

    public function update(Request $request, $companyId, $rowId)
    {
        $row = ContractData::where('company_id', $companyId)->findOrFail($rowId);

        $rules = [];
        $data  = [];

        foreach (self::FIELD_LABELS as $key => $label) {
            if (!$request->has($key)) continue;

            if (in_array($key, self::DATE_FIELDS)) {
                $rules[$key] = ['nullable', 'date'];
            } elseif (in_array($key, self::NUMERIC_FIELDS)) {
                $rules[$key] = ['nullable', 'numeric'];
            } else {
                $rules[$key] = ['nullable', 'string', 'max:255'];
            }
            $data[$key] = $request->input($key);
        }

        if (empty($data)) {
            return response()->json(['error' => 'No valid fields to update.'], 422);
        }

        $request->validate($rules);

        $row->fill($data)->save();

        return response()->json([
            'success' => true,
            'row'     => $row->fresh()->toArray(),
        ]);
    }
}