<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\SalesData;
use App\Models\SalesFieldMapping;
use App\Models\Company;
use Carbon\Carbon;

class SalesDataEditorController extends Controller
{
    // All editable fields — matches sales_data columns exactly
    private const FIELD_LABELS = [
        'date'                 => 'Date',
        'document_type'        => 'Document Type',
        'document_number'      => 'Document Number',
        'country'              => 'Country',
        'branch'               => 'Branch',
        'business_unit'        => 'Business Unit',
        'customer_name'        => 'Customer Name',
        'business_sector'      => 'Business Sector',
        'zone'                 => 'Zone',
        'sales_channel'        => 'Sales Channel',
        'sales_person'         => 'Sales Person',
        'brand'                => 'Brand',
        'service_category'     => 'Service Category',
        'service_sub_category' => 'Service Sub Category',
        'service_item'         => 'Service Item',
        'quantity'             => 'Quantity',
        'measurement_unit'     => 'Measurement Unit',
        'price_per_unit'       => 'Price Per Unit',
        'sales_value'          => 'Sales Value',
        'cash_discount'        => 'Cash Discount',
        'quantity_discount'    => 'Quantity Discount',
        'special_discount'     => 'Special Discount',
        'other_discounts'      => 'Other Discounts',
        'net_sales_value'      => 'Net Sales Value',
    ];

    // Numeric fields — for type hints in the Vue table
    private const NUMERIC_FIELDS = [
        'quantity', 'price_per_unit', 'sales_value',
        'cash_discount', 'quantity_discount',
        'special_discount', 'other_discounts', 'net_sales_value',
    ];

    // ── INDEX ──────────────────────────────────────────────────────────
    // GET /companies/{company}/sales/edit-data
    // Returns paginated sales_data filtered by date range.
    // Default: last 6 months. User can override via date_from / date_to.

    public function index(Request $request, $companyId)
    {
        $company = Company::findOrFail($companyId);

        // Resolve date range — default = last 6 months
        $dateTo   = $request->filled('date_to')
            ? Carbon::parse($request->date_to)->endOfDay()
            : Carbon::now()->endOfDay();

        $dateFrom = $request->filled('date_from')
            ? Carbon::parse($request->date_from)->startOfDay()
            : Carbon::now()->subMonths(6)->startOfDay();

        // Only return active mapped fields so the table respects field mapping settings
        $activeKeys = SalesFieldMapping::where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('field_key')
            ->toArray();

        // Fall back to all fields if no mapping configured
        if (empty($activeKeys)) {
            $activeKeys = array_keys(self::FIELD_LABELS);
        }

        // Build label map for only active fields
        $activeFields = [];
        foreach ($activeKeys as $key) {
            if (isset(self::FIELD_LABELS[$key])) {
                $activeFields[$key] = self::FIELD_LABELS[$key];
            }
        }

        // Always include id, upload_id for row identity — not shown as editable columns
        $selectColumns = array_merge(['id', 'upload_id'], $activeKeys);

        $rows = SalesData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->select($selectColumns)
            ->paginate(100)
            ->through(fn($row) => $row->toArray())
            ->withQueryString();

        return Inertia::render('Sales/EditData', [
            'company'       => ['id' => $company->id, 'name' => $company->name],
            'rows'          => $rows,
            'activeFields'  => $activeFields,         // ['date' => 'Date', ...]
            'numericFields' => self::NUMERIC_FIELDS,
            'dateFrom'      => $dateFrom->format('Y-m-d'),
            'dateTo'        => $dateTo->format('Y-m-d'),
            'totalCount'    => SalesData::where('company_id', $companyId)
                                ->whereBetween('date', [$dateFrom, $dateTo])
                                ->count(),
        ]);
    }

    // ── UPDATE ─────────────────────────────────────────────────────────
    // PATCH /companies/{company}/sales/edit-data/{row}
    // Updates a single sales_data row. Only allows editing of known fields.

    public function update(Request $request, $companyId, $rowId)
    {
        $row = SalesData::where('company_id', $companyId)->findOrFail($rowId);

        // Build validation rules dynamically — only accept known field keys
        $rules = [];
        $data  = [];

        foreach (self::FIELD_LABELS as $key => $label) {
            if (!$request->has($key)) continue;

            if ($key === 'date') {
                $rules[$key] = ['nullable', 'date'];
            } elseif (in_array($key, self::NUMERIC_FIELDS, true)) {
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

        $row->fill($data);
        $row->save();

        return response()->json([
            'success' => true,
            'row'     => $row->fresh()->toArray(),
        ]);
    }
}