<?php

declare(strict_types=1);

namespace Modules\Automation\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AI\Services\ConversationAnalyzer;
use Modules\Automation\Models\Rule;
use Modules\Automation\Models\Run;
use Modules\Automation\Notifications\AutomationNotification;
use Modules\Automation\Support\Conditions;
use Modules\Automation\Support\Subject;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\RecordRepository;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\Conversation;
use Modules\Messaging\Models\WhatsAppTemplate;
use Modules\Messaging\Services\MessageSender;
use RuntimeException;
use Throwable;

/**
 * Runs automation rules: checks conditions, then performs each action as
 * the rule's creator (or the first system manager).
 */
class RuleEngine
{
    /** Changes made by rules do not trigger other rules (no loops). */
    public static bool $running = false;

    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
        private readonly MessageSender $sender,
        private readonly ConversationAnalyzer $analyzer,
    ) {}

    /**
     * Active rules for an event. $value is the new status, or "new" for a
     * first WhatsApp message; $changed lists changed fields on updates.
     *
     * @param  list<string>  $changed
     * @return Collection<int, Rule>
     */
    public function matching(string $trigger, ?string $doctype, ?string $value = null, array $changed = []): Collection
    {
        return Rule::query()
            ->active()
            ->where('trigger', $trigger)
            ->when($doctype !== null, fn ($q) => $q->where('doctype', $doctype))
            ->orderBy('id')
            ->get()
            ->filter(fn (Rule $rule) => match ($trigger) {
                Rule::UPDATED => blank($rule->trigger_value) || in_array($rule->trigger_value, $changed, true),
                Rule::STATUS_CHANGED, Rule::WHATSAPP_RECEIVED => blank($rule->trigger_value) || $rule->trigger_value === $value,
                default => true,
            })
            ->values();
    }

    /**
     * @param  list<int>  $ruleIds
     * @param  array<string, mixed>  $extra  e.g. the WhatsApp message text
     */
    public function runMany(array $ruleIds, ?string $doctype, ?int $recordId, ?int $conversationId, array $extra = []): void
    {
        foreach (Rule::query()->with('creator')->active()->whereIn('id', $ruleIds)->orderBy('id')->get() as $rule) {
            $subject = $this->subject($doctype, $recordId, $conversationId, $extra);

            if ($subject !== null) {
                $this->run($rule, $subject);
            }
        }
    }

    public function run(Rule $rule, Subject $subject): ?Run
    {
        if (! Conditions::pass($rule->conditions ?? [], $subject->context)) {
            return null;
        }

        $previous = self::$running;
        self::$running = true;
        $done = [];

        try {
            $actor = $this->actor($rule);

            foreach ($rule->actions as $action) {
                $done[] = $this->perform($rule, (array) $action, $subject, $actor);
            }

            $status = 'done';
            $message = implode(' · ', array_filter($done));
        } catch (Throwable $e) {
            $status = 'failed';
            $message = $this->errorMessage($e);
            report($e);
        } finally {
            self::$running = $previous;
        }

        $rule->forceFill(['run_count' => $rule->run_count + 1, 'last_run_at' => now()])->save();

        return $rule->runs()->create([
            'doctype' => $subject->definition?->name,
            'record_id' => $subject->record?->getKey(),
            'status' => $status,
            'message' => Str::limit($message, 1000),
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function subject(?string $doctype, ?int $recordId, ?int $conversationId, array $extra = []): ?Subject
    {
        $conversation = $conversationId !== null ? Conversation::query()->find($conversationId) : null;

        if ($conversation !== null && $doctype === null && $conversation->lead_id !== null) {
            [$doctype, $recordId] = ['Lead', $conversation->lead_id];
        }

        $definition = $doctype !== null ? $this->registry->get($doctype) : null;
        $record = $definition !== null && $recordId !== null
            ? DynamicRecord::forDocType($definition)->newQuery()->find($recordId)
            : null;

        if ($record === null && $conversation === null) {
            return null; // deleted since
        }

        $context = ['company' => (string) tenant('name')];

        if ($record !== null) {
            $context += $this->values($record);
        }

        if ($conversation !== null) {
            $context += [
                'contact_name' => $conversation->contact_name ?: $conversation->phone(),
                'phone' => $conversation->phone(),
            ];
        }

        $context = [...$context, ...$extra];
        $ownerId = $record?->getAttribute('owner_id') ?? $conversation?->assigned_to;
        $context['owner_name'] = $ownerId ? User::query()->whereKey($ownerId)->value('name') : '';

        return new Subject($definition, $record, $conversation, $context, $ownerId !== null ? (int) $ownerId : null, fromChat: $conversation !== null);
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function perform(Rule $rule, array $action, Subject $subject, User $actor): string
    {
        return match ($action['type'] ?? null) {
            'assign_owner' => $this->assignOwner($rule, $action, $subject, $actor),
            'set_field' => $this->setField($action, $subject, $actor),
            'create_activity' => $this->createActivity($action, $subject, $actor),
            'notify' => $this->notify($action, $subject),
            'send_whatsapp_template' => $this->sendTemplate($action, $subject),
            'send_whatsapp_text' => $this->sendText($action, $subject),
            'analyze_conversation' => $this->analyzeConversation($subject),
            default => throw new RuntimeException('Unknown action: '.($action['type'] ?? '?')),
        };
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function assignOwner(Rule $rule, array $action, Subject $subject, User $actor): string
    {
        $userId = ($action['mode'] ?? 'user') === 'round_robin'
            ? $this->nextInRotation($rule, (string) ($action['role'] ?? Roles::SALES_USER))
            : (int) ($action['user_id'] ?? 0);

        $user = User::query()->where('is_active', true)->find($userId)
            ?? throw new RuntimeException(__('automation.errors.no_user'));

        if ($subject->record !== null && $subject->definition?->hasField('owner_id')) {
            $this->records->update($subject->definition, $actor, $subject->record, ['owner_id' => $user->id]);
        }

        if ($subject->conversation !== null) {
            $subject->conversation->forceFill(['assigned_to' => $user->id])->save();
        }

        // The customer's WhatsApp chats follow the new owner.
        $column = match ($subject->definition?->name) {
            'Lead' => 'lead_id',
            'Contact' => 'contact_id',
            default => null,
        };

        if ($column !== null && $subject->record !== null) {
            Conversation::query()->where($column, $subject->record->getKey())->update(['assigned_to' => $user->id]);
        }

        $subject->ownerId = $user->id;
        $subject->context['owner_name'] = $user->name;

        return __('automation.done.assigned', ['name' => $user->name]);
    }

    private function nextInRotation(Rule $rule, string $role): int
    {
        $ids = User::role($role)->where('is_active', true)->orderBy('id')->pluck('id')->all();

        if ($ids === []) {
            throw new RuntimeException(__('automation.errors.no_user'));
        }

        $last = (int) ($rule->state['last_user_id'] ?? 0);
        $next = collect($ids)->first(fn (int $id) => $id > $last) ?? $ids[0];

        $rule->forceFill(['state' => [...($rule->state ?? []), 'last_user_id' => $next]])->save();

        return $next;
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function setField(array $action, Subject $subject, User $actor): string
    {
        if ($subject->record === null || $subject->definition === null) {
            throw new RuntimeException(__('automation.errors.no_record'));
        }

        $field = (string) ($action['field'] ?? '');
        $value = $subject->fill(is_scalar($action['value'] ?? null) ? (string) $action['value'] : '');

        $this->records->update($subject->definition, $actor, $subject->record, [$field => $value === '' ? null : $value]);
        $subject->context = [...$subject->context, ...$this->values($subject->record)];

        return __('automation.done.set_field', ['field' => $subject->definition->field($field)?->label(app()->getLocale()) ?? $field]);
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function createActivity(array $action, Subject $subject, User $actor): string
    {
        $links = [];
        $record = $subject->record;

        if ($record !== null && $subject->definition !== null) {
            $links = match ($subject->definition->name) {
                'Lead' => ['lead_id' => $record->getKey()],
                'Deal' => ['deal_id' => $record->getKey(), 'organization_id' => $record->getAttribute('organization_id')],
                'Organization' => ['organization_id' => $record->getKey()],
                default => ['organization_id' => $subject->definition->hasField('organization_id') ? $record->getAttribute('organization_id') : null],
            };
        }

        $ownerId = ($action['assign_to'] ?? 'owner') === 'user' ? (int) ($action['user_id'] ?? 0) : $subject->ownerId;

        $activity = $this->records->create($this->registry->get('Activity'), $actor, array_filter([
            ...$links,
            'subject' => Str::limit($subject->fill((string) ($action['subject'] ?? '')) ?: __('automation.default_activity'), 250),
            'type' => $action['activity_type'] ?? 'task',
            'status' => 'open',
            'due_at' => now()->addMinutes((int) round(((float) ($action['due_in_hours'] ?? 24)) * 60))->format('Y-m-d H:i:s'),
            'owner_id' => $ownerId ?: $actor->id,
        ], fn ($value) => $value !== null));

        return __('automation.done.activity', ['number' => $activity->getAttribute('number')]);
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function notify(array $action, Subject $subject): string
    {
        $users = match ($action['to'] ?? 'owner') {
            'user' => User::query()->whereKey((int) ($action['user_id'] ?? 0))->get(),
            'role' => User::role((string) ($action['role'] ?? Roles::SALES_MANAGER))->get(),
            default => User::query()->whereKey($subject->ownerId ?? 0)->get(),
        };

        $users = $users->where('is_active', true)->values();

        if ($users->isEmpty()) {
            return __('automation.done.nobody');
        }

        Notification::send($users, new AutomationNotification(
            title: Str::limit($subject->fill((string) ($action['title'] ?? '')) ?: $subject->label(), 200),
            body: filled($action['body'] ?? null) ? Str::limit($subject->fill((string) $action['body']), 500) : null,
            url: $subject->url(),
        ));

        return __('automation.done.notified', ['count' => $users->count()]);
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function sendTemplate(array $action, Subject $subject): string
    {
        $conversation = $this->conversationFor($subject);
        $template = WhatsAppTemplate::query()->where('channel_id', $conversation->channel_id)->find((int) ($action['template_id'] ?? 0))
            ?? throw new RuntimeException(__('automation.errors.no_template'));

        $params = array_map(fn ($param) => $subject->fill((string) $param), array_values((array) ($action['params'] ?? [])));
        $message = $this->sender->sendTemplate($conversation, $template, $params);

        if ($message->status === 'failed') {
            throw new RuntimeException((string) $message->error);
        }

        return __('automation.done.whatsapp', ['phone' => $conversation->phone()]);
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function sendText(array $action, Subject $subject): string
    {
        $conversation = $this->conversationFor($subject);
        $message = $this->sender->sendText($conversation, $subject->fill((string) ($action['text'] ?? '')));

        if ($message->status === 'failed') {
            throw new RuntimeException((string) $message->error);
        }

        return __('automation.done.whatsapp', ['phone' => $conversation->phone()]);
    }

    /**
     * AI rating of the customer's WhatsApp chat; later actions can use
     * {{ai_temperature}}, {{ai_score}}, {{ai_summary}} and {{ai_next_step}}.
     */
    private function analyzeConversation(Subject $subject): string
    {
        $conversation = $subject->conversation;

        if ($conversation === null && $subject->record !== null) {
            $column = match ($subject->definition?->name) {
                'Lead' => 'lead_id',
                'Contact' => 'contact_id',
                'Organization' => 'organization_id',
                default => null,
            };

            $conversation = $column === null ? null : Conversation::query()
                ->where($column, $subject->record->getKey())
                ->orderByDesc('last_message_at')
                ->first();
        }

        if ($conversation === null) {
            throw new RuntimeException(__('ai.errors.no_conversation'));
        }

        $insight = $this->analyzer->analyze($conversation);

        $subject->record?->refresh();
        $subject->context = [
            ...$subject->context,
            'ai_score' => $insight->score,
            'ai_temperature' => $insight->temperature,
            'ai_summary' => $insight->summary,
            'ai_next_step' => (string) $insight->next_step,
        ];

        return __('ai.done', ['temperature' => __('ai.temperature.'.$insight->temperature), 'score' => $insight->score]);
    }

    /**
     * The chat to message: the one that triggered the rule, or one with the
     * record's customer.
     */
    private function conversationFor(Subject $subject): Conversation
    {
        if ($subject->conversation !== null) {
            return $subject->conversation;
        }

        $channel = Channel::current() ?? throw new RuntimeException(__('messaging.errors.no_channel'));
        $record = $subject->record ?? throw new RuntimeException(__('automation.errors.no_record'));
        $doctype = $subject->definition?->name;

        $contactId = match ($doctype) {
            'Contact' => $record->getKey(),
            'Deal', 'Quote' => $record->getAttribute('contact_id'),
            default => null,
        };

        $phone = $doctype === 'Lead' ? $record->getAttribute('mobile') : null;
        $links = $doctype === 'Lead' ? ['lead_id' => $record->getKey()] : [];

        if ($contactId !== null) {
            $contact = DB::table('contacts')->whereNull('deleted_at')->where('id', $contactId)->first(['id', 'mobile', 'whatsapp', 'organization_id']);
            $phone = $contact ? ($contact->whatsapp ?: $contact->mobile) : null;
            $links = ['contact_id' => $contact?->id, 'organization_id' => $contact?->organization_id];
        }

        if (blank($phone)) {
            throw new RuntimeException(__('messaging.errors.no_phone'));
        }

        $subject->conversation = $this->sender->conversationFor($channel, (string) $phone, [...$links, 'assigned_to' => $subject->ownerId]);

        return $subject->conversation;
    }

    /**
     * @return array<string, mixed>
     */
    private function values(DynamicRecord $record): array
    {
        $values = $record->attributesToArray();
        $custom = $values['custom'] ?? [];
        unset($values['custom']);

        foreach ($values as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $values[$key] = $value->format('Y-m-d H:i');
            }
        }

        return [...$values, ...(is_array($custom) ? $custom : [])];
    }

    private function actor(Rule $rule): User
    {
        $creator = $rule->creator;

        if ($creator !== null && $creator->is_active && $creator->isSystemManager()) {
            return $creator;
        }

        return User::role(Roles::SYSTEM_MANAGER)->where('is_active', true)->orderBy('id')->first()
            ?? throw new RuntimeException(__('automation.errors.no_actor'));
    }

    private function errorMessage(Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return collect($e->errors())->flatten()->implode(' ');
        }

        return $e->getMessage();
    }
}
