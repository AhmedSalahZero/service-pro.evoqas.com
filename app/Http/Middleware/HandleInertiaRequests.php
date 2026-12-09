<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Models\Company;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user    = $request->user();
        $company = null;

        if ($user) {
            if (!$user->is_super_admin && $user->company_id) {
                // Regular user — load their own company
                $company = Company::find($user->company_id);
            } elseif ($user->is_super_admin) {
                // Super admin browsing inside a company URL
                // Matches: /companies/{id}  OR  /companies/{id}/anything
                $pathMatch = preg_match('/\/companies\/(\d+)(\/|$)/', $request->getPathInfo(), $matches);
                if ($pathMatch) {
                    $company = Company::find($matches[1]);
                }

                // Fallback: super admin on dashboard with ?company_id=X
                if (!$company && $request->query('company_id')) {
                    $company = Company::find($request->query('company_id'));
                }
            }
        }

        return [
            ...parent::share($request),

            'auth' => [
                'user' => $user ? [
                    'id'             => $user->id,
                    'name'           => $user->name,
                    'email'          => $user->email,
                    'role'           => $user->role,
                    'is_super_admin' => $user->is_super_admin,
                    'is_active'      => $user->is_active,
                    'company_id'     => $user->company_id,
                    'job_title'      => $user->job_title,
                    'theme'          => $user->theme,
                ] : null,
                // null = may do everything (Company Admin / Super Admin); otherwise feature => view/create/edit/delete flags
                'permissions' => $user ? \App\Services\PermissionService::forUser($user) : null,
            ],

            // Active company — gives Vue the enabled_modules list for sidebar
            // Named 'activeCompany' (not 'company') to avoid colliding with
            // controller page props that also pass a 'company' object
            'activeCompany' => $company ? [
                'id'              => $company->id,
                'name'            => $company->name,
                'enabled_modules' => $company->enabled_modules ?? [],
            ] : null,

            'flash' => [
                // Some controllers flash ->with('flash', ['success' => …]) instead of ->with('success', …); accept both.
                'success' => $request->session()->get('success') ?? $request->session()->get('flash.success'),
                'error'   => $request->session()->get('error') ?? $request->session()->get('flash.error'),
                // Set by the Sales / Expenses upload when the new file would replace earlier uploads.
                'replace_warning' => $request->session()->get('replace_warning'),
            ],
        ];
    }
}