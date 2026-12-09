<?php

namespace App\Http\Middleware;

use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One gate for every company screen (and the Loan Calculator).
 *
 *  1. Company isolation - a user may only enter their OWN company
 *     (the Super Admin may enter any company).
 *  2. Permissions - what the user's role may do on this feature
 *     (view / create / edit / delete), from the company's permission table.
 *     Super Admin and Company Admin may do everything.
 */
class EnsureCompanyAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }
        if ($user->is_super_admin) {
            return $next($request);
        }

        $company = $request->route('company');
        if ($company !== null) {
            $companyId = is_object($company) ? $company->getKey() : $company;
            if ((int) $user->company_id !== (int) $companyId) {
                abort(403, 'You do not have access to this company.');
            }
        }

        $feature = PermissionService::featureForRoute($request->route()->getName());
        if ($feature === null) {
            // a screen not listed in the permission table: Company Admin only
            if (! PermissionService::isAdmin($user)) {
                abort(403, 'You do not have permission to open this.');
            }
            return $next($request);
        }

        $action = PermissionService::actionForRequest($request);
        if (! PermissionService::can($user, $feature, $action)) {
            $verb = ['view' => 'open', 'create' => 'create', 'edit' => 'change', 'delete' => 'delete'][$action];
            $what = $feature === '_admin' ? 'Company Admin area' : (PermissionService::FEATURES[$feature] ?? $feature);
            abort(403, "Your role is not allowed to {$verb} this ({$what}). Ask your Company Admin.");
        }

        return $next($request);
    }
}
