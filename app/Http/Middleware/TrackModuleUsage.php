<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TrackModuleUsage
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $route = $request->route();

        if (! $route) {
            return $response;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (str_starts_with($middleware, 'module:')) {
                $module = substr($middleware, 7);
                $schoolId = $request->attributes->get('school_id') ?? optional($request->user()?->currentSchool)->id;

                // Fall back to the resolved school on the request.
                if (! $schoolId && app()->bound(TenantContext::class)) {
                    $schoolId = app(TenantContext::class)->school()?->id;
                }

                if ($schoolId) {
                    DB::table('module_usage')->upsert(
                        [
                            'school_id' => $schoolId,
                            'module' => $module,
                            'metric' => 'api_calls',
                            'count' => 1,
                            'period' => now()->toDateString(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ],
                        ['school_id', 'module', 'metric', 'period'],
                        ['count' => DB::raw('count + 1'), 'updated_at' => now()]
                    );
                }

                break;
            }
        }

        return $response;
    }
}
