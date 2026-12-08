<?php

namespace App\Jobs;

use App\Support\Tenancy\RestoreTenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

abstract class Job implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Restore tenant context for every queued job before it runs.
     */
    public function middleware(): array
    {
        return [new RestoreTenantContext];
    }
}
