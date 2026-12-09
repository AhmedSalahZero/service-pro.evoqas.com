<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\PricingCalculator;
use App\Models\PricingCalculatorLine;
use App\Models\PricingPlan;
use App\Services\Pricing\PlanCostSuggester;
use App\Services\Pricing\PricingEngine;
use App\Services\Pricing\PricingWorkbook;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Inertia\Inertia;

/**
 * Price Calculator - pricing plans (folders) and quick calculators.
 *
 * The browser sends the cost lines and the targets. The SERVER works out the
 * price (PricingEngine) - what the browser shows is only what the server returned.
 * Company walls and roles are enforced by the company.access middleware
 * (feature: price_calculator); every record is also looked up by company here.
 */
class PricingCalculatorController extends Controller
{
    public const FOREIGN_CURRENCIES = ['USD', 'EUR', 'SAR', 'AED', 'QAR', 'GBP'];

    /** Results that are amounts of money (shown again in another currency). */
    private const MONEY_KEYS = [
        'total_fixed_cost', 'price_ex_vat', 'price_inc_vat', 'price_per_day_ex_vat', 'price_per_day_inc_vat',
        'net_profit', 'net_profit_per_day',
        'sens_price_ex_vat', 'sens_price_inc_vat', 'sens_price_per_day_ex_vat', 'sens_price_per_day_inc_vat',
        'sens_net_profit', 'sens_net_profit_per_day',
    ];

    // ═══════════════════════════════════════════════════════════════════
    // PLANS + LIST
    // ═══════════════════════════════════════════════════════════════════

    public function index(Company $company)
    {
        $this->authorizeCompany($company);

        $plans = PricingPlan::where('company_id', $company->id)
            ->with(['calculators' => fn ($q) => $q->orderByDesc('id')])
            ->orderBy('name')
            ->get()
            ->map(fn ($p) => [
                'id'          => $p->id,
                'name'        => $p->name,
                'calculators' => $p->calculators->map(fn ($c) => $this->summary($c))->values(),
            ]);

        $loose = PricingCalculator::where('company_id', $company->id)
            ->whereNull('pricing_plan_id')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($c) => $this->summary($c))
            ->values();

