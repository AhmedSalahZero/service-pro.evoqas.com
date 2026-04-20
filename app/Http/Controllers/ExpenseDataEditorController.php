<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\ExpenseData;
use App\Models\Company;
use Carbon\Carbon;

class ExpenseDataEditorController extends Controller
{
    // Fixed columns — no field mapping for expenses, always these 5
    private const FIELD_LABELS = [
        'date'                  => 'Date',
        'expense_category'      => 'Expense Category',
        'expense_sub_category'  => 'Expense Sub Category',
        'expense_name'          => 'Expense Name',
        'expense_amount'        => 'Expense Amount',
    ];

    private const NUMERIC_FIELDS = ['expense_amount'];

    // ── INDEX ──────────────────────────────────────────────────────────
    // GET /companies/{company}/expenses/edit-data
    // Default: last 6 months. User can override via date_from / date_to.

    public function index(Request $request, $companyId)
    {
        $company = Company::findOrFail($companyId);

        $dateTo   = $request->filled('date_to')
            ? Carbon::parse($request->date_to)->endOfDay()
            : Carbon::now()->endOfDay();

        $dateFrom = $request->filled('date_from')
            ? Carbon::parse($request->date_from)->startOfDay()
            : Carbon::now()->subMonths(6)->startOfDay();

        $rows = ExpenseData::where('company_id', $companyId)
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->select(['id', 'upload_id', 'date', 'expense_category', 'expense_sub_category', 'expense_name', 'expense_amount'])
            ->paginate(100)
            ->through(fn($row) => $row->toArray())
            ->withQueryString();

        return Inertia::render('ExpenseAnalysis/EditData', [
            'company'       => ['id' => $company->id, 'name' => $company->name],
            'rows'          => $rows,
            'fields'        => self::FIELD_LABELS,
            'numericFields' => self::NUMERIC_FIELDS,
            'dateFrom'      => $dateFrom->format('Y-m-d'),
            'dateTo'        => $dateTo->format('Y-m-d'),
            'totalCount'    => ExpenseData::where('company_id', $companyId)
                                ->whereBetween('date', [$dateFrom, $dateTo])
                                ->count(),
        ]);
    }

    // ── UPDATE ─────────────────────────────────────────────────────────
    // PATCH /companies/{company}/expenses/edit-data/{row}

    public function update(Request $request, $companyId, $rowId)
    {
        $row = ExpenseData::where('company_id', $companyId)->findOrFail($rowId);

        $request->validate([
            'date'                 => ['nullable', 'date'],
            'expense_category'     => ['nullable', 'string', 'max:255'],
            'expense_sub_category' => ['nullable', 'string', 'max:255'],
            'expense_name'         => ['nullable', 'string', 'max:255'],
            'expense_amount'       => ['nullable', 'numeric'],
        ]);

        // Only update fields that were actually sent in the request
        $fillable = ['date', 'expense_category', 'expense_sub_category', 'expense_name', 'expense_amount'];
        $data = [];
        foreach ($fillable as $field) {
            if ($request->has($field)) {
                $data[$field] = $request->input($field);
            }
        }

        if (empty($data)) {
            return response()->json(['error' => 'No valid fields to update.'], 422);
        }

        $row->fill($data)->save();

        return response()->json([
            'success' => true,
            'row'     => $row->fresh()->toArray(),
        ]);
    }
}