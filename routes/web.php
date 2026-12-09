<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserTaskController;
use App\Http\Controllers\StatisticaController;
use App\Http\Controllers\FinancialAnnualPlanController;
use App\Http\Controllers\PlanProjectionController;
use App\Http\Controllers\PlanStatusController;
use App\Http\Controllers\ContractAnalysisController;
use App\Http\Controllers\ContractDashboardController;
use App\Http\Controllers\ExpenseAnalysisController;
use App\Http\Controllers\ProfitabilityController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\CompanySettingsController;
use App\Http\Controllers\LoanEngineController;
use App\Http\Controllers\SalesAnalysisController;
use App\Http\Controllers\SalesDashboardController;
use App\Http\Controllers\CustomerCreditRatingController;
use App\Http\Controllers\PricingCalculatorController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\OtherRevenuesController;
use App\Http\Controllers\ManpowerController;
use App\Http\Controllers\ExpensesProjectionController;
use App\Http\Controllers\FixedAssetsController;
use App\Http\Controllers\OpeningBalancePlanController;
use App\Http\Controllers\PriorIncomeStatementController;
use App\Http\Controllers\FinancialResultsController;
use App\Http\Controllers\EnterActualsController;
use App\Http\Controllers\VarianceReportController;
use App\Http\Controllers\BUVarianceReportController;
use App\Http\Controllers\SalesDataEditorController;
use App\Http\Controllers\ExpenseDataEditorController;
use App\Http\Controllers\ContractDataEditorController;
use App\Http\Controllers\BusinessUnitPLController;
use App\Http\Controllers\CompanySubscriptionStatusController;
use App\Http\Controllers\PlanAllocationController;
use App\Http\Controllers\PermissionsController;

// ══════════════════════════════════════════════════════
// PUBLIC — Welcome / Login redirect
// ══════════════════════════════════════════════════════
Route::get('/', function () {
    if (auth()->check()) {
        if (auth()->user()->is_super_admin) {
            return redirect()->route('companies.index');
        }
        return redirect()->route('dashboard');
    }
    return redirect()->route('login');
});