        return Inertia::render('PriceCalculator/Index', [
            'company'  => $company->only(['id', 'name', 'currency']),
            'plans'    => $plans,
            'loose'    => $loose,
        ]);
    }

    public function storePlan(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255',
                Rule::unique('pricing_plans', 'name')->where('company_id', $company->id)],
        ], ['name.unique' => 'A pricing plan with this name already exists.']);

        PricingPlan::create([
            'company_id' => $company->id,
            'name'       => trim($data['name']),
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Pricing plan created.');
    }

    public function updatePlan(Request $request, Company $company, int $planId)
    {
        $this->authorizeCompany($company);

        $plan = PricingPlan::where('company_id', $company->id)->findOrFail($planId);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255',
                Rule::unique('pricing_plans', 'name')->where('company_id', $company->id)->ignore($plan->id)],
        ], ['name.unique' => 'A pricing plan with this name already exists.']);

        $plan->update(['name' => trim($data['name'])]);

        return back()->with('success', 'Pricing plan renamed.');
    }

    public function destroyPlan(Company $company, int $planId)
    {
        $this->authorizeCompany($company);

        $plan = PricingPlan::where('company_id', $company->id)->findOrFail($planId);

        if ($plan->calculators()->exists()) {
            return back()->withErrors(['plan' => 'This pricing plan still has calculators. Delete or move them first.']);
        }

        $plan->delete();

        return back()->with('success', 'Pricing plan deleted.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // CALCULATOR PAGE
    // ═══════════════════════════════════════════════════════════════════

    public function create(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $planId = (int) $request->query('plan', 0);
        if ($planId && ! PricingPlan::where('company_id', $company->id)->where('id', $planId)->exists()) {
            $planId = 0;
        }

        return $this->page($company, null, $planId ?: null);
    }

    public function edit(Company $company, int $calculatorId)
    {
        $this->authorizeCompany($company);

        $calc = PricingCalculator::where('company_id', $company->id)->with('lines')->findOrFail($calculatorId);

        return $this->page($company, $calc, $calc->pricing_plan_id);
    }

    private function page(Company $company, ?PricingCalculator $calc, ?int $planId)
    {
        $serviceItems = DB::table('service_items')
            ->join('service_categories', 'service_categories.id', '=', 'service_items.service_category_id')
            ->where('service_items.company_id', $company->id)
            ->where('service_items.is_active', true)
            ->orderBy('service_categories.category_name')->orderBy('service_items.item_name')
            ->get(['service_items.id', 'service_items.item_name', 'service_items.business_unit_name', 'service_categories.category_name'])
            ->map(fn ($r) => [
                'id'            => $r->id,
                'name'          => $r->item_name,
                'category'      => $r->category_name,
                'business_unit' => $r->business_unit_name,
            ]);

        $titles = DB::table('manpower_titles')
            ->leftJoin('manpower_departments', 'manpower_departments.id', '=', 'manpower_titles.manpower_department_id')
            ->where('manpower_titles.company_id', $company->id)
            ->orderBy('manpower_departments.department_name')->orderBy('manpower_titles.title_name')
            ->get(['manpower_titles.id', 'manpower_titles.title_name', 'manpower_departments.department_name'])
            ->map(fn ($r) => ['id' => $r->id, 'title_name' => $r->title_name, 'department' => $r->department_name]);

        $expenseItems = DB::table('expense_items')
            ->join('expense_categories', 'expense_categories.id', '=', 'expense_items.expense_category_id')
            ->where('expense_items.company_id', $company->id)
            ->where('expense_items.is_active', true)
            ->orderBy('expense_categories.category_name')->orderBy('expense_items.item_name')
            ->get(['expense_items.id', 'expense_items.item_name', 'expense_items.is_employee_expense',
                   'expense_categories.category_name', 'expense_categories.cost_center'])
            ->map(fn ($r) => [
                'id'          => $r->id,
                'name'        => $r->item_name,
                'category'    => $r->category_name,
                'cost_center' => $r->cost_center,
                'is_employee' => (bool) $r->is_employee_expense,
            ]);

        $days        = $calc ? (float) $calc->working_days_per_month : PlanCostSuggester::DEFAULT_WORKING_DAYS;
        $suggestions = (new PlanCostSuggester())->forCompany($company->id, $days);

        return Inertia::render('PriceCalculator/Calculator', [
            'company'      => $company->only(['id', 'name', 'currency']),
            'plans'        => PricingPlan::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'serviceItems' => $serviceItems,
            'titles'       => $titles,
            'expenseItems' => $expenseItems,
            'suggestions'  => $suggestions,
            'groups'       => PricingEngine::GROUPS,
            'currencies'   => self::FOREIGN_CURRENCIES,
            'defaultPlanId'=> $planId,
            'calculator'   => $calc ? $this->detail($calc) : null,
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════
    // CALCULATE (nothing is saved) / STORE / UPDATE / DELETE
    // ═══════════════════════════════════════════════════════════════════

    public function calculate(Request $request, Company $company): JsonResponse
    {
        $this->authorizeCompany($company);

        $data = $this->validated($request, $company);

        try {
            $result = $this->work($data);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['calculation' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'results'   => $result['results'],
            'lines'     => $result['lines'],
            'converted' => $this->converted($result['results'], $data),
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $this->validated($request, $company, true);

        try {
            $result = $this->work($data);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['calculation' => [$e->getMessage()]]], 422);
        }

        $calc = DB::transaction(function () use ($company, $data, $result, $request) {
            $calc = PricingCalculator::create(array_merge(
                $this->headerFields($company, $data),
                $result['results'],
                ['company_id' => $company->id, 'created_by' => $request->user()->id]
            ));
            $this->saveLines($calc, $result['lines']);
            return $calc;
        });

        return response()->json(['success' => true, 'id' => $calc->id, 'calculator' => $this->detail($calc->fresh('lines'))]);
    }

    public function update(Request $request, Company $company, int $calculatorId)
    {
        $this->authorizeCompany($company);

        $calc = PricingCalculator::where('company_id', $company->id)->findOrFail($calculatorId);
        $data = $this->validated($request, $company, true);

        try {
            $result = $this->work($data);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['calculation' => [$e->getMessage()]]], 422);
        }

        DB::transaction(function () use ($calc, $company, $data, $result) {
            $calc->update(array_merge($this->headerFields($company, $data), $result['results']));
            $calc->lines()->delete();
            $this->saveLines($calc, $result['lines']);
        });

        return response()->json(['success' => true, 'id' => $calc->id, 'calculator' => $this->detail($calc->fresh('lines'))]);
    }

    public function destroy(Company $company, int $calculatorId)
    {
        $this->authorizeCompany($company);

        $calc = PricingCalculator::where('company_id', $company->id)->findOrFail($calculatorId);
        $calc->delete();   // its lines go with it

        return back()->with('success', 'Calculator deleted.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // EXCEL
    // ═══════════════════════════════════════════════════════════════════

    /** Download a SAVED calculator. */
    public function export(Company $company, int $calculatorId)
    {
        $this->authorizeCompany($company);
        $calc = PricingCalculator::where('company_id', $company->id)->with(['lines', 'plan'])->findOrFail($calculatorId);
        $d    = $this->detail($calc);

        return $this->download($company, [
            'company'   => $company->name,
            'currency'  => $company->currency,
            'header'    => array_merge($d, ['pricing_plan_name' => $calc->plan->name ?? '']),
            'lines'     => $d['lines']->all(),
            'results'   => $d['results'],
            'converted' => $d['converted'],
        ]);
    }

    /** Download what is on the screen right now (nothing is saved). */
    public function exportDraft(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        $data = $this->validated($request, $company);

        try {
            $result = $this->work($data);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['calculation' => [$e->getMessage()]]], 422);
        }

        $planName = ! empty($data['pricing_plan_id'])
            ? PricingPlan::where('company_id', $company->id)->where('id', $data['pricing_plan_id'])->value('name')
            : '';
        $head = $this->headerFields($company, array_merge(['name' => 'Price calculation', 'calc_date' => now()->toDateString()], array_filter($data, fn ($v) => $v !== null && $v !== '')));

        return $this->download($company, [
            'company'   => $company->name,
            'currency'  => $company->currency,
            'header'    => array_merge($head, ['pricing_plan_name' => (string) $planName]),
            'lines'     => $result['lines'],
            'results'   => $result['results'],
            'converted' => $this->converted($result['results'], $data),
        ]);
    }

    private function download(Company $company, array $d)
    {
        $wb   = PricingWorkbook::build($d);
        $name = preg_replace('/[^\p{L}\p{N} ._-]+/u', '', (string) ($d['header']['name'] ?? 'Price calculation'));
        $name = trim(preg_replace('/\s+/', ' ', $name)) ?: 'Price calculation';
        $file = 'PriceCalc ' . mb_substr($name, 0, 60) . ' ' . now()->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(function () use ($wb) {
            (new Xlsx($wb))->save('php://output');
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    // ═══════════════════════════════════════════════════════════════════
    // PRIVATE
    // ═══════════════════════════════════════════════════════════════════

    private function authorizeCompany(Company $company): void
    {
        $user = auth()->user();
        if (! $user->is_super_admin && $user->company_id !== $company->id) {
            abort(403);
        }
    }

    private function validated(Request $request, Company $company, bool $forSave = false): array
    {
        $groups = array_keys(PricingEngine::GROUPS);
        $mine   = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company->id);

        $rules = [
            'name'                    => [$forSave ? 'required' : 'nullable', 'string', 'max:255'],
            'calc_date'               => [$forSave ? 'required' : 'nullable', 'date'],
            'pricing_plan_id'         => ['nullable', 'integer', $mine('pricing_plans')],
            'service_item_id'         => ['nullable', 'integer', $mine('service_items')],
            'service_nature'          => ['nullable', Rule::in(['retainer', 'job_order'])],
            'delivery_days'           => ['required', 'numeric', 'gt:0', 'max:100000'],
            'use_freelancer'          => ['nullable', 'boolean'],
            'working_days_per_month'  => ['nullable', 'numeric', 'min:1', 'max:31'],
            'corporate_tax_pct'       => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'net_profit_pct'          => ['nullable', 'numeric', 'min:0', 'max:99.99'],
            'vat_pct'                 => ['nullable', 'numeric', 'min:0', 'max:100'],
            'price_sensitivity_pct'   => ['nullable', 'numeric', 'gt:-100', 'max:1000'],
            'foreign_currency'        => ['nullable', Rule::in(self::FOREIGN_CURRENCIES)],
            'exchange_rate'           => ['nullable', 'numeric', 'gt:0', 'max:1000000', 'required_with:foreign_currency'],
            'lines'                   => [$forSave ? 'required' : 'nullable', 'array', $forSave ? 'min:1' : 'max:200', 'max:200'],
            'lines.*.line_group'      => ['required', Rule::in($groups)],
            'lines.*.label'           => ['required', 'string', 'max:255'],
            'lines.*.manpower_title_id'   => ['nullable', 'integer', $mine('manpower_titles')],
            'lines.*.expense_item_id'     => ['nullable', 'integer', $mine('expense_items')],
            'lines.*.quantity'            => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'lines.*.unit_cost'           => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'lines.*.pct_of_price'        => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.suggested_unit_cost' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
        ];

        $messages = [
            'delivery_days.required'     => 'Please enter the delivery days.',
            'delivery_days.gt'           => 'Delivery days must be more than zero.',
            'lines.required'             => 'Please add at least one cost line.',
            'lines.min'                  => 'Please add at least one cost line.',
            'exchange_rate.required_with'=> 'Please type the exchange rate.',
            'exchange_rate.gt'           => 'The exchange rate must be more than zero.',
        ];

        return $request->validate($rules, $messages);
    }

    /** Run the engine on validated input. Freelancer lines count only when "use freelancer" is on. */
    private function work(array $data): array
    {
        $useFreelancer = (bool) ($data['use_freelancer'] ?? false);

        $lines = collect($data['lines'] ?? [])
            ->reject(fn ($l) => $l['line_group'] === 'freelancer' && ! $useFreelancer)
            ->values()
            ->all();

        return PricingEngine::calculate($lines, [
            'delivery_days'        => $data['delivery_days'],
            'corporate_tax_pct'    => $data['corporate_tax_pct'] ?? 0,
            'net_profit_pct'       => $data['net_profit_pct'] ?? 0,
            'vat_pct'              => $data['vat_pct'] ?? 0,
            'price_sensitivity_pct'=> $data['price_sensitivity_pct'] ?? 0,
        ]);
    }

    private function converted(array $results, array $data): ?array
    {
        $cur  = $data['foreign_currency'] ?? null;
        $rate = (float) ($data['exchange_rate'] ?? 0);
        if (! $cur || $rate <= 0) {
            return null;
        }

        $out = ['currency' => $cur, 'rate' => $rate];
        foreach (self::MONEY_KEYS as $k) {
            $out[$k] = PricingEngine::convert((float) $results[$k], $rate);
        }
        return $out;
    }

    private function headerFields(Company $company, array $data): array
    {
        $item = null;
        if (! empty($data['service_item_id'])) {
            $item = DB::table('service_items')
                ->join('service_categories', 'service_categories.id', '=', 'service_items.service_category_id')
                ->where('service_items.company_id', $company->id)
                ->where('service_items.id', $data['service_item_id'])
                ->first(['service_items.item_name', 'service_items.business_unit_name', 'service_categories.category_name']);
        }

        $hasCurrency = ! empty($data['foreign_currency']);

        return [
            'pricing_plan_id'        => $data['pricing_plan_id'] ?? null,
            'name'                   => trim($data['name']),
            'calc_date'              => $data['calc_date'],
            'service_item_id'        => $item ? $data['service_item_id'] : null,
            'service_category_name'  => $item->category_name ?? null,
            'service_item_name'      => $item->item_name ?? null,
            'business_unit_name'     => $item->business_unit_name ?? null,
            'service_nature'         => $data['service_nature'] ?? null,
            'delivery_days'          => $data['delivery_days'],
            'use_freelancer'         => (bool) ($data['use_freelancer'] ?? false),
            'working_days_per_month' => $data['working_days_per_month'] ?? PlanCostSuggester::DEFAULT_WORKING_DAYS,
            'corporate_tax_pct'      => $data['corporate_tax_pct'] ?? 0,
            'net_profit_pct'         => $data['net_profit_pct'] ?? 0,
            'vat_pct'                => $data['vat_pct'] ?? 0,
            'price_sensitivity_pct'  => $data['price_sensitivity_pct'] ?? 0,
            'foreign_currency'       => $hasCurrency ? $data['foreign_currency'] : null,
            'exchange_rate'          => $hasCurrency ? $data['exchange_rate'] : null,
        ];
    }

    private function saveLines(PricingCalculator $calc, array $lines): void
    {
        foreach (array_values($lines) as $i => $l) {
            PricingCalculatorLine::create([
                'pricing_calculator_id' => $calc->id,
                'company_id'            => $calc->company_id,
                'line_group'            => $l['line_group'],
                'label'                 => trim($l['label']),
                'manpower_title_id'     => $l['manpower_title_id'] ?? null,
                'expense_item_id'       => $l['expense_item_id'] ?? null,
                'quantity'              => $l['quantity'],
                'unit_cost'             => $l['unit_cost'],
                'pct_of_price'          => $l['pct_of_price'],
                'fixed_cost'            => $l['fixed_cost'],
                'suggested_unit_cost'   => $l['suggested_unit_cost'] ?? null,
                'sort_order'            => $i,
            ]);
        }
    }

    private function summary(PricingCalculator $c): array
    {
        return [
            'id'                => $c->id,
            'name'              => $c->name,
            'calc_date'         => optional($c->calc_date)->format('Y-m-d'),
            'service_item_name' => $c->service_item_name,
            'delivery_days'     => $c->delivery_days,
            'price_ex_vat'      => $c->price_ex_vat,
            'price_inc_vat'     => $c->price_inc_vat,
            'net_profit'        => $c->net_profit,
            'net_profit_pct'    => $c->price_ex_vat > 0 ? round($c->net_profit / $c->price_ex_vat * 100, 2) : 0,
            'foreign_currency'  => $c->foreign_currency,
            'exchange_rate'     => $c->exchange_rate,
        ];
    }

    private function detail(PricingCalculator $c): array
    {
        $converted = null;
        if ($c->foreign_currency && $c->exchange_rate > 0) {
            $converted = ['currency' => $c->foreign_currency, 'rate' => $c->exchange_rate];
            foreach (self::MONEY_KEYS as $k) {
                $converted[$k] = PricingEngine::convert((float) $c->{$k}, (float) $c->exchange_rate);
            }
        }

        return array_merge($c->only([
            'id', 'pricing_plan_id', 'name', 'service_item_id', 'service_category_name', 'service_item_name',
            'business_unit_name', 'service_nature', 'delivery_days', 'use_freelancer', 'working_days_per_month',
            'corporate_tax_pct', 'net_profit_pct', 'vat_pct', 'price_sensitivity_pct',
            'foreign_currency', 'exchange_rate', 'total_pct_of_price',
        ]), [
            'calc_date' => optional($c->calc_date)->format('Y-m-d'),
            'results'   => $c->only(array_merge(self::MONEY_KEYS, ['sens_net_profit_pct', 'total_pct_of_price'])),
            'converted' => $converted,
            'lines'     => $c->lines->map(fn ($l) => $l->only([
                'line_group', 'label', 'manpower_title_id', 'expense_item_id',
                'quantity', 'unit_cost', 'pct_of_price', 'fixed_cost', 'suggested_unit_cost',
            ]))->values(),
        ]);
    }
}
