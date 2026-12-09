<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanAllocation;
use App\Models\PlanExpenseRow;
use App\Services\PlanAllocationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanAllocationController extends Controller
{
    use PlanHelpers;

    public function overview(Company $company, FinancialAnnualPlan $plan, PlanAllocationService $service): JsonResponse
    {
        $this->authorizePlan($company, $plan);

        return response()->json($service->overview($company, $plan));
    }

    public function cell(
        Company $company,
        FinancialAnnualPlan $plan,
        PlanExpenseRow $row,
        Request $request,
        PlanAllocationService $service
    ): JsonResponse {
        $this->authorizePlan($company, $plan);
        abort_unless((int) $row->plan_id === (int) $plan->id, 404);

        $request->validate(['month' => 'required|date']);

        $month = Carbon::parse($request->query('month'))->startOfMonth();
        $businessUnits = $service->businessUnitsForCompany($company);
        $actualValue = $service->actualValue($plan, $row->id, $month);

        $allocations = PlanAllocation::where('plan_id', $plan->id)
            ->where('financial_row_id', $row->id)
            ->whereDate('month', $month->toDateString())
            ->get()
            ->keyBy('business_unit_id');

        return response()->json([
            'actual_value' => $actualValue,
            'allocations'  => $businessUnits->map(function ($businessUnit) use ($allocations, $actualValue) {
                $allocation = $allocations->get($businessUnit->id);
                $percentage = (float) ($allocation?->percentage ?? 0);

                return [
                    'business_unit_id'   => $businessUnit->id,
                    'business_unit_name' => $businessUnit->name,
                    'percentage'         => $percentage,
                    'amount'             => round($actualValue * $percentage / 100, 2),
                    'is_auto_calculated' => (bool) ($allocation?->is_auto_calculated ?? false),
                ];
            })->values(),
        ]);
    }

    public function save(
        Company $company,
        FinancialAnnualPlan $plan,
        PlanExpenseRow $row,
        Request $request,
        PlanAllocationService $service
    ): JsonResponse {
        $this->authorizePlan($company, $plan);
        abort_unless((int) $row->plan_id === (int) $plan->id, 404);

        $validated = $request->validate([
            'month' => 'required|date',
            'allocations' => 'required|array|min:1',
            'allocations.*.business_unit_id' => 'required|integer|exists:business_units,id',
            'allocations.*.percentage' => 'required|numeric|min:0|max:100',
            'allocations.*.is_auto_calculated' => 'nullable|boolean',
        ]);

        // Only this company's own Business Units, each named once. Before, a
        // unit of another company was silently skipped and the screen still
        // said "saved", leaving the cell only partly allocated.
        $ownIds = $service->businessUnitsForCompany($company)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $sentIds = collect($validated['allocations'])->pluck('business_unit_id')->map(fn ($id) => (int) $id);

        if ($sentIds->contains(fn ($id) => ! in_array($id, $ownIds, true))) {
            return response()->json([
                'message' => 'One of the Business Units does not belong to this company.',
            ], 422);
        }
        if ($sentIds->count() !== $sentIds->unique()->count()) {
            return response()->json([
                'message' => 'A Business Unit can appear only once in an allocation.',
            ], 422);
        }

        $sum = collect($validated['allocations'])->sum(fn($allocation) => (float) $allocation['percentage']);
        if (abs($sum - 100) > 0.01) {
            return response()->json([
                'message' => 'Allocation percentages must total 100%.',
            ], 422);
        }

        $service->saveCell(
            $company,
            $plan,
            $row,
            Carbon::parse($validated['month'])->startOfMonth(),
            $validated['allocations']
        );

        return response()->json([
            'message' => 'Allocation saved successfully.',
        ]);
    }

    public function reset(
        Company $company,
        FinancialAnnualPlan $plan,
        PlanExpenseRow $row,
        Request $request,
        PlanAllocationService $service
    ): JsonResponse {
        $this->authorizePlan($company, $plan);
        abort_unless((int) $row->plan_id === (int) $plan->id, 404);

        $request->validate(['month' => 'required|date']);
        $service->resetCell($plan, $row->id, Carbon::parse($request->input('month'))->startOfMonth());

        return response()->json([
            'message' => 'Allocation reset successfully.',
        ]);
    }
}
