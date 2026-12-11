<?php

declare(strict_types=1);

namespace Modules\Messaging\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\CRM\Http\Controllers\QuotePrintController;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\RecordRepository;
use Modules\Messaging\Contracts\ConversationAssistant;
use Modules\Messaging\Models\Channel;
use Modules\Messaging\Models\Conversation;
use Modules\Messaging\Models\Message;
use Modules\Messaging\Models\WhatsAppTemplate;
use Modules\Messaging\Services\MessageSender;
use Modules\Messaging\Services\WhatsAppClient;
use Modules\Messaging\Services\WhatsAppException;

/**
 * The WhatsApp inbox: conversations on the left, the chat in the middle,
 * the customer's CRM records on the side.
 */
class InboxController
{
    private const VIEWS = ['mine', 'unassigned', 'all', 'closed'];

    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $user = $this->user($request);
        $channel = Channel::current();
        $view = in_array($request->query('view'), self::VIEWS, true) ? (string) $request->query('view') : 'mine';
        $search = trim((string) $request->query('q', ''));

        $active = null;

        if ($request->filled('c')) {
            $conversation = $this->conversation($user, (int) $request->query('c'));

            if ($conversation->unread_count > 0) {
                $conversation->forceFill(['unread_count' => 0])->save();
            }

            $active = $this->present($conversation, $user);
        }

