<?php

namespace App\Services;

use App\Models\CompanyRolePermission;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Who may do what.
 *
 *  - Super Admin and Company Admin: everything, always (not editable).
 *  - Every other role: a table per company  role x feature x (view/create/edit/delete),
 *    edited by the Company Admin. Until a company changes it, the defaults below apply.
 */
class PermissionService
{
    public const ACTIONS = ['view', 'create', 'edit', 'delete'];

    /** Roles the Company Admin can configure. */
    public const ROLES = [
        'manager'       => 'Manager',
        'sales_manager' => 'Sales Manager',
        'analyst'       => 'Analyst',
        'viewer'        => 'Viewer',
    ];

    public const FEATURES = [
        'contracts'       => 'Contract Analysis',
        'sales'           => 'Sales Analysis',
        'expenses'        => 'Expenses Analysis',
        'profitability'   => 'Profitability',
        'plans'           => 'Financial Annual Plans',
        'projects'        => 'Projects & Tasks',
        'statistica'      => 'Statistica',
        'customer_credit' => 'Customer Appraisal',
        'loan_calculator' => 'Loan Calculator',
        'price_calculator'=> 'Price Calculator',
        'settings'        => 'Company Settings',
    ];

    /** Route-name prefix => feature.  '_admin' = Company Admin only. */
    private const ROUTE_FEATURES = [
        'company.contracts.'        => 'contracts',
        'company.sales.'            => 'sales',
        'company.expenses.'         => 'expenses',
        'company.profitability.'    => 'profitability',
        'company.plans.'            => 'plans',
        'api.company.plans.'        => 'plans',
        'company.projects.'         => 'projects',
        'company.statistica.'       => 'statistica',
        'company.customer-credit.'  => 'customer_credit',
        'company.price-calc.'       => 'price_calculator',
        'company.settings.'         => 'settings',
        'loan-engine.'              => 'loan_calculator',
        'company.permissions.'      => '_admin',
    ];

    /** POST routes that only run a report / calculation and save nothing = "view". */
    private const VIEW_ONLY_POSTS = [
        'company.contracts.store-report',
        'company.sales.store-report',
        'company.expenses.reports.run',
        'company.expenses.breakeven.calculate',
        'loan-engine.calculate',
        'loan-engine.export',
        'company.price-calc.calculate',
        'company.price-calc.export-draft',
    ];

    private static array $cache = [];

    // ── Route -> feature / action ────────────────────────────────────

    public static function featureForRoute(?string $routeName): ?string
    {
        foreach (self::ROUTE_FEATURES as $prefix => $feature) {
            if ($routeName !== null && str_starts_with($routeName, $prefix)) {
                return $feature;
            }
        }
        return null;
    }

    public static function actionForRequest(Request $request): string
    {
        $name   = (string) $request->route()?->getName();
        $method = $request->method();

        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) || in_array($name, self::VIEW_ONLY_POSTS, true)) {
            return 'view';
        }
        if ($method === 'DELETE') {
            return 'delete';
        }
        if (in_array($method, ['PUT', 'PATCH'], true)) {
            return 'edit';
        }
        // POST: adding something new = create, saving existing work = edit
        if ($name === 'company.customer-credit.save'
            || preg_match('/(\.store|\.store-note|\.store-entry|\.upload|\.import|\.create-modified)$/', $name)) {
            return 'create';
        }
        return 'edit';
    }

    // ── Defaults (what a company gets until it changes the table) ────

    public static function defaults(string $role, string $feature): array
    {
        $all  = ['view' => true, 'create' => true, 'edit' => true, 'delete' => true];
        $read = ['view' => true, 'create' => false, 'edit' => false, 'delete' => false];

        return match ($role) {
            'manager'       => $all,
            'analyst'       => $feature === 'settings' ? $read : ['view' => true, 'create' => true, 'edit' => true, 'delete' => false],
            'sales_manager' => in_array($feature, ['contracts', 'sales'], true) ? $all : $read,
            default         => $read,   // viewer and anything unknown
        };
    }

    // ── Reading the table ────────────────────────────────────────────

    /** Effective permissions of one role in one company: feature => [view,create,edit,delete]. */
    public static function matrix(int $companyId, string $role): array
    {
        $key = "$companyId|$role";
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $stored = CompanyRolePermission::where('company_id', $companyId)->where('role', $role)->get()->keyBy('feature');
        $out = [];
        foreach (array_keys(self::FEATURES) as $feature) {
            if ($row = $stored->get($feature)) {
                $out[$feature] = ['view' => $row->can_view, 'create' => $row->can_create, 'edit' => $row->can_edit, 'delete' => $row->can_delete];
            } else {
                $out[$feature] = self::defaults($role, $feature);
            }
        }
        return self::$cache[$key] = $out;
    }

    public static function isAdmin(User $user): bool
    {
        return $user->is_super_admin || $user->role === 'company_admin';
    }

    public static function can(User $user, string $feature, string $action): bool
    {
        if (self::isAdmin($user)) {
            return true;
        }
        if ($feature === '_admin' || ! $user->company_id || ! isset(self::ROLES[$user->role])) {
            return false;
        }
        return self::matrix((int) $user->company_id, $user->role)[$feature][$action] ?? false;
    }

    /** What the screens receive: null = everything allowed, else feature => flags. */
    public static function forUser(User $user): ?array
    {
        if (self::isAdmin($user)) {
            return null;
        }
        if (! $user->company_id || ! isset(self::ROLES[$user->role])) {
            return array_map(fn () => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false], self::FEATURES);
        }
        return self::matrix((int) $user->company_id, $user->role);
    }

    // ── Writing the table ────────────────────────────────────────────

    public static function save(int $companyId, string $role, array $matrix): void
    {
        foreach (array_keys(self::FEATURES) as $feature) {
            $f = $matrix[$feature] ?? [];
            $view = (bool) ($f['view'] ?? false);
            CompanyRolePermission::updateOrCreate(
                ['company_id' => $companyId, 'role' => $role, 'feature' => $feature],
                [
                    'can_view'   => $view,
                    // create/edit/delete make no sense without view
                    'can_create' => $view && (bool) ($f['create'] ?? false),
                    'can_edit'   => $view && (bool) ($f['edit'] ?? false),
                    'can_delete' => $view && (bool) ($f['delete'] ?? false),
                ]
            );
        }
        self::flush();
    }

    public static function reset(int $companyId, string $role): void
    {
        CompanyRolePermission::where('company_id', $companyId)->where('role', $role)->delete();
        self::flush();
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
