<?php

declare(strict_types=1);

namespace Modules\Automation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule as ValidationRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\AI\Services\ConversationAnalyzer;
use Modules\Automation\Models\Rule;
use Modules\Automation\Models\Run;
use Modules\Automation\Support\Conditions;
use Modules\Core\Models\User;
use Modules\Core\Support\Roles;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldType;
use Modules\Messaging\Models\Channel;

/**
 * Settings → Automation rules (system managers only).
 */
class RuleController
{
    /** DocTypes rules can watch. */
    private const DOCTYPES = ['Lead', 'Deal', 'Quote', 'Activity', 'Organization', 'Contact'];

    private const ACTIONS = ['assign_owner', 'set_field', 'create_activity', 'notify', 'send_whatsapp_template', 'send_whatsapp_text', 'analyze_conversation'];

    public function __construct(private readonly DocTypeRegistry $registry) {}

    public function index(Request $request): Response
    {
        $this->authorize($request);
        $locale = app()->getLocale();

        return Inertia::render('Automation/Rules', [
            'rules' => Rule::query()->orderBy('id')->get()->map(fn (Rule $rule) => [
                'id' => $rule->id,
                'name' => $rule->name,
                'is_active' => $rule->is_active,
                'doctype' => $rule->doctype ? $this->registry->get($rule->doctype)->label($locale) : null,
                'trigger' => $rule->trigger,
                'trigger_value' => $rule->trigger_value,
                'actions' => array_column($rule->actions, 'type'),
                'run_count' => $rule->run_count,
                'last_run_at' => $rule->last_run_at?->toIso8601String(),
            ]),
            'runs' => Run::query()->with('rule:id,name')->orderByDesc('id')->limit(30)->get()->map(fn (Run $run) => [
                'id' => $run->id,
                'rule' => $run->rule?->name,
                'status' => $run->status,
                'message' => $run->message,
                'url' => $run->doctype && $run->record_id && $this->registry->has($run->doctype)
                    ? '/app/'.$this->registry->get($run->doctype)->slug().'/'.$run->record_id
                    : null,
                'at' => $run->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize($request);

        return $this->form(null);
    }

    public function edit(Request $request, int $id): Response
    {
        $this->authorize($request);

        return $this->form(Rule::query()->findOrFail($id));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorize($request);

        $rule = Rule::query()->create([...$this->validated($request), 'created_by' => $user->id]);

        return redirect('/app/settings/automation/'.$rule->id)->with('success', __('automation.saved'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->authorize($request);

        $rule = Rule::query()->findOrFail($id);
        $data = $this->validated($request);

        // A new rotation starts if the assignment changed.
        if ($rule->actions !== $data['actions']) {
            $data['state'] = null;
        }

        $rule->update($data);

        return back()->with('success', __('automation.saved'));
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $this->authorize($request);

        $rule = Rule::query()->findOrFail($id);
        $rule->update(['is_active' => ! $rule->is_active]);

        return back();
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->authorize($request);

        Rule::query()->findOrFail($id)->delete();

        return redirect('/app/settings/automation')->with('success', __('automation.deleted'));
    }

    private function form(?Rule $rule): Response
    {
        $locale = app()->getLocale();
        $channel = Channel::current();

        return Inertia::render('Automation/RuleForm', [
            'rule' => $rule?->only(['id', 'name', 'is_active', 'doctype', 'trigger', 'trigger_value', 'conditions', 'actions', 'run_count']),
            'catalog' => [
                'doctypes' => collect(self::DOCTYPES)
                    ->filter(fn (string $name) => $this->registry->has($name))
                    ->map(fn (string $name) => $this->describe($name, $locale))
                    ->values(),
                'operators' => Conditions::OPERATORS,
                'actions' => self::ACTIONS,
                'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'roles' => collect(Roles::defaults())->map(fn (string $role) => [
                    'value' => $role,
                    'label' => __('settings.roles.'.$role),
                ]),
                'activity_types' => $this->registry->options($this->registry->get('Activity')->field('type'), $locale),
                'templates' => $channel?->templates()->where('status', 'APPROVED')->orderBy('name')->get(['id', 'name', 'language', 'body', 'variables']) ?? [],
                'whatsapp' => $channel !== null,
                'ai' => ConversationAnalyzer::enabled(),
            ],
        ]);
    }

    /**
     * Fields and statuses of a DocType, for the rule builder.
     *
     * @return array<string, mixed>
     */
    private function describe(string $name, string $locale): array
    {
        $definition = $this->registry->get($name);
        $fields = [];

        foreach ($definition->fields as $field) {
            if ($field->type === FieldType::Table || $field->type === FieldType::Attach) {
                continue;
            }

            $fields[] = [
                'name' => $field->name,
                'label' => $field->label($locale),
                'type' => $field->type->value,
                'editable' => ! $field->readOnly,
                'options' => $field->type === FieldType::Select ? $this->registry->options($field, $locale) : null,
            ];
        }

        $status = $definition->statusField !== null ? $definition->field($definition->statusField) : null;

        return [
            'name' => $name,
            'label' => $definition->label($locale),
            'status_field' => $definition->statusField,
            'statuses' => $status !== null ? $this->registry->options($status, $locale) : [],
            'fields' => $fields,
            'has_owner' => $definition->hasField('owner_id'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'is_active' => ['boolean'],
            'trigger' => ['required', ValidationRule::in(Rule::TRIGGERS)],
            'doctype' => ['nullable', 'required_unless:trigger,'.Rule::WHATSAPP_RECEIVED, ValidationRule::in(self::DOCTYPES)],
            'trigger_value' => ['nullable', 'string', 'max:100'],
            'conditions' => ['array', 'max:10'],
            'conditions.*.field' => ['required', 'string', 'max:64'],
            'conditions.*.operator' => ['required', ValidationRule::in(Conditions::OPERATORS)],
            'conditions.*.value' => ['nullable'],
            'actions' => ['required', 'array', 'min:1', 'max:10'],
            'actions.*.type' => ['required', ValidationRule::in(self::ACTIONS)],
        ]);

        if ($data['trigger'] === Rule::WHATSAPP_RECEIVED) {
            $data['doctype'] = null;
            $data['trigger_value'] = ($data['trigger_value'] ?? null) === 'new' ? 'new' : null;
        }

        $definition = $data['doctype'] ? $this->registry->get($data['doctype']) : null;
        $errors = [];

        if ($data['trigger'] === Rule::STATUS_CHANGED && $definition?->statusField === null) {
            $errors['trigger'] = __('automation.errors.no_status');
        }

        $actions = [];

        foreach ((array) $request->input('actions', []) as $i => $action) {
            $action = (array) $action;
            $type = (string) ($action['type'] ?? '');
            $clean = ['type' => $type, ...Arr::only((array) $action, match ($type) {
                'assign_owner' => ['mode', 'user_id', 'role'],
                'set_field' => ['field', 'value'],
                'create_activity' => ['subject', 'activity_type', 'due_in_hours', 'assign_to', 'user_id'],
                'notify' => ['to', 'user_id', 'role', 'title', 'body'],
                'send_whatsapp_template' => ['template_id', 'params'],
                'send_whatsapp_text' => ['text'],
                default => [],
            })];

            $problem = match ($type) {
                'assign_owner' => ($clean['mode'] ?? 'user') === 'user' && empty($clean['user_id']) ? 'user' : null,
                'set_field' => $definition === null || ! $definition->hasField((string) ($clean['field'] ?? '')) ? 'field' : null,
                'create_activity' => blank($clean['subject'] ?? null) ? 'subject' : null,
                'notify' => blank($clean['title'] ?? null) ? 'title' : null,
                'send_whatsapp_template' => empty($clean['template_id']) ? 'template' : null,
                'send_whatsapp_text' => blank($clean['text'] ?? null) ? 'text' : null,
                'analyze_conversation' => null,
                default => 'type',
            };

            if ($problem !== null) {
                $errors["actions.$i"] = __('automation.errors.action_'.$problem);
            }

            $actions[] = $clean;
        }

        foreach ($data['conditions'] ?? [] as $i => $condition) {
            $allowed = [...array_keys($this->contextFields($definition, $data['trigger']))];

            if (! in_array($condition['field'], $allowed, true)) {
                $errors["conditions.$i"] = __('automation.errors.condition_field');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'name' => $data['name'],
            'is_active' => $data['is_active'] ?? true,
            'trigger' => $data['trigger'],
            'doctype' => $data['doctype'],
            'trigger_value' => ($data['trigger_value'] ?? null) ?: null,
            'conditions' => array_values(array_map(fn (array $c) => Arr::only($c, ['field', 'operator', 'value']), $data['conditions'] ?? [])),
            'actions' => $actions,
        ];
    }

    /**
     * Fields a condition can check.
     *
     * @return array<string, true>
     */
    private function contextFields(?DocTypeDefinition $definition, string $trigger): array
    {
        $fields = ['number' => true, 'owner_name' => true];

        $source = match (true) {
            $definition !== null => $definition->fields,
            $trigger === Rule::WHATSAPP_RECEIVED => $this->registry->get('Lead')->fields,
            default => [],
        };

        foreach ($source as $field) {
            $fields[$field->name] = true;
        }

        if ($trigger === Rule::WHATSAPP_RECEIVED) {
            $fields += ['message' => true, 'contact_name' => true, 'phone' => true];
        }

        return $fields;
    }

    private function authorize(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->isSystemManager(), 403);

        return $user;
    }
}
