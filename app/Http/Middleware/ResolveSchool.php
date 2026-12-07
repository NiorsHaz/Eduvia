<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the request to exactly one school *before* route-model binding runs.
 *
 * Order: the X-School header (slug; numeric id only for platform admins), then
 * the host subdomain, then the account's default school, then its only active
 * membership. If several schools exist and none of those selects one, the
 * request is refused with 409 school_required — never a silent pick.
 *
 * A school id/slug the account may not open is answered 404, not 403, so the
 * response does not reveal that another school exists.
 */
class ResolveSchool
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        // A stale context from an earlier request must never leak into this one.
        $this->tenant->clear();

        $user = $request->user();

        // Signed-out routes (login, public identity) carry no tenant.
        if (! $user) {
            return $next($request);
        }

        $header = trim((string) $request->header((string) config('tenancy.header')));

        if ($header !== '') {
            $school = $this->matchHeader($header, $user);

            return $school && $this->canAccess($user, $school)
                ? $this->bind($request, $school, $next)
                : $this->notFound();
        }

        $host = $this->matchSubdomain($request);

        if ($host !== null) {
            return $this->canAccess($user, $host)
                ? $this->bind($request, $host, $next)
                : $this->notFound();
        }

        $school = $this->fromMembership($user) ?? $this->singleSchoolFallback();

        if (! $school) {
            return response()->json([
                'message' => 'Choose a school to continue.',
                'code' => 'school_required',
                'schools' => $user->activeSchools()->get()
                    ->map(fn (School $school) => [
                        'id' => $school->id,
                        'name' => $school->name,
                        'slug' => $school->slug,
                    ])->values(),
            ], 409);
        }

        return $this->bind($request, $school, $next);
    }

    private function matchHeader(string $value, $user): ?School
    {
        if (ctype_digit($value)) {
            return $user->isPlatformAdmin()
                ? School::query()->find((int) $value)
                : null;
        }

        return School::query()->where('slug', $value)->first();
    }

    private function matchSubdomain(Request $request): ?School
    {
        $base = (string) config('tenancy.domain');

        if ($base === '') {
            return null;
        }

        $host = strtolower($request->getHost());
        $suffix = '.'.strtolower($base);

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $label = substr($host, 0, -strlen($suffix));

        // Only one level: a.b.example.com is not a school host.
        if ($label === '' || str_contains($label, '.')) {
            return null;
        }

        return School::query()->where('slug', $label)->first();
    }

    /** The default school when it is still a membership, else the only one. */
    private function fromMembership($user): ?School
    {
        $memberships = $user->schoolMemberships()
            ->where('status', 'active')
            ->with('school')
            ->get()
            ->map(fn ($membership) => $membership->school)
            ->filter(fn (?School $school) => $school && $school->isResolvable())
            ->values();

        if ($memberships->isEmpty()) {
            return null;
        }

        $default = $memberships->firstWhere('id', $user->default_school_id);

        return $default ?? ($memberships->count() === 1 ? $memberships->first() : null);
    }

    private function singleSchoolFallback(): ?School
    {
        return config('tenancy.single_school_fallback') ? School::onlyOneUsable() : null;
    }

    private function canAccess($user, School $school): bool
    {
        // Suspended still resolves: EnsureSchoolAccess turns it into a 403.
        if (! $school->isResolvable()) {
            return false;
        }

        if ($user->isPlatformAdmin()) {
            return true;
        }

        return $user->schoolMemberships()
            ->where('school_id', $school->id)
            ->where('status', 'active')
            ->exists();
    }

    private function bind(Request $request, School $school, Closure $next): Response
    {
        $request->attributes->set('school', $school);
        $this->tenant->set($school);

        return $next($request);
    }

    private function notFound(): Response
    {
        return response()->json([
            'message' => 'School not found.',
            'code' => 'school_not_found',
        ], 404);
    }
}
