<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\School;
use App\Services\NotificationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SendMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public int $messageId) {}

    public function handle(NotificationService $notifications): void
    {
        $this->ensureTenantContext();

        $notifications->deliver($this->messageId);
    }

    public function failed(?Throwable $exception): void
    {
        $this->ensureTenantContext();

        Message::query()->whereKey($this->messageId)->update([
            'status' => 'failed',
            'error' => Str::limit((string) $exception?->getMessage(), 500),
        ]);
    }

    /**
     * Queued jobs run without the HTTP tenant middleware, so restore the school
     * context from the message row (raw read avoids the tenant global scope)
     * before any tenant-scoped query runs.
     */
    private function ensureTenantContext(): void
    {
        if (app(TenantContext::class)->has()) {
            return;
        }

        $schoolId = DB::table('messages')->where('id', $this->messageId)->value('school_id');

        if ($schoolId === null) {
            return;
        }

        $school = School::query()->find($schoolId);

        if ($school !== null) {
            app(TenantContext::class)->set($school);
        }
    }
}
