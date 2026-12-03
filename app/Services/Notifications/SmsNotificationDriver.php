<?php

namespace App\Services\Notifications;

use App\Models\Message;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Any HTTP SMS gateway: endpoint, token and sender come from services.sms. */
class SmsNotificationDriver implements NotificationDriver
{
    public function send(Message $message): void
    {
        $endpoint = config('services.sms.endpoint');

        if (blank($endpoint)) {
            throw new RuntimeException('Passerelle SMS non configurée (SMS_GATEWAY_URL).');
        }

        if (blank($message->address)) {
            throw new RuntimeException('Aucun numéro de téléphone pour ce destinataire.');
        }

        Http::withToken((string) config('services.sms.token'))
            ->acceptJson()
            ->post($endpoint, array_filter([
                'to' => $message->address,
                'sender' => config('services.sms.sender'),
                'message' => $message->body,
            ]))
            ->throw();
    }
}
