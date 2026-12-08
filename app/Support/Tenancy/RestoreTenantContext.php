<?php

namespace App\Support\Tenancy;

use App\Models\School;
use Illuminate\Support\Facades\DB;

/**
 * Queue middleware: restore the tenant (school) context before a job runs.
 *
 * Queued jobs execute without the HTTP tenant middleware, so any tenant-scoped
 * query inside them would otherwise fail closed. Jobs expose their tenant via
 * tenantSchoolId() (raw read to bypass the tenant global scope); this middleware
 * sets the context for the duration of handle().
 */
class RestoreTenantContext
{
    public function handle(object $job, callable $next): void
    {
        $setByMiddleware = false;

        if (method_exists($job, 'tenantSchoolId')) {
            $schoolId = $job->tenantSchoolId();

            if ($schoolId !== null && ! app(TenantContext::class)->has()) {
                $school = School::query()->find($schoolId);

                if ($school !== null) {
                    app(TenantContext::class)->set($school);
                    $setByMiddleware = true;
                }
            }
        }

        try {
            $next($job);
        } finally {
            if ($setByMiddleware) {
                app(TenantContext::class)->clear();
            }
        }
    }

    /**
     * Resolve a school id from a job's message row without the tenant scope.
     */
    public static function schoolIdFromMessage(int $messageId): ?int
    {
        return DB::table('messages')->where('id', $messageId)->value('school_id');
    }
}
