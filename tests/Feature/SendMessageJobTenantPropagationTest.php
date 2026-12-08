<?php

namespace Tests\Feature;

use App\Jobs\SendMessageJob;
use App\Models\Message;
use App\Models\School;
use App\Services\NotificationService;
use App\Support\Tenancy\RestoreTenantContext;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendMessageJobTenantPropagationTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_restores_tenant_context_via_middleware(): void
    {
        $school = School::first();
        $this->assertNotNull($school);

        app(TenantContext::class)->set($school);

        $message = Message::create([
            'channel' => 'portal',
            'recipient_type' => 'guardian',
            'recipient_id' => 1,
            'body' => 'Message de test',
            'status' => 'queued',
        ]);

        // Simulate a queue worker: no HTTP tenant middleware has run.
        app(TenantContext::class)->clear();

        $job = new SendMessageJob($message->id);
        $middleware = new RestoreTenantContext;

        $middleware->handle($job, function ($job) {
            $job->handle(app(NotificationService::class));
        });

        $this->assertSame('sent', $message->fresh()->status);
    }

    public function test_failed_restores_tenant_context_without_middleware(): void
    {
        $school = School::first();
        $this->assertNotNull($school);

        app(TenantContext::class)->set($school);

        $message = Message::create([
            'channel' => 'portal',
            'recipient_type' => 'guardian',
            'recipient_id' => 1,
            'body' => 'Message de test',
            'status' => 'queued',
        ]);

        app(TenantContext::class)->clear();

        $job = new SendMessageJob($message->id);
        $job->failed(new \RuntimeException('boom'));

        $this->assertSame('failed', $message->fresh()->status);
        $this->assertStringContainsString('boom', (string) $message->fresh()->error);
    }
}