        return Inertia::render('Messaging/Inbox', [
            'channel' => $channel?->only(['id', 'name', 'driver', 'display_phone']),
            'view' => $view,
            'q' => $search,
            'counts' => fn () => $this->counts($user),
            'conversations' => fn () => $this->list($user, $view, $search),
            'active' => $active,
            'draft' => $request->query('draft'),
            'templates' => fn () => $channel === null ? [] : $channel->templates()
                ->where('status', 'APPROVED')
                ->orderBy('name')
                ->get(['id', 'name', 'language', 'body', 'variables']),
            'users' => fn () => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'can' => [
                'assign_others' => $this->isManager($user),
                'settings' => $user->isSystemManager(),
                'ai' => $this->assistant() !== null,
            ],
        ]);
    }

    public function send(Request $request, MessageSender $sender, int $id): RedirectResponse
    {
        $user = $this->user($request);
        $conversation = $this->conversation($user, $id);

        $data = $request->validate([
            'body' => ['required_without:template_id', 'nullable', 'string', 'max:4096'],
            'template_id' => ['nullable', 'integer', Rule::exists('whatsapp_templates', 'id')->where('channel_id', $conversation->channel_id)],
            'params' => ['array'],
            'params.*' => ['nullable', 'string', 'max:1024'],
        ]);

        // Replying to an unassigned chat takes it.
        if ($conversation->assigned_to === null) {
            $conversation->forceFill(['assigned_to' => $user->id])->save();
        }

        $message = isset($data['template_id'])
            ? $sender->sendTemplate($conversation, WhatsAppTemplate::findOrFail($data['template_id']), array_values($data['params'] ?? []), $user)
            : $sender->sendText($conversation, (string) $data['body'], $user);

        return $message->status === 'failed'
            ? back()->with('error', __('messaging.errors.send_failed', ['error' => $message->error]))
            : back();
    }

    public function assign(Request $request, int $id): RedirectResponse
    {
        $user = $this->user($request);
        $conversation = $this->conversation($user, $id);

        $data = $request->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
        ]);

        $target = isset($data['user_id']) ? (int) $data['user_id'] : null;

        // Sales users can take a chat or let go of theirs; managers assign anyone.
        abort_unless($this->isManager($user) || $target === $user->id || ($target === null && $conversation->assigned_to === $user->id), 403);

        $conversation->forceFill(['assigned_to' => $target])->save();

        return back();
    }

    public function status(Request $request, int $id): RedirectResponse
    {
        $conversation = $this->conversation($this->user($request), $id);

        $data = $request->validate(['status' => ['required', Rule::in([Conversation::OPEN, Conversation::CLOSED])]]);

        $conversation->forceFill(['status' => $data['status']])->save();

        return back();
    }

    /**
     * New lead from a chat with an unknown number.
     */
    public function createLead(Request $request, int $id): RedirectResponse
    {
        $user = $this->user($request);
        $conversation = $this->conversation($user, $id);

        abort_if($conversation->lead_id !== null || $conversation->contact_id !== null, 422);

        $lead = $this->records->create($this->registry->get('Lead'), $user, [
            'full_name' => $conversation->contact_name ?: $conversation->phone(),
            'mobile' => $conversation->phone(),
            'source' => 'whatsapp',
            'status' => 'new',
            'owner_id' => $conversation->assigned_to ?? $user->id,
        ]);

        $conversation->forceFill([
            'lead_id' => $lead->getKey(),
            'assigned_to' => $conversation->assigned_to ?? $user->id,
        ])->save();

        return back()->with('success', __('messaging.lead_created'));
    }

    /**
     * Images and files customers sent, fetched from WhatsApp on demand.
     */
    public function media(Request $request, WhatsAppClient $client, int $message): Response
    {
        $user = $this->user($request);
        $record = Message::query()->with('conversation.channel')->findOrFail($message);
        $this->conversation($user, $record->conversation_id);

        abort_if($record->media_id === null, 404);

        try {
            $file = $client->media($record->conversation->channel, $record->media_id);
        } catch (WhatsAppException) {
            abort(404);
        }

        return response($file['content'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => ($record->type === 'document' ? 'attachment' : 'inline').'; filename="'.addslashes($record->media_name ?? 'file').'"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Open a chat from a record (lead, contact, quote) or a typed number.
     */
    public function start(Request $request, MessageSender $sender): RedirectResponse
    {
        $user = $this->user($request);
        $channel = Channel::current();

        if ($channel === null) {
            return redirect('/app/inbox')->with('error', __('messaging.errors.no_channel'));
        }

        $data = $request->validate([
            'doctype' => ['nullable', Rule::in(['Lead', 'Contact', 'Quote'])],
            'id' => ['required_with:doctype', 'integer'],
            'phone' => ['required_without:doctype', 'nullable', 'string', 'max:32'],
        ]);

        [$phone, $links, $draft] = isset($data['doctype'])
            ? $this->fromRecord($user, (string) $data['doctype'], (int) $data['id'])
            : [(string) $data['phone'], [], null];

        if ($phone === null || trim($phone) === '') {
            return back()->with('error', __('messaging.errors.no_phone'));
        }

        $conversation = $sender->conversationFor($channel, $phone, [...$links, 'assigned_to' => $user->id]);

        if (! Conversation::query()->visibleTo($user)->whereKey($conversation->id)->exists()) {
            return back()->with('error', __('messaging.errors.assigned_to_other'));
        }

        return redirect()->to('/app/inbox?'.http_build_query(array_filter([
            'view' => 'all',
            'c' => $conversation->id,
            'draft' => $draft,
        ])));
    }

    /**
     * @return array{0: string|null, 1: array<string, int|null>, 2: string|null} phone, links, draft message
     */
    private function fromRecord(User $user, string $doctype, int $id): array
    {
        $definition = $this->registry->get($doctype);
        $values = $this->records->find($definition, $user, $id)->getAttributes();

        return match ($doctype) {
            'Lead' => [$values['mobile'] ?? null, ['lead_id' => $id, 'contact_id' => $values['contact_id'] ?? null, 'organization_id' => $values['organization_id'] ?? null], null],
            'Contact' => [($values['whatsapp'] ?? null) ?: ($values['mobile'] ?? null), ['contact_id' => $id, 'organization_id' => $values['organization_id'] ?? null], null],
            'Quote' => $this->fromQuote($values),
            default => [null, [], null],
        };
    }

    /**
     * @param  array<string, mixed>  $quote
     * @return array{0: string|null, 1: array<string, int|null>, 2: string|null}
     */
    private function fromQuote(array $quote): array
    {
        $contact = DB::table('contacts')->whereNull('deleted_at')->where('id', $quote['contact_id'] ?? 0)->first(['id', 'full_name', 'mobile', 'whatsapp']);

        $draft = __('messaging.quote_message', [
            'name' => $contact->full_name ?? '',
            'number' => $quote['number'],
            'total' => number_format((float) ($quote['total'] ?? 0), 2),
            'currency' => $quote['currency'] ?? '',
            'link' => QuotePrintController::shareUrl((int) $quote['id']),
        ]);

        return [
            $contact ? (($contact->whatsapp ?? null) ?: ($contact->mobile ?? null)) : null,
            ['contact_id' => $contact?->id, 'organization_id' => $quote['organization_id'] ?? null],
            $draft,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(User $user, string $view, string $search): array
    {
        $query = Conversation::query()->visibleTo($user)->with('assignee:id,name');

        match ($view) {
            'mine' => $query->where('status', Conversation::OPEN)->where('assigned_to', $user->id),
            'unassigned' => $query->where('status', Conversation::OPEN)->whereNull('assigned_to'),
            'all' => $query->where('status', Conversation::OPEN),
            default => $query->where('status', Conversation::CLOSED),
        };

        if ($search !== '') {
            $digits = preg_replace('/\D+/', '', $search) ?? '';
            $query->where(function (Builder $q) use ($search, $digits): void {
                $q->where('contact_name', 'like', '%'.$search.'%');

                if ($digits !== '') {
                    $q->orWhere('wa_id', 'like', '%'.$digits.'%');
                }
            });
        }

        return $query->orderByDesc('last_message_at')->orderByDesc('id')->limit(100)->get()
            ->map(fn (Conversation $c) => [
                'id' => $c->id,
                'name' => $c->contact_name ?: $c->phone(),
                'phone' => $c->phone(),
                'preview' => $c->last_message_preview,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'unread' => $c->unread_count,
                'status' => $c->status,
                'assignee' => $c->assignee?->only(['id', 'name']),
            ])
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function counts(User $user): array
    {
        $open = fn () => Conversation::query()->visibleTo($user)->where('status', Conversation::OPEN);

        return [
            'mine' => $open()->where('assigned_to', $user->id)->where('unread_count', '>', 0)->count(),
            'unassigned' => $open()->whereNull('assigned_to')->count(),
            'all' => $open()->where('unread_count', '>', 0)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Conversation $conversation, User $user): array
    {
        $messages = $conversation->messages()->with('sender:id,name')->orderByDesc('id')->limit(200)->get()->reverse()->values();

        return [
            'id' => $conversation->id,
            'name' => $conversation->contact_name ?: $conversation->phone(),
            'phone' => $conversation->phone(),
            'status' => $conversation->status,
            'assigned_to' => $conversation->assigned_to,
            'window_open' => $conversation->windowOpen(),
            'window_ends_at' => $conversation->last_inbound_at?->addDay()->toIso8601String(),
            'links' => $this->links($conversation),
            'can_create_lead' => $conversation->lead_id === null && $conversation->contact_id === null,
            'insight' => $this->assistant()?->latest($conversation),
            'last_message_id' => $messages->last()?->id,
            'messages' => $messages->map(fn (Message $m) => [
                'id' => $m->id,
                'direction' => $m->direction,
                'type' => $m->type,
                'body' => $m->body,
                'media_url' => $m->media_id ? '/app/inbox/media/'.$m->id : null,
                'media_mime' => $m->media_mime,
                'media_name' => $m->media_name,
                'template' => $m->template_name,
                'status' => $m->status,
                'error' => $m->error,
                'sender' => $m->sender?->name,
                'at' => ($m->sent_at ?? $m->created_at)->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * @return list<array{doctype: string, label: string, title: string, href: string}>
     */
    private function links(Conversation $conversation): array
    {
        $locale = app()->getLocale();
        $links = [];

        foreach ([
            ['Lead', $conversation->lead_id, 'crm_leads', 'full_name'],
            ['Contact', $conversation->contact_id, 'contacts', 'full_name'],
            ['Organization', $conversation->organization_id, 'organizations', 'name'],
        ] as [$doctype, $id, $table, $column]) {
            if ($id === null) {
                continue;
            }

            $definition = $this->registry->get($doctype);
            $row = DB::table($table)->whereNull('deleted_at')->where('id', $id)->first(['number', $column]);

            if ($row !== null) {
                $links[] = [
                    'doctype' => $doctype,
                    'label' => $definition->label($locale),
                    'title' => (string) ($row->{$column} ?: $row->number),
                    'href' => '/app/'.$definition->slug().'/'.$id,
                ];
            }
        }

        return $links;
    }

    private function conversation(User $user, int $id): Conversation
    {
        return Conversation::query()->visibleTo($user)->findOrFail($id);
    }

    private function assistant(): ?ConversationAssistant
    {
        if (! app()->bound(ConversationAssistant::class)) {
            return null;
        }

        $assistant = app(ConversationAssistant::class);

        return $assistant instanceof ConversationAssistant && $assistant->enabled() ? $assistant : null;
    }

    private function isManager(User $user): bool
    {
        return $user->isSystemManager() || $user->hasRole(Roles::SALES_MANAGER);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
