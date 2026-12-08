<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\School;
use App\Services\NotificationService;
use App\Support\Tenancy\RestoreTenantContext;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Throwable;

class SendMessageJob extends Job
{
    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public int $messageId) {}

    public function handle(NotificationService $notifications): void
    {
        $notifications->deliver($this->messageId);
    }

    public function failed(?Throwable $exception): void
    {
        $schoolId = RestoreTenantContext::schoolIdFromMessage($this->messageId);

        if ($schoolId !== null && ! app(TenantContext::class)->has()) {
            $school = School::query()->find($schoolId);

            if ($school !== null) {
                app(TenantContext::class)->set($school);
            }
        }

        Message::query()->whereKey($this->messageId)->update([
            'status' => 'failed',
            'error' => Str::limit((string) $exception?->getMessage(), 500),
        ]);
    }

    /**
     * Expose the tenant for the queue middleware (raw read bypasses the
     * tenant global scope).
     */
    public function tenantSchoolId(): ?int
    {
        return RestoreTenantContext::schoolIdFromMessage($this->messageId);
    }
}
