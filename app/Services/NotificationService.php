<?php

namespace App\Services;

use App\Jobs\SendMessageJob;
use App\Models\Announcement;
use App\Models\Charge;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\ReminderLog;
use App\Models\ReminderSchedule;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Services\Notifications\MailNotificationDriver;
use App\Services\Notifications\NotificationDriver;
use App\Services\Notifications\PortalNotificationDriver;
use App\Services\Notifications\SmsNotificationDriver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Area 16: everything the school sends to families. A message is only ever
 * produced from an approved template, placeholders are rendered by name (never
 * concatenated), and every recipient gets one outbox row that can be retried
 * without creating a second one.
 */
class NotificationService
{
    public const CHANNELS = ['email', 'sms', 'portal'];

    public function templates(): array
    {
        return MessageTemplate::query()
            ->orderBy('key')
            ->orderBy('channel')
            ->orderBy('locale')
            ->get()
            ->map(fn (MessageTemplate $template) => $this->templatePayload($template))
            ->all();
    }

    public function templatePayload(MessageTemplate $template): array
    {
        return [
            'id' => $template->id,
            'key' => $template->key,
            'channel' => $template->channel,
            'locale' => $template->locale,
            'subject' => $template->subject,
            'body' => $template->body,
            'is_approved' => $template->is_approved,
            'approved_at' => $template->approved_at?->toDateTimeString(),
        ];
    }

    public function storeTemplate(array $data, User $actor): MessageTemplate
    {
        $template = MessageTemplate::create($data + [
            'locale' => $data['locale'] ?? 'fr',
            'is_approved' => false,
        ]);

        activity('comms')
            ->performedOn($template)
            ->withProperties(['key' => $template->key, 'channel' => $template->channel])
            ->log('message_template.created');

        return $template;
    }

    /** Editing the wording revokes approval: the approved text is what families see. */
    public function updateTemplate(MessageTemplate $template, array $data, User $actor): MessageTemplate
    {
        $template->fill($data);

        if ($template->isDirty(['subject', 'body'])) {
            $template->forceFill(['is_approved' => false, 'approved_by' => null, 'approved_at' => null]);
        }

        $template->save();

        activity('comms')
            ->performedOn($template)
            ->withProperties(['fields' => array_keys($data), 'approved' => $template->is_approved])
            ->log('message_template.updated');

        return $template;
    }

    public function approveTemplate(MessageTemplate $template, User $actor): MessageTemplate
    {
        $template->forceFill([
            'is_approved' => true,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ])->save();

        activity('comms')
            ->performedOn($template)
            ->withProperties(['key' => $template->key, 'channel' => $template->channel])
            ->log('message_template.approved');

        return $template;
    }

    /** `{{ student }}` style placeholders, filled from a named map only. */
    public function render(string $text, array $data): string
    {
        return preg_replace_callback(
            '/\{\{\s*([a-z0-9_.]+)\s*\}\}/i',
            fn (array $match) => (string) ($data[$match[1]] ?? ''),
            $text
        );
    }

    public function approvedTemplate(string $key, string $channel): ?MessageTemplate
    {
        return MessageTemplate::query()
            ->where('key', $key)
            ->where('channel', $channel)
            ->where('is_approved', true)
            ->orderByRaw('CASE WHEN locale = ? THEN 0 WHEN locale = ? THEN 1 ELSE 2 END', [app()->getLocale(), 'fr'])
            ->first();
    }

    /**
     * Queue one message for one recipient. Without an approved template nothing
     * is written at all: the programme must not invent wording on the fly.
     */
    public function queueFor(array $recipient, string $key, string $channel, array $data, ?Model $related = null, ?string $dedupeKey = null): Message
    {
        if (! in_array($channel, self::CHANNELS, true)) {
            throw ValidationException::withMessages(['channel' => 'Canal de communication inconnu.']);
        }

        $template = $this->approvedTemplate($key, $channel);

        if (! $template) {
            throw ValidationException::withMessages([
                'template' => "Aucun modèle approuvé « {$key} » pour le canal {$channel}.",
            ]);
        }

        if ($dedupeKey && ($existing = Message::query()->where('dedupe_key', $dedupeKey)->first())) {
            return $existing;
        }

        $message = Message::create([
            'channel' => $channel,
            'recipient_type' => $recipient['type'] ?? null,
            'recipient_id' => $recipient['id'] ?? null,
            'address' => $recipient['address'] ?? null,
            'template_key' => $key,
            'subject' => $template->subject ? $this->render($template->subject, $data) : null,
            'body' => $this->render($template->body, $data),
            'status' => 'queued',
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'dedupe_key' => $dedupeKey,
        ]);

        SendMessageJob::dispatch($message->id)->afterCommit();

        return $message;
    }

