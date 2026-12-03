<?php

namespace App\Services\Notifications;

use App\Models\Message;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class MailNotificationDriver implements NotificationDriver
{
    public function send(Message $message): void
    {
        if (blank($message->address)) {
            throw new RuntimeException('Aucune adresse e-mail pour ce destinataire.');
        }

        Mail::raw($message->body, function ($mail) use ($message) {
            $mail->to($message->address)->subject($message->subject ?: 'Message de l’école');
        });
    }
}
