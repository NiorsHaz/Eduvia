<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gate that runs after ResolveSchool: the account must still be a member,
 * and the school must accept traffic. Runs after resolution but before route
 * binding, so an unreachable school never gets as far as loading its data.
 */
class EnsureSchoolAccess
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $school = $request->attributes->get('school') ?? $this->tenant->school();
        $user = $request->user();

        if (! $school instanceof School || ! $user) {
            return response()->json([
                'message' => 'Choose a school to continue.',
                'code' => 'school_required',
            ], 409);
        }

        if (! $this->isMember($user, $school)) {
            return response()->json([
                'message' => 'School not found.',
                'code' => 'school_not_found',
            ], 404);
        }

        switch ($school->status) {
            case 'suspended':
                return response()->json([
                    'message' => 'This school is suspended. Contact the administration.',
                    'code' => 'school_suspended',
                ], 403);

            case 'closed':
                return response()->json([
                    'message' => 'School not found.',
                    'code' => 'school_closed',
                ], 404);

            case 'read_only':
                // Reads stay available (reports, exports); writes do not.
                if (! $request->isMethodSafe()) {
                    return response()->json([
                        'message' => 'This school is read-only.',
                        'code' => 'school_read_only',
                    ], 403);
                }
                break;
        }

        return $next($request);
    }

    private function isMember($user, School $school): bool
    {
        if ($user->isPlatformAdmin()) {
            return true;
        }

        if ($user->schoolMemberships()
            ->where('school_id', $school->id)
            ->where('status', 'active')
            ->exists()) {
            return true;
        }

        // Transitional: one-school installs predate memberships for accounts
        // created after the migration (demo seeds, test factories).
        return config('tenancy.single_school_fallback')
            && School::onlyOneUsable()?->id === $school->id;
    }
}
