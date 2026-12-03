<?php

namespace App\Services\Notifications;

use App\Models\Message;

interface NotificationDriver
{
    /** Deliver one outbox row. Throwing marks the row failed and retries it. */
    public function send(Message $message): void;
}
