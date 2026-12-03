<?php

namespace App\Services\Notifications;

use App\Models\Message;

/** The portal inbox is the outbox itself, so delivering is a no-op. */
class PortalNotificationDriver implements NotificationDriver
{
    public function send(Message $message): void
    {
        // Nothing leaves the application: the row is the portal message.
    }
}
