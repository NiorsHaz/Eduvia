<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Rules\TenantExists;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommunicationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function templates()
    {
        return $this->notifications->templates();
    }

    public function storeTemplate(Request $request)
    {
        $template = $this->notifications->storeTemplate(
            $request->validate($this->templateRules(true)),
            $request->user()
        );

        return response()->json($this->notifications->templatePayload($template), 201);
    }

    public function updateTemplate(Request $request, MessageTemplate $template)
    {
        $template = $this->notifications->updateTemplate($template, $request->validate($this->templateRules(false, $template)), $request->user());

        return $this->notifications->templatePayload($template);
    }

    public function approveTemplate(Request $request, MessageTemplate $template)
    {
        $template = $this->notifications->approveTemplate($template, $request->user());

        return $this->notifications->templatePayload($template);
    }

    public function outbox(Request $request)
    {
        return $this->notifications->messages([
            'status' => $request->input('status'),
            'channel' => $request->input('channel'),
            'q' => $request->input('q'),
        ]);
    }

    public function retry(Request $request, Message $message)
    {
        return $this->notifications->messagePayload($this->notifications->retry($message, $request->user()));
    }

    public function announcements()
    {
        return $this->notifications->announcements();
    }

    public function storeAnnouncement(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:160',
            'body' => 'required|string|max:5000',
            'channel' => ['sometimes', Rule::in(NotificationService::CHANNELS)],
            'audience_type' => ['required', Rule::in(Announcement::AUDIENCES)],
            'audience_ref' => 'required|string|max:100',
            'publish_at' => 'nullable|date',
            'attachment_document_id' => ['nullable', 'integer', new TenantExists('documents')],
        ]);

        $announcement = $this->notifications->publishAnnouncement($data, $request->user());

        return response()->json($this->notifications->announcementPayload($announcement), 201);
    }

    private function templateRules(bool $creating, ?MessageTemplate $template = null): array
    {
        $channel = request()->input('channel') ?? $template?->channel;
        $locale = request()->input('locale') ?? $template?->locale ?? 'fr';
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'key' => [
                $presence, 'string', 'max:60', 'regex:/^[a-z0-9_.-]+$/',
                Rule::unique('message_templates', 'key')
                    ->where('channel', $channel)
                    ->where('locale', $locale)
                    ->ignore($template?->id),
            ],
            'channel' => [$presence, Rule::in(NotificationService::CHANNELS)],
            'locale' => ['sometimes', Rule::in(['fr', 'mg', 'en'])],
            'subject' => 'nullable|string|max:160',
            'body' => [$presence, 'string', 'max:5000'],
        ];
    }
}
