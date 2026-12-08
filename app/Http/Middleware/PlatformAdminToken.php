<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PlatformAdminToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('app.platform_admin_token', env('PLATFORM_ADMIN_TOKEN'));

        if ($expected === '' || ! hash_equals($expected, (string) $request->header('X-Platform-Token'))) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