    /** One outbox row per guardian; a channel without a usable address is skipped. */
    public function queueForGuardians(array $guardianIds, string $key, array $data, ?Model $related = null, string $channel = 'portal', ?string $dedupePrefix = null): array
    {
        $guardians = Guardian::query()->whereIn('id', array_unique($guardianIds))->orderBy('id')->get();
        $messages = [];

        foreach ($guardians as $guardian) {
            $address = match ($channel) {
                'email' => $guardian->email,
                'sms' => $guardian->phone,
                default => null,
            };

            if ($channel !== 'portal' && blank($address)) {
                continue;
            }

            $messages[] = $this->queueFor(
                ['type' => 'guardian', 'id' => $guardian->id, 'address' => $address],
                $key,
                $channel,
                $data + ['guardian' => trim($guardian->first_name.' '.$guardian->last_name)],
                $related,
                $dedupePrefix ? "{$dedupePrefix}:guardian:{$guardian->id}" : null
            );
        }

        return $messages;
    }

    public function messages(array $filters = [], int $limit = 100): array
    {
        return Message::query()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['channel'] ?? null, fn ($query, $channel) => $query->where('channel', $channel))
            ->when($filters['q'] ?? null, function ($query, $term) {
                $like = '%'.$term.'%';
                $query->where(fn ($inner) => $inner->where('address', 'like', $like)
                    ->orWhere('template_key', 'like', $like)
                    ->orWhere('subject', 'like', $like));
            })
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Message $message) => $this->messagePayload($message))
            ->all();
    }

    public function messagePayload(Message $message): array
    {
        return [
            'id' => $message->id,
            'channel' => $message->channel,
            'recipient_type' => $message->recipient_type,
            'recipient_id' => $message->recipient_id,
            'address' => $message->address,
            'template_key' => $message->template_key,
            'subject' => $message->subject,
            'status' => $message->status,
            'attempts' => $message->attempts,
            'sent_at' => $message->sent_at?->toDateTimeString(),
            'error' => $message->error,
            'created_at' => $message->created_at?->toDateTimeString(),
        ];
    }

    /** Sending the same row again after a failure: the row is the retry unit. */
    public function retry(Message $message, User $actor): Message
    {
        if ($message->status !== 'failed') {
            throw ValidationException::withMessages(['status' => 'Seul un envoi échoué peut être relancé.']);
        }

        $message->forceFill(['status' => 'queued', 'error' => null])->save();
        SendMessageJob::dispatch($message->id)->afterCommit();

        activity('comms')
            ->performedOn($message)
            ->withProperties(['channel' => $message->channel, 'attempts' => $message->attempts])
            ->log('message.retried');

        return $message;
    }

    /** Called by the queued job. A row already sent is never sent twice. */
    public function deliver(int $messageId): void
    {
        $message = Message::query()->find($messageId);

        if (! $message || $message->status === 'sent') {
            return;
        }

        $message->increment('attempts');

        try {
            $this->driver($message->channel)->send($message);

            $message->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();
            ReminderLog::query()->where('message_id', $message->id)
                ->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (\Throwable $exception) {
            $reason = Str::limit($exception->getMessage(), 500);

            $message->forceFill(['status' => 'failed', 'error' => $reason])->save();
            ReminderLog::query()->where('message_id', $message->id)
                ->update(['status' => 'failed', 'error' => $reason]);

            throw $exception;
        }
    }

    public function driver(string $channel): NotificationDriver
    {
        return match ($channel) {
            'email' => app(MailNotificationDriver::class),
            'sms' => app(SmsNotificationDriver::class),
            default => app(PortalNotificationDriver::class),
        };
    }

    public function announcements(): array
    {
        return Announcement::query()
            ->with('creator:id,name')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Announcement $announcement) => $this->announcementPayload($announcement))
            ->all();
    }

    public function announcementPayload(Announcement $announcement): array
    {
        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'body' => $announcement->body,
            'channel' => $announcement->channel,
            'audience_type' => $announcement->audience_type,
            'audience_ref' => $announcement->audience_ref,
            'publish_at' => $announcement->publish_at?->toDateTimeString(),
            'published_at' => $announcement->published_at?->toDateTimeString(),
            'created_by' => $announcement->creator?->name,
            'recipients' => Message::query()
                ->where('related_type', $announcement->getMorphClass())
                ->where('related_id', $announcement->id)
                ->count(),
        ];
    }

    /** One transaction: an announcement that cannot resolve its audience leaves nothing behind. */
    public function publishAnnouncement(array $data, User $actor): Announcement
    {
        return DB::transaction(function () use ($data, $actor) {
            $announcement = Announcement::create($data + [
                'channel' => $data['channel'] ?? 'portal',
                'created_by' => $actor->id,
            ]);

            if ($announcement->publish_at === null || $announcement->publish_at->lte(now())) {
                $this->dispatchAnnouncement($announcement);
            }

            activity('comms')
                ->performedOn($announcement)
                ->withProperties([
                    'audience_type' => $announcement->audience_type,
                    'audience_ref' => $announcement->audience_ref,
                    'channel' => $announcement->channel,
                ])
                ->log('announcement.created');

            return $announcement->fresh();
        });
    }

    /** Announcements scheduled for later are released by comms:dispatch. */
    public function publishDueAnnouncements(): int
    {
        $due = Announcement::query()
            ->whereNull('published_at')
            ->where(fn ($query) => $query->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->get();

        foreach ($due as $announcement) {
            $this->dispatchAnnouncement($announcement);
        }

        return $due->count();
    }

    public function dispatchAnnouncement(Announcement $announcement): int
    {
        if ($announcement->published_at !== null) {
            return 0;
        }

        $data = ['title' => $announcement->title, 'body' => $announcement->body];
        $dedupe = "announcement:{$announcement->id}";

        if ($announcement->audience_type === 'role') {
            $users = User::role($announcement->audience_ref)->orderBy('id')->get();

            if ($users->isEmpty()) {
                throw ValidationException::withMessages(['audience_ref' => 'Aucun utilisateur ne porte ce rôle.']);
            }

            $messages = $users->map(fn (User $user) => $this->queueFor(
                ['type' => 'user', 'id' => $user->id, 'address' => $announcement->channel === 'email' ? $user->email : null],
                'announcement',
                $announcement->channel,
                $data + ['name' => $user->name],
                $announcement,
                "{$dedupe}:user:{$user->id}"
            ))->all();
        } else {
            $messages = $this->queueForGuardians(
                $this->audienceGuardianIds($announcement),
                'announcement',
                $data,
                $announcement,
                $announcement->channel,
                $dedupe
            );
        }

        $announcement->forceFill(['published_at' => now()])->save();

        activity('comms')
            ->performedOn($announcement)
            ->withProperties(['recipients' => count($messages), 'channel' => $announcement->channel])
            ->log('announcement.published');

        return count($messages);
    }

    private function audienceGuardianIds(Announcement $announcement): array
    {
        $ref = $announcement->audience_ref;

        $studentIds = match ($announcement->audience_type) {
            'student' => Student::query()->whereKey($ref)->exists()
                ? [(int) $ref]
                : throw ValidationException::withMessages(['audience_ref' => 'Élève introuvable.']),
            'class' => Classroom::query()->whereKey($ref)->exists()
                ? DB::table('enrollments')->where('school_id', app(TenantContext::class)->id())->where('class_id', $ref)->whereNull('end_date')->pluck('student_id')->all()
                : throw ValidationException::withMessages(['audience_ref' => 'Classe introuvable.']),
            'level' => DB::table('classes')->where('school_id', app(TenantContext::class)->id())->where('level_id', $ref)->exists()
                ? DB::table('enrollments')
                    ->join('classes', 'classes.id', '=', 'enrollments.class_id')
                    ->where('enrollments.school_id', app(TenantContext::class)->id())
                    ->where('classes.school_id', app(TenantContext::class)->id())
                    ->where('classes.level_id', $ref)
                    ->whereNull('enrollments.end_date')
                    ->pluck('enrollments.student_id')
                    ->all()
                : throw ValidationException::withMessages(['audience_ref' => 'Niveau introuvable.']),
            default => throw ValidationException::withMessages(['audience_type' => 'Audience inconnue.']),
        };

        return StudentGuardian::query()
            ->whereIn('student_id', $studentIds)
            ->whereNotNull('verified_at')
            ->whereNull('revoked_at')
            ->pluck('guardian_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The existing fee reminder tables, now actually read: a schedule, the open
     * charges that match it, the finance-visible guardians, and one log row that
     * the unique index makes a no-duplicate guard.
     */
    public function sendDueReminders(?Carbon $today = null): int
    {
        $today = $today ?? today();
        $queued = 0;

        foreach (ReminderSchedule::query()->where('is_active', true)->get() as $schedule) {
            $channels = array_values(array_intersect((array) ($schedule->channels ?? ['portal']), self::CHANNELS));

            foreach ($channels as $channel) {
                if (! $this->approvedTemplate($schedule->template_key, $channel)) {
                    continue;
                }

                $charges = Charge::query()
                    ->where('charges.status', 'open')
                    ->when($schedule->level_id, fn ($query, $levelId) => $query->whereIn(
                        'charges.student_id',
                        DB::table('enrollments')
                            ->join('classes', 'classes.id', '=', 'enrollments.class_id')
                            ->where('enrollments.school_id', app(TenantContext::class)->id())
                            ->where('classes.school_id', app(TenantContext::class)->id())
                            ->where('classes.level_id', $levelId)
                            ->whereNull('enrollments.end_date')
                            ->select('enrollments.student_id')
                    ))
                    ->with('student:id,first_name,last_name')
                    ->get();

                foreach ($charges as $charge) {
                    $outstanding = $this->outstanding($charge);

                    if ($outstanding < (int) $schedule->min_outstanding) {
                        continue;
                    }

                    $guardianIds = StudentGuardian::query()
                        ->where('student_id', $charge->student_id)
                        ->whereNotNull('verified_at')
                        ->whereNull('revoked_at')
                        ->where('can_view_finance', true)
                        ->pluck('guardian_id')
                        ->unique()
                        ->values()
                        ->all();

                    if ($guardianIds === []) {
                        continue;
                    }

                    $first = $charge->due_date?->copy() ?? $today->copy();
                    $first = $schedule->trigger_basis === 'before_due'
                        ? $first->subDays((int) $schedule->offset_days)
                        : $first->addDays((int) $schedule->offset_days);

                    foreach (Guardian::query()->whereIn('id', $guardianIds)->orderBy('id')->get() as $guardian) {
                        $occurrence = (int) ReminderLog::query()
                            ->where('schedule_id', $schedule->id)
                            ->where('charge_id', $charge->id)
                            ->where('guardian_id', $guardian->id)
                            ->where('channel', $channel)
                            ->count() + 1;

                        if ($occurrence > max(1, (int) $schedule->max_repeats)) {
                            continue;
                        }

                        $target = $first->copy()->addDays(($occurrence - 1) * max(0, (int) $schedule->repeat_every_days));

                        if ($target->gt($today)) {
                            continue;
                        }

                        $address = match ($channel) {
                            'email' => $guardian->email,
                            'sms' => $guardian->phone,
                            default => null,
                        };

                        if ($channel !== 'portal' && blank($address)) {
                            continue;
                        }

                        try {
                            $log = ReminderLog::create([
                                'schedule_id' => $schedule->id,
                                'charge_id' => $charge->id,
                                'guardian_id' => $guardian->id,
                                'channel' => $channel,
                                'occurrence' => $occurrence,
                                'status' => 'queued',
                            ]);
                        } catch (QueryException $exception) {
                            continue;
                        }

                        $message = $this->queueFor(
                            ['type' => 'guardian', 'id' => $guardian->id, 'address' => $address],
                            $schedule->template_key,
                            $channel,
                            [
                                'guardian' => trim($guardian->first_name.' '.$guardian->last_name),
                                'student' => trim(($charge->student?->first_name ?? '').' '.($charge->student?->last_name ?? '')),
                                'amount' => number_format($outstanding, 0, ',', ' '),
                                'due_date' => $charge->due_date?->format('d/m/Y'),
                                'schedule' => $schedule->name,
                            ],
                            $charge,
                            "reminder:{$log->id}"
                        );

                        $log->forceFill(['message_id' => $message->id])->save();
                        $queued++;
                    }
                }
            }
        }

        return $queued;
    }

    private function outstanding(Charge $charge): int
    {
        $tenantId = app(TenantContext::class)->id();

        $adjustments = (int) DB::table('charge_adjustments')
            ->where('school_id', $tenantId)
            ->where('charge_id', $charge->id)
            ->where('status', 'approved')
            ->sum('amount');

        $paid = (int) DB::table('payment_allocations')
            ->where('school_id', $tenantId)
            ->where('charge_id', $charge->id)
            ->sum('amount');

        return (int) $charge->amount + $adjustments - $paid;
    }

    /** Dashboard tile: what the outbox could not deliver. */
    public function summaryCounts(): array
    {
        return [
            'failed_sends' => Message::query()->where('status', 'failed')->count(),
            'queued' => Message::query()->where('status', 'queued')->count(),
            'announcements' => Announcement::query()->count(),
            'unapproved_templates' => MessageTemplate::query()->where('is_approved', false)->count(),
        ];
    }
}
