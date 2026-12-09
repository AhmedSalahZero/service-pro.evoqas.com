<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Roles & Permissions screen - the Company Admin decides, for every role and
 * every feature, who may view / create / edit / delete.
 * (Route access is limited to Company Admin / Super Admin by EnsureCompanyAccess.)
 */
class PermissionsController extends Controller
{
    public function index(Company $company)
    {
        $roles = [];
        foreach (PermissionService::ROLES as $role => $label) {
            $roles[] = [
                'key'    => $role,
                'label'  => $label,
                'matrix' => PermissionService::matrix($company->id, $role),
                'custom' => \App\Models\CompanyRolePermission::where('company_id', $company->id)->where('role', $role)->exists(),
            ];
        }

        return Inertia::render('Permissions/Index', [
            'company'  => ['id' => $company->id, 'name' => $company->name],
            'roles'    => $roles,
            'features' => collect(PermissionService::FEATURES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'actions'  => PermissionService::ACTIONS,
        ]);
    }

    public function update(Request $request, Company $company, string $role)
    {
        abort_unless(isset(PermissionService::ROLES[$role]), 404);

        $request->validate([
            'matrix'   => ['required', 'array'],
            'matrix.*' => ['array'],
        ]);

        PermissionService::save($company->id, $role, $request->input('matrix'));

        return back()->with('success', PermissionService::ROLES[$role] . ' permissions saved.');
    }

    public function reset(Company $company, string $role)
    {
        abort_unless(isset(PermissionService::ROLES[$role]), 404);

        PermissionService::reset($company->id, $role);

        return back()->with('success', PermissionService::ROLES[$role] . ' permissions reset to the defaults.');
    }
}