// ══════════════════════════════════════════════════════
// AUTHENTICATED ROUTES
// ══════════════════════════════════════════════════════
Route::middleware(['auth', 'verified', 'subscription.active'])->group(function () {

    // ── Dashboard ──────────────────────────────────────
    Route::get('/dashboard', function () {
        $user = auth()->user();
        if ($user->is_super_admin && !request()->has('company_id')) {
            return redirect()->route('companies.index');
        }
        return app(DashboardController::class)->index(request());
    })->name('dashboard');

    // ── Profile ────────────────────────────────────────
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/',    [ProfileController::class, 'edit'])->name('edit');
        Route::patch('/',  [ProfileController::class, 'update'])->name('update');
        Route::delete('/', [ProfileController::class, 'destroy'])->name('destroy');
    });

    // ── Theme Toggle ───────────────────────────────────
    Route::post('/theme', function () {
        $theme = request('theme', 'dark');
        // Only the two real themes are accepted - anything else is refused and the saved theme is kept
        if (! in_array($theme, ['dark', 'light'], true)) {
            return response()->json(['message' => 'The theme must be dark or light.'], 422);
        }
        auth()->user()->update(['theme' => $theme]);
        return response()->json(['theme' => $theme]);
    })->name('theme.toggle');

    Route::get('/subscription/status', CompanySubscriptionStatusController::class)
        ->name('subscription.status');

    Route::prefix('api/companies/{company}/plans')->middleware(['company.access', 'module:financial_studies'])->name('api.company.plans.')->group(function () {
        Route::get('/{plan}/actuals/template/download', [EnterActualsController::class, 'downloadTemplate'])->name('actuals.template.download');
        Route::post('/{plan}/actuals/template/import',  [EnterActualsController::class, 'importTemplate'])  ->name('actuals.template.import');
        Route::get('/{plan}/allocations', [PlanAllocationController::class, 'overview'])->name('allocations.overview');
        Route::get('/{plan}/allocations/{row}', [PlanAllocationController::class, 'cell'])->name('allocations.cell');
        Route::post('/{plan}/allocations/{row}', [PlanAllocationController::class, 'save'])->name('allocations.save');
        Route::delete('/{plan}/allocations/{row}', [PlanAllocationController::class, 'reset'])->name('allocations.reset');
    });

    // ══════════════════════════════════════════════════════
    // SUPER ADMIN — Company Management
    // ══════════════════════════════════════════════════════
    Route::prefix('companies')->name('companies.')->group(function () {
        Route::get('/',                              [CompanyController::class, 'index'])->name('index');
        Route::get('/create',                        [CompanyController::class, 'create'])->name('create');
        Route::post('/',                             [CompanyController::class, 'store'])->name('store');
        Route::get('/{company}',                     [CompanyController::class, 'show'])->name('show');
        Route::get('/{company}/edit',                [CompanyController::class, 'edit'])->name('edit');
        Route::put('/{company}',                     [CompanyController::class, 'update'])->name('update');
        Route::delete('/{company}',                  [CompanyController::class, 'destroy'])->name('destroy');
        Route::patch('/{company}/toggle-active',     [CompanyController::class, 'toggleActive'])->name('toggle-active');
        Route::patch('/{company}/modules',           [CompanyController::class, 'updateModules'])->name('update-modules');
    });

    // ══════════════════════════════════════════════════════
    // SUPER ADMIN — User Management
    // ══════════════════════════════════════════════════════
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/',                              [UserController::class, 'index'])->name('index');
        Route::get('/create',                        [UserController::class, 'create'])->name('create');
        Route::post('/',                             [UserController::class, 'store'])->name('store');
        Route::get('/{user}/edit',                   [UserController::class, 'edit'])->name('edit');
        Route::put('/{user}',                        [UserController::class, 'update'])->name('update');
        Route::delete('/{user}',                     [UserController::class, 'destroy'])->name('destroy');
        Route::patch('/{user}/toggle-active',        [UserController::class, 'toggleActive'])->name('toggle-active');
    });

    // ══════════════════════════════════════════════════════
    // ALERTS
    // ══════════════════════════════════════════════════════
    Route::prefix('alerts')->name('alerts.')->group(function () {
        Route::get('/',                              [AlertController::class, 'index'])->name('index');
        Route::patch('/{alert}/read',                [AlertController::class, 'markRead'])->name('mark-read');
        Route::post('/mark-all-read',                [AlertController::class, 'markAllRead'])->name('mark-all-read');
        Route::delete('/{alert}',                    [AlertController::class, 'destroy'])->name('destroy');
        Route::get('/unread-count',                  [AlertController::class, 'unreadCount'])->name('unread-count');
    });

    // ══════════════════════════════════════════════════════
    // USER TASKS (personal — not company scoped)
    // ══════════════════════════════════════════════════════
    Route::prefix('tasks')->name('tasks.')->group(function () {
        Route::get('/badge-count',                   [UserTaskController::class, 'badgeCount'])->name('badge');
        Route::get('/',                              [UserTaskController::class, 'index'])->name('index');
        Route::post('/',                             [UserTaskController::class, 'store'])->name('store');
        Route::put('/{task}',                        [UserTaskController::class, 'update'])->name('update');
        Route::patch('/{task}/status',               [UserTaskController::class, 'updateStatus'])->name('status');
        Route::delete('/{task}',                     [UserTaskController::class, 'destroy'])->name('destroy');
    });

    // ── Loan Calculator (not company-scoped) ───────────
    Route::prefix('loan-engine')->middleware(['company.access', 'module:loan_calculator'])->name('loan-engine.')->group(function () {
        Route::get('/',                              [LoanEngineController::class, 'index'])->name('index');
        Route::post('/calculate',                    [LoanEngineController::class, 'calculate'])->name('calculate');
        Route::post('/export',                       [LoanEngineController::class, 'export'])->name('export');
    });

    // ══════════════════════════════════════════════════════
    // COMPANY-SCOPED ROUTES
    // prefix: /companies/{company}/...
    // name:    company.*
    // ══════════════════════════════════════════════════════
    Route::prefix('companies/{company}')->middleware('company.access')->name('company.')->group(function () {

        // ── Contract Analysis ──────────────────────────
        // Module: contract_analysis
        // URL:    /companies/{company}/contracts/...
        // Name:   company.contracts.*
        // ── Roles & Permissions (Company Admin only) ──────
        Route::prefix('permissions')->name('permissions.')->group(function () {
            Route::get('/',            [PermissionsController::class, 'index'])->name('index');
            Route::put('/{role}',      [PermissionsController::class, 'update'])->name('update');
            Route::delete('/{role}',   [PermissionsController::class, 'reset'])->name('reset');
        });

        Route::prefix('contracts')->middleware('module:contract_analysis')->name('contracts.')->group(function () {
            Route::get('/',                          [ContractDashboardController::class, 'dashboardPage'])->name('index');
            Route::get('/data',                      [ContractDashboardController::class, 'dashboardData'])->name('data');
            Route::get('/takeaway',                  [ContractDashboardController::class, 'takeaway'])->name('takeaway');
            Route::post('/notes',                    [ContractDashboardController::class, 'saveNote'])->name('store-note');
            Route::get('/notes',                     [ContractDashboardController::class, 'getNotes'])->name('get-notes');
            Route::put('/notes/{noteId}',            [ContractDashboardController::class, 'updateNote'])->name('update-note');
            Route::delete('/notes/{noteId}',         [ContractDashboardController::class, 'deleteNote'])->name('destroy-note');
            Route::get('/field-mapping',             [ContractAnalysisController::class, 'fieldMapping'])->name('field-mapping');
            Route::post('/field-mapping',            [ContractAnalysisController::class, 'saveFieldMapping'])->name('save-field-mapping');
            Route::get('/upload',                    [ContractAnalysisController::class, 'uploadPage'])->name('upload-page');
            Route::post('/upload',                   [ContractAnalysisController::class, 'processUpload'])->name('upload');
            Route::delete('/uploads/{upload}',       [ContractAnalysisController::class, 'deleteUpload'])->name('destroy-upload');
            Route::get('/template',                  [ContractAnalysisController::class, 'downloadTemplate'])->name('template');
            Route::get('/reports',                   [ContractAnalysisController::class, 'reportsPage'])->name('reports');
            Route::post('/reports',                  [ContractAnalysisController::class, 'runReport'])->name('store-report');
            Route::get('/reports/export',            [ContractAnalysisController::class, 'exportReport'])->name('export-report');
            Route::get('/edit-data',         [ContractDataEditorController::class, 'index'])->name('edit-data');
            Route::patch('/edit-data/{row}', [ContractDataEditorController::class, 'update'])->name('edit-data.update');
        });

        // ── Sales Analysis ─────────────────────────────
        // Module: sales_analysis
        // URL:    /companies/{company}/sales/...
        // Name:   company.sales.*
        Route::prefix('sales')->middleware('module:sales_analysis')->name('sales.')->group(function () {
            Route::get('/',                          [SalesDashboardController::class, 'dashboardPage'])->name('index');
            Route::get('/data',                      [SalesDashboardController::class, 'dashboardData'])->name('data');
            Route::get('/takeaway',                  [SalesDashboardController::class, 'takeaway'])->name('takeaway');
            Route::post('/notes',                    [SalesDashboardController::class, 'saveNote'])->name('store-note');
            Route::get('/notes',                     [SalesDashboardController::class, 'getNotes'])->name('get-notes');
            Route::put('/notes/{noteId}',            [SalesDashboardController::class, 'updateNote'])->name('update-note');
            Route::delete('/notes/{noteId}',         [SalesDashboardController::class, 'deleteNote'])->name('destroy-note');
            Route::get('/field-mapping',             [SalesAnalysisController::class, 'fieldMapping'])->name('field-mapping');
            Route::post('/field-mapping',            [SalesAnalysisController::class, 'saveFieldMapping'])->name('save-field-mapping');
            Route::get('/upload',                    [SalesAnalysisController::class, 'uploadPage'])->name('upload-page');
            Route::post('/upload',                   [SalesAnalysisController::class, 'processUpload'])->name('upload');
            Route::delete('/uploads/{upload}',       [SalesAnalysisController::class, 'deleteUpload'])->name('destroy-upload');
            Route::get('/template',                  [SalesAnalysisController::class, 'downloadTemplate'])->name('template');
            Route::get('/reports',                   [SalesAnalysisController::class, 'reportsPage'])->name('reports');
            Route::post('/reports',                  [SalesAnalysisController::class, 'runReport'])->name('store-report');
            Route::get('/reports/export',            [SalesAnalysisController::class, 'exportReport'])->name('export-report');
            Route::get('/edit-data',                 [SalesDataEditorController::class, 'index'])->name('edit-data');
            Route::patch('/edit-data/{row}',         [SalesDataEditorController::class, 'update'])->name('edit-data.update');
        });

        // ── Expenses Analysis ──────────────────────────
        // Module: expenses_analysis
        // URL:    /companies/{company}/expenses/...
        // Name:   company.expenses.*
        Route::prefix('expenses')->middleware('module:expenses_analysis')->name('expenses.')->group(function () {
            Route::get('/',                          [ExpenseAnalysisController::class, 'uploadPage'])->name('index');
            Route::get('/dashboard',                 [ExpenseAnalysisController::class, 'dashboardPage'])->name('dashboard');
            Route::get('/reports',                   [ExpenseAnalysisController::class, 'reportsPage'])->name('reports');
            Route::get('/breakeven',                 [ExpenseAnalysisController::class, 'breakevenPage'])->name('breakeven');
            Route::post('/breakeven/calculate',      [ExpenseAnalysisController::class, 'breakevenCalculate'])->name('breakeven.calculate');
            Route::post('/upload',                   [ExpenseAnalysisController::class, 'processUpload'])->name('upload');
            Route::delete('/uploads/{uploadId}',     [ExpenseAnalysisController::class, 'deleteUpload'])->name('destroy-upload');
            Route::get('/template',                  [ExpenseAnalysisController::class, 'downloadTemplate'])->name('template');
            Route::get('/dashboard-data',            [ExpenseAnalysisController::class, 'dashboardData'])->name('dashboard-data');
            Route::post('/notes',                    [ExpenseAnalysisController::class, 'saveNote'])->name('store-note');
            Route::get('/notes',                     [ExpenseAnalysisController::class, 'getNotes'])->name('get-notes');
            Route::put('/notes/{noteId}',            [ExpenseAnalysisController::class, 'updateNote'])->name('update-note');
            Route::delete('/notes/{noteId}',         [ExpenseAnalysisController::class, 'deleteNote'])->name('destroy-note');
            Route::get('/insights',                  [ExpenseAnalysisController::class, 'insights'])->name('insights');
            Route::post('/reports/run',              [ExpenseAnalysisController::class, 'runReport'])->name('reports.run');
            Route::get('/export-report',             [ExpenseAnalysisController::class, 'exportReport'])->name('export-report');
            Route::get('/edit-data',                 [ExpenseDataEditorController::class, 'index'])->name('edit-data');
            Route::patch('/edit-data/{row}',         [ExpenseDataEditorController::class, 'update'])->name('edit-data.update');
        });

        // ── Profitability ──────────────────────────────
        // Module: profitability
        Route::prefix('profitability')->middleware('module:profitability')->name('profitability.')->group(function () {
            Route::get('/',                          [ProfitabilityController::class, 'dashboardPage'])->name('index');
            Route::get('/mapping',                   [ProfitabilityController::class, 'mappingPage'])->name('mapping');
            Route::post('/mapping',                  [ProfitabilityController::class, 'saveMappings'])->name('save-mappings');
            Route::get('/data',                      [ProfitabilityController::class, 'dashboardData'])->name('data');
            Route::post('/manual-input',             [ProfitabilityController::class, 'saveManualInput'])->name('manual-input');
            Route::get('/insights',                  [ProfitabilityController::class, 'insights'])->name('insights');
            Route::post('/notes',                    [ProfitabilityController::class, 'saveNote'])->name('store-note');
            Route::get('/notes',                     [ProfitabilityController::class, 'getNotes'])->name('get-notes');
            Route::put('/notes/{noteId}',            [ProfitabilityController::class, 'updateNote'])->name('update-note');
            Route::delete('/notes/{noteId}',         [ProfitabilityController::class, 'deleteNote'])->name('destroy-note');
        });

    
        // ── Financial Annual Plan ──────────────────────
        // Module: financial_annual_plan
        // URL:    /companies/{company}/plans/...
        // Name:   company.plans.*
        Route::prefix('plans')->middleware('module:financial_studies')->name('plans.')->group(function () {

            // ── Plan Index / Create / Store ───────────────────────
            // Full name: company.plans.index / .create / .store
            Route::get('/',       [FinancialAnnualPlanController::class, 'index']) ->name('index');
            Route::get('/create', [FinancialAnnualPlanController::class, 'create'])->name('create');
            Route::post('/',      [FinancialAnnualPlanController::class, 'store']) ->name('store');

            // ── Plan Edit / Update / Delete / Activate ────────────
            // Full name: company.plans.edit / .update / .destroy / .activate
            Route::get('/{plan}/edit',       [FinancialAnnualPlanController::class, 'edit'])     ->name('edit');
            Route::put('/{plan}',            [FinancialAnnualPlanController::class, 'update'])   ->name('update');
            Route::delete('/{plan}',         [FinancialAnnualPlanController::class, 'destroy'])  ->name('destroy');
            Route::patch('/{plan}/activate', [FinancialAnnualPlanController::class, 'setActive'])->name('activate');

            // ── Create Modified Plan (Q1 / Q2 / Q3) ──────────────
            // Full name: company.plans.create-modified
            // POST to a master plan ID — creates the next modified child (Q1, Q2, or Q3)
            Route::post('/{plan}/create-modified', [FinancialAnnualPlanController::class, 'createModifiedPlan'])->name('create-modified');

            // ── Planning Status Pages ─────────────────────────────
            // Full name: company.plans.customers.status
            Route::get('/{plan}/customers/status',
                [PlanStatusController::class, 'customerStatus'])    ->name('customers.status');

            // Full name: company.plans.service-items.status
            Route::get('/{plan}/service-items/status',
                [PlanStatusController::class, 'serviceItemStatus']) ->name('service-items.status');

            // ── Sales Projections — By Customer ───────────────────
            // Full name: company.plans.projection.customer / .projection.customer.save
            Route::get( '/{plan}/projection/customer/{customer}',
                [PlanProjectionController::class, 'customerProjection'])     ->name('projection.customer');
            Route::post('/{plan}/projection/customer/{customer}',
                [PlanProjectionController::class, 'saveCustomerProjection']) ->name('projection.customer.save');

            // ── Sales Projections — New Customer Slots ────────────
            // Full name: company.plans.projection.new-customer / .projection.new-customer.save
            Route::get( '/{plan}/projection/new-customer/{slot}',
                [PlanProjectionController::class, 'newCustomerProjection'])     ->name('projection.new-customer');
            Route::post('/{plan}/projection/new-customer/{slot}',
                [PlanProjectionController::class, 'saveNewCustomerProjection']) ->name('projection.new-customer.save');

            // ── Sales Projections — By Service Item ───────────────
            // Full name: company.plans.projection.service-item / .projection.service-item.save
            Route::get( '/{plan}/projection/service-item/{serviceItem}',
                [PlanProjectionController::class, 'serviceItemProjection'])     ->name('projection.service-item');
            Route::post('/{plan}/projection/service-item/{serviceItem}',
                [PlanProjectionController::class, 'saveServiceItemProjection']) ->name('projection.service-item.save');

            // ── Other Revenues ────────────────────────────────────
            // Full name: company.plans.other-revenues / .other-revenues.save
            Route::get( '/{plan}/other-revenues', [OtherRevenuesController::class, 'index'])->name('other-revenues');
            Route::post('/{plan}/other-revenues', [OtherRevenuesController::class, 'save']) ->name('other-revenues.save');

            // ── Manpower ──────────────────────────────────────────
            // Full name: company.plans.manpower.index / .manpower.save / .manpower.calculate
            Route::prefix('/{plan}/manpower')->name('manpower.')->group(function () {
                Route::get('/',           [ManpowerController::class, 'index'])    ->name('index');
                Route::post('/',          [ManpowerController::class, 'save'])     ->name('save');
                Route::post('/calculate', [ManpowerController::class, 'calculate'])->name('calculate');
            });

            // ── Expenses Projection ───────────────────────────────
            // Full name: company.plans.expenses / .expenses.save / .expenses.calculate
            Route::get( '/{plan}/expenses',           [ExpensesProjectionController::class, 'index'])    ->name('expenses');
            Route::post('/{plan}/expenses',           [ExpensesProjectionController::class, 'save'])     ->name('expenses.save');
            Route::post('/{plan}/expenses/calculate', [ExpensesProjectionController::class, 'calculate'])->name('expenses.calculate');

            // ── Fixed Assets ──────────────────────────────────────
            // Full name: company.plans.fixed-assets.general / .per-employee / etc.
            Route::prefix('/{plan}/fixed-assets')->name('fixed-assets.')->group(function () {

                // Full name: company.plans.fixed-assets.general / .general.save / .general.calculate
                Route::get( '/general',            [FixedAssetsController::class, 'generalIndex'])    ->name('general');
                Route::post('/general',            [FixedAssetsController::class, 'generalSave'])     ->name('general.save');
                Route::post('/general/calculate',  [FixedAssetsController::class, 'generalCalculate'])->name('general.calculate');

                // Full name: company.plans.fixed-assets.per-employee / .per-employee.save / .per-employee.calculate
                Route::get( '/per-employee',           [FixedAssetsController::class, 'perEmployeeIndex'])    ->name('per-employee');
                Route::post('/per-employee',           [FixedAssetsController::class, 'perEmployeeSave'])     ->name('per-employee.save');
                Route::post('/per-employee/calculate', [FixedAssetsController::class, 'perEmployeeCalculate'])->name('per-employee.calculate');
            });

            // ── Opening Balances ──────────────────────────────────
            // Full name: company.plans.opening-balance / .opening-balance.save
            // Last 12 months income statement (optional) — Full name: company.plans.prior-income-statement / .save / .delete
            Route::get(   '/{plan}/prior-income-statement', [PriorIncomeStatementController::class, 'index'])  ->name('prior-income-statement');
            Route::post(  '/{plan}/prior-income-statement', [PriorIncomeStatementController::class, 'store'])  ->name('prior-income-statement.save');
            Route::delete('/{plan}/prior-income-statement', [PriorIncomeStatementController::class, 'destroy'])->name('prior-income-statement.delete');

            Route::get( '/{plan}/opening-balance', [OpeningBalancePlanController::class, 'index'])->name('opening-balance');
            Route::post('/{plan}/opening-balance', [OpeningBalancePlanController::class, 'store'])->name('opening-balance.save');

            // ── Financial Results ─────────────────────────────────
            // Full name: company.plans.results / .results.cash-policy
            Route::get( '/{plan}/results',             [FinancialResultsController::class, 'index'])          ->name('results');
            Route::post('/{plan}/results/cash-policy', [FinancialResultsController::class, 'saveCashPolicy']) ->name('results.cash-policy');

            // ── Enter Actuals ─────────────────────────────────────
            // Full name: company.plans.actuals / .actuals.save
            Route::get( '/{plan}/actuals', [EnterActualsController::class, 'index'])->name('actuals');
            Route::post('/{plan}/actuals', [EnterActualsController::class, 'save']) ->name('actuals.save');
            Route::get( '/{plan}/actuals/template/download', [EnterActualsController::class, 'downloadTemplate'])->name('actuals.template.download');
            Route::post('/{plan}/actuals/template/import',   [EnterActualsController::class, 'importTemplate'])  ->name('actuals.template.import');

            // ── Variance Report ───────────────────────────────────
            // Full name: company.plans.variance / .variance-note
            Route::get( '/{plan}/variance',      [VarianceReportController::class, 'index'])   ->name('variance');
            Route::post('/{plan}/variance-note', [VarianceReportController::class, 'saveNote'])->name('variance-note');
            Route::get( '/{plan}/bu-variance',   [BUVarianceReportController::class, 'index']) ->name('bu-variance');

            // ── Financial Results Export ──────────────────────────
            // Full name: company.plans.results.export
            
           Route::get('/{plan}/results/export', [FinancialResultsController::class, 'export'])
                ->name('results.export');

            // ── Business Unit P&L ─────────────────────────────────────────────
            // Full name: company.plans.bu-pl / .bu-pl.allocation
            Route::get( '/{plan}/bu-pl',            [BusinessUnitPLController::class, 'index'])          ->name('bu-pl');
            Route::post('/{plan}/bu-pl/allocation', [BusinessUnitPLController::class, 'saveAllocation']) ->name('bu-pl.allocation');
 

        }); // end plans

        // ── Projects & Tasks ───────────────────────────
        // Module: projects_tasks
        Route::prefix('projects')->middleware('module:projects_tasks')->name('projects.')->group(function () {
            Route::get('/',                              [ProjectController::class, 'index'])->name('index');
            Route::post('/',                             [ProjectController::class, 'store'])->name('store');
            Route::post('/cost-rates',                   [ProjectController::class, 'saveCostRates'])->name('cost-rates');
            Route::get('/{project}',                     [ProjectController::class, 'show'])->name('show');
            Route::put('/{project}',                     [ProjectController::class, 'update'])->name('update');
            Route::delete('/{project}',                  [ProjectController::class, 'destroy'])->name('destroy');
            Route::get('/{project}/refresh',             [ProjectController::class, 'refresh'])->name('refresh');
            Route::post('/{project}/tasks',              [ProjectController::class, 'storeTask'])->name('store-task');
            Route::put('/{project}/tasks/{task}',        [ProjectController::class, 'updateTask'])->name('update-task');
            Route::delete('/{project}/tasks/{task}',     [ProjectController::class, 'destroyTask'])->name('destroy-task');
            Route::post('/{project}/tasks/{task}/logs',  [ProjectController::class, 'storeLog'])->name('store-log');
            Route::delete('/{project}/tasks/{task}/logs/{log}', [ProjectController::class, 'destroyLog'])->name('destroy-log');
            Route::post('/{project}/tasks/reorder',      [ProjectController::class, 'reorderTasks'])->name('reorder-tasks');
            Route::post('/{project}/expenses',           [ProjectController::class, 'storeExpense'])->name('store-expense');
            Route::delete('/{project}/expenses/{expense}',[ProjectController::class, 'destroyExpense'])->name('destroy-expense');
        });

        // ── Statistica ─────────────────────────────────
        // Module: statistica
        Route::prefix('statistica')->middleware('module:statistica')->name('statistica.')->group(function () {
            Route::get('/',                              [StatisticaController::class, 'index'])->name('index');
            Route::post('/',                             [StatisticaController::class, 'store'])->name('store');
            Route::get('/compare',                       [StatisticaController::class, 'compare'])->name('compare');
            Route::get('/template',                      [StatisticaController::class, 'downloadTemplate'])->name('template');
            Route::get('/{seriesId}',                    [StatisticaController::class, 'show'])->name('show');
            Route::put('/{seriesId}',                    [StatisticaController::class, 'update'])->name('update');
            Route::delete('/{seriesId}',                 [StatisticaController::class, 'destroy'])->name('destroy');
            Route::post('/{seriesId}/entries',           [StatisticaController::class, 'storeEntry'])->name('store-entry');
            Route::put('/{seriesId}/entries/{entryId}',  [StatisticaController::class, 'updateEntry'])->name('update-entry');
            Route::post('/{seriesId}/bulk-delete',       [StatisticaController::class, 'bulkDeleteEntries'])->name('bulk-delete-entries');
            Route::delete('/{seriesId}/entries/{entryId}',[StatisticaController::class, 'destroyEntry'])->name('destroy-entry');
            Route::post('/{seriesId}/import',            [StatisticaController::class, 'importCsv'])->name('import');
        });

        // ── Customer Credit Rating ─────────────────────
        // Module: customer_rating
        Route::prefix('tools/customer-credit')->middleware('module:customer_rating')->name('customer-credit.')->group(function () {
            Route::get('/',                              [CustomerCreditRatingController::class, 'index'])->name('index');
            Route::post('/save',                         [CustomerCreditRatingController::class, 'save'])->name('save');
            Route::get('/{sessionId}',                   [CustomerCreditRatingController::class, 'loadSession'])->name('load');
            Route::delete('/{sessionId}',                [CustomerCreditRatingController::class, 'destroy'])->name('destroy');
            Route::get('/{sessionId}/export',            [CustomerCreditRatingController::class, 'export'])->name('export');
        });

        // ── Price Calculator ───────────────────────────
        // Module: price_calculator
        // URL:  /companies/{company}/tools/price-calculator/...
        // Name: company.price-calc.*
        Route::prefix('tools/price-calculator')->middleware('module:price_calculator')->name('price-calc.')->group(function () {
            Route::get('/',                      [PricingCalculatorController::class, 'index'])->name('index');
            Route::post('/plans',                [PricingCalculatorController::class, 'storePlan'])->name('plans.store');
            Route::put('/plans/{planId}',        [PricingCalculatorController::class, 'updatePlan'])->whereNumber('planId')->name('plans.update');
            Route::delete('/plans/{planId}',     [PricingCalculatorController::class, 'destroyPlan'])->whereNumber('planId')->name('plans.destroy');
            Route::get('/create',                [PricingCalculatorController::class, 'create'])->name('create');
            Route::post('/calculate',            [PricingCalculatorController::class, 'calculate'])->name('calculate');
            Route::post('/export',               [PricingCalculatorController::class, 'exportDraft'])->name('export-draft');
            Route::post('/',                     [PricingCalculatorController::class, 'store'])->name('store');
            Route::get('/{calculatorId}/export', [PricingCalculatorController::class, 'export'])->whereNumber('calculatorId')->name('export');
            Route::get('/{calculatorId}/edit',   [PricingCalculatorController::class, 'edit'])->whereNumber('calculatorId')->name('edit');
            Route::put('/{calculatorId}',        [PricingCalculatorController::class, 'update'])->whereNumber('calculatorId')->name('update');
            Route::delete('/{calculatorId}',     [PricingCalculatorController::class, 'destroy'])->whereNumber('calculatorId')->name('destroy');
        });

        // ── Company Settings ───────────────────────────
        // URL:  /companies/{company}/settings/...
        // Name: company.settings.*
        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/', [CompanySettingsController::class, 'index'])->name('index');

            // Customers
            // IMPORTANT: static 'import' route must come before {customer} wildcard
            Route::post('/customers/import',                         [CompanySettingsController::class, 'importCustomers'])->name('customers.import');
            Route::post('/customers',                                [CompanySettingsController::class, 'storeCustomer'])->name('customers.store');
            Route::put('/customers/{customer}',                      [CompanySettingsController::class, 'updateCustomer'])->name('customers.update');
            Route::delete('/customers/{customer}',                   [CompanySettingsController::class, 'destroyCustomer'])->name('customers.destroy');

            // Company Services — Categories
            Route::post('/service-categories',                       [CompanySettingsController::class, 'storeServiceCategory'])->name('service-categories.store');
            Route::put('/service-categories/{category}',             [CompanySettingsController::class, 'updateServiceCategory'])->name('service-categories.update');
            Route::delete('/service-categories/{category}',          [CompanySettingsController::class, 'destroyServiceCategory'])->name('service-categories.destroy');

            // Company Services — Items
            Route::post('/service-categories/{category}/items',      [CompanySettingsController::class, 'storeServiceItem'])->name('service-items.store');
            Route::put('/service-items/{item}',                      [CompanySettingsController::class, 'updateServiceItem'])->name('service-items.update');
            Route::delete('/service-items/{item}',                   [CompanySettingsController::class, 'destroyServiceItem'])->name('service-items.destroy');

            // Manpower — Departments
            Route::post('/departments',                              [CompanySettingsController::class, 'storeDepartment'])->name('departments.store');
            Route::put('/departments/{department}',                  [CompanySettingsController::class, 'updateDepartment'])->name('departments.update');
            Route::delete('/departments/{department}',               [CompanySettingsController::class, 'destroyDepartment'])->name('departments.destroy');

            // Manpower — Titles
            Route::post('/titles',                                   [CompanySettingsController::class, 'storeTitle'])->name('titles.store');
            Route::put('/titles/{title}',                            [CompanySettingsController::class, 'updateTitle'])->name('titles.update');
            Route::delete('/titles/{title}',                         [CompanySettingsController::class, 'destroyTitle'])->name('titles.destroy');

            // Costs & Expenses — Categories
            Route::post('/expense-categories',                       [CompanySettingsController::class, 'storeExpenseCategory'])->name('expense-categories.store');
            Route::put('/expense-categories/{category}',             [CompanySettingsController::class, 'updateExpenseCategory'])->name('expense-categories.update');
            Route::delete('/expense-categories/{category}',          [CompanySettingsController::class, 'destroyExpenseCategory'])->name('expense-categories.destroy');

            // Costs & Expenses — Items
            Route::post('/expense-categories/{category}/items',      [CompanySettingsController::class, 'storeExpenseItem'])->name('expense-items.store');
            Route::put('/expense-items/{item}',                      [CompanySettingsController::class, 'updateExpenseItem'])->name('expense-items.update');
            Route::delete('/expense-items/{item}',                   [CompanySettingsController::class, 'destroyExpenseItem'])->name('expense-items.destroy');

            // Fixed Assets (Company Settings — not Plan)
            Route::post('/fixed-assets',                             [CompanySettingsController::class, 'storeFixedAsset'])->name('fixed-assets.store');
            Route::put('/fixed-assets/{asset}',                      [CompanySettingsController::class, 'updateFixedAsset'])->name('fixed-assets.update');
            Route::delete('/fixed-assets/{asset}',                   [CompanySettingsController::class, 'destroyFixedAsset'])->name('fixed-assets.destroy');

            // Customer Credit Rating — unified criteria
            Route::post('/customer-credit/criteria',                 [CompanySettingsController::class, 'saveCustomerCreditCriteria'])->name('customer-credit.criteria');
        });

    }); // end company-scoped routes

}); // end auth middleware

require __DIR__.'/auth.php';