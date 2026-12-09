<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A module switched off for a company is closed for that company's users,
 * not only hidden from the menu.   Usage:  ->middleware('module:contract_analysis')
 * The Super Admin is never blocked.
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();
        if (! $user || $user->is_super_admin) {
            return $next($request);
        }

        $company = $user->company;
        if (! $company || ! $company->hasModule($module)) {
            abort(403, 'This module is not enabled for your company.');
        }

        return $next($request);
    }
}
