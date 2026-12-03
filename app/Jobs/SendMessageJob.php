<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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
        $notifications->deliver($this->messageId);
    }

    public function failed(?Throwable $exception): void
    {
        Message::query()->whereKey($this->messageId)->update([
            'status' => 'failed',
            'error' => Str::limit((string) $exception?->getMessage(), 500),
        ]);
    }
}
