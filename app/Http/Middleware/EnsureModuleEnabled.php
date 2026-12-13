<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $school = app(TenantContext::class)->school();

        if ($school && ! $school->hasModule($module)) {
            return response()->json([
                'message' => "The {$module} module is not enabled for your school.",
                'code' => 'module_disabled',
            ], 403);
        }

        return $next($request);
    }
}
