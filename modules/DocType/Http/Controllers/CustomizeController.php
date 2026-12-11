<?php

declare(strict_types=1);

namespace Modules\DocType\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Models\User;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldDefinition;

/**
 * Settings → Customize fields: each company adds its own fields and renames
 * or hides ours, without code. Stored in the tenant layer, so our updates
 * never overwrite them.
 */
class CustomizeController
{
    /** Types a company can add (links and tables need a developer). */
    public const TYPES = ['Data', 'Text', 'Int', 'Float', 'Currency', 'Percent', 'Date', 'Datetime', 'Check', 'Select', 'Phone', 'Email'];

    public function __construct(private readonly DocTypeRegistry $registry) {}

    public function index(Request $request): Response
    {
        $this->authorize($request);
        $locale = app()->getLocale();

        $custom = DB::table('custom_fields')->selectRaw('doctype, count(*) as total')->groupBy('doctype')->pluck('total', 'doctype');
        $changes = DB::table('doctype_customizations')->selectRaw('doctype, count(*) as total')->groupBy('doctype')->pluck('total', 'doctype');

        $doctypes = collect($this->registry->names())
            ->filter(fn (string $name) => $this->registry->has($name))
            ->map(function (string $name) use ($locale, $custom, $changes) {
                $definition = $this->registry->get($name);

                return [
                    'name' => $name,
                    'slug' => $definition->slug(),
                    'label' => $definition->label($locale),
                    'fields' => count($definition->fields),
                    'custom' => (int) ($custom[$name] ?? 0),
                    'changes' => (int) ($changes[$name] ?? 0),
                ];
            })
            ->sortBy('label')
            ->values();

        return Inertia::render('Settings/Customize', ['doctypes' => $doctypes]);
    }

    public function show(Request $request, string $doctype): Response
    {
        $this->authorize($request);

        $definition = $this->registry->get($doctype);
        $locale = app()->getLocale();
        $locked = $this->locked($definition);

        $overrides = DB::table('doctype_customizations')
            ->where('doctype', $definition->name)
            ->whereNotNull('field')
            ->get(['field', 'property'])
            ->groupBy('field')
            ->map(fn ($rows) => $rows->pluck('property')->all());

        $standard = array_values(array_map(fn (FieldDefinition $field) => [
            'name' => $field->name,
            'label' => $field->label,
            'type' => $field->type->value,
            'required' => $field->required,
            'hidden' => $field->hidden,
            'in_list' => $field->inList,
            'locked' => in_array($field->name, $locked, true),
            'customized' => $overrides[$field->name] ?? [],
        ], array_filter($definition->fields, fn (FieldDefinition $field) => ! $field->custom)));

        $custom = DB::table('custom_fields')
            ->where('doctype', $definition->name)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'type' => $row->type,
                'label' => json_decode((string) $row->label, true),
                'options' => $row->options !== null ? json_decode((string) $row->options, true) : [],
                'required' => (bool) $row->required,
                'in_list' => (bool) $row->in_list,
            ]);

        return Inertia::render('Settings/CustomizeDocType', [
            'doctype' => ['name' => $definition->name, 'slug' => $definition->slug(), 'label' => $definition->label($locale)],
            'standard' => $standard,
            'custom' => $custom,
            'types' => self::TYPES,
        ]);
    }

    public function storeField(Request $request, string $doctype): RedirectResponse
    {
        $this->authorize($request);
        $definition = $this->registry->get($doctype);
        $data = $this->validated($request);

        DB::table('custom_fields')->insert([
            'doctype' => $definition->name,
            'name' => $this->uniqueName($definition, $data['label_en'] ?? null),
            'type' => $data['type'],
            'label' => json_encode($this->label($data), JSON_UNESCAPED_UNICODE),
            'options' => $data['type'] === 'Select' ? json_encode($data['options'], JSON_UNESCAPED_UNICODE) : null,
            'required' => $data['required'] ?? false,
            'in_list' => $data['in_list'] ?? false,
            'position' => (int) DB::table('custom_fields')->where('doctype', $definition->name)->max('position') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->registry->flushTenantLayer();

        return back()->with('success', __('doctype.customize.field_added', ['label' => $data['label_ar']]));
    }

    public function updateField(Request $request, string $doctype, int $id): RedirectResponse
    {
        $this->authorize($request);
        $definition = $this->registry->get($doctype);
        $row = DB::table('custom_fields')->where('doctype', $definition->name)->where('id', $id)->first() ?? abort(404);

        // The type cannot change: values already saved would no longer fit.
        $data = $this->validated($request, (string) $row->type);

        DB::table('custom_fields')->where('id', $id)->update([
            'label' => json_encode($this->label($data), JSON_UNESCAPED_UNICODE),
            'options' => $row->type === 'Select' ? json_encode($data['options'], JSON_UNESCAPED_UNICODE) : null,
            'required' => $data['required'] ?? false,
            'in_list' => $data['in_list'] ?? false,
            'updated_at' => now(),
        ]);

        $this->registry->flushTenantLayer();

        return back()->with('success', __('doctype.customize.saved'));
    }

    public function moveField(Request $request, string $doctype, int $id): RedirectResponse
    {
        $this->authorize($request);
        $definition = $this->registry->get($doctype);
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $ids = DB::table('custom_fields')->where('doctype', $definition->name)->orderBy('position')->orderBy('id')->pluck('id')->all();
        $index = array_search($id, $ids, true);
        $swap = $direction === 'up' ? $index - 1 : $index + 1;

        if ($index !== false && isset($ids[$swap])) {
            [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];

            foreach ($ids as $position => $fieldId) {
                DB::table('custom_fields')->where('id', $fieldId)->update(['position' => $position + 1]);
            }

            $this->registry->flushTenantLayer();
        }

        return back();
    }

    public function destroyField(Request $request, string $doctype, int $id): RedirectResponse
    {
        $this->authorize($request);
        $definition = $this->registry->get($doctype);

        // Values stay in each record's `custom` column, so re-adding a field
        // with the same name brings them back.
        DB::table('custom_fields')->where('doctype', $definition->name)->where('id', $id)->delete();
        $this->registry->flushTenantLayer();

        return back()->with('success', __('doctype.customize.field_removed'));
    }

    /**
     * Rename, hide or show one of our fields in this company.
     */
    public function updateStandard(Request $request, string $doctype, string $field): RedirectResponse
    {
        $this->authorize($request);
        $definition = $this->registry->get($doctype);
        $current = $definition->field($field);

        abort_if($current === null || $current->custom, 404);

        $data = $request->validate([
            'label_ar' => ['required', 'string', 'max:80'],
            'label_en' => ['nullable', 'string', 'max:80'],
            'hidden' => ['boolean'],
            'in_list' => ['boolean'],
            'reset' => ['boolean'],
        ]);

        $where = ['doctype' => $definition->name, 'field' => $field];

        if ($data['reset'] ?? false) {
            DB::table('doctype_customizations')->where($where)->delete();
            $this->registry->flushTenantLayer();

            return back()->with('success', __('doctype.customize.reset'));
        }

        $hidden = (bool) ($data['hidden'] ?? false);

        if ($hidden && in_array($field, $this->locked($definition), true)) {
            return back()->with('error', __('doctype.customize.cannot_hide'));
        }

        $this->override($where, 'label', array_filter(['ar' => $data['label_ar'], 'en' => $data['label_en'] ?? null]));
        $this->override($where, 'hidden', $hidden);
        $this->override($where, 'in_list', (bool) ($data['in_list'] ?? false));

        $this->registry->flushTenantLayer();

        return back()->with('success', __('doctype.customize.saved'));
    }

    /**
     * @param  array{doctype: string, field: string}  $where
     */
    private function override(array $where, string $property, mixed $value): void
    {
        DB::table('doctype_customizations')->updateOrInsert(
            [...$where, 'property' => $property],
            ['value' => json_encode($value, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /**
     * Fields a company may not hide: required ones, the title and the status.
     *
     * @return list<string>
     */
    private function locked(DocTypeDefinition $definition): array
    {
        $locked = [$definition->titleField, (string) $definition->statusField];

        foreach ($definition->fields as $field) {
            if ($field->required && ! $field->custom) {
                $locked[] = $field->name;
            }
        }

        return array_values(array_unique(array_filter($locked)));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?string $type = null): array
    {
        $data = $request->validate([
            'label_ar' => ['required', 'string', 'max:80'],
            'label_en' => ['nullable', 'string', 'max:80'],
            'type' => [$type === null ? 'required' : 'nullable', Rule::in(self::TYPES)],
            'options' => ['array', 'max:100'],
            'options.*' => ['nullable', 'string', 'max:100'],
            'required' => ['boolean'],
            'in_list' => ['boolean'],
        ]);

        $data['type'] = $type ?? $data['type'];
        $data['options'] = array_values(array_unique(array_filter(array_map(fn ($o) => trim((string) $o), $data['options'] ?? []), fn (string $o) => $o !== '')));

        if ($data['type'] === 'Select' && $data['options'] === []) {
            throw ValidationException::withMessages(['options' => __('doctype.customize.options_required')]);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function label(array $data): array
    {
        return array_filter(['ar' => (string) $data['label_ar'], 'en' => (string) ($data['label_en'] ?? '')], fn (string $v) => $v !== '');
    }

    /**
     * A stable key such as cf_branch, made from the English label when given.
     */
    private function uniqueName(DocTypeDefinition $definition, ?string $english): string
    {
        $base = Str::of((string) $english)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->limit(40, '')->toString();
        $base = 'cf_'.($base !== '' && preg_match('/^[a-z]/', $base) ? $base : 'field');

        $taken = array_merge(array_keys($definition->fields), DB::table('custom_fields')->where('doctype', $definition->name)->pluck('name')->all());
        $name = $base;
        $n = 2;

        while (in_array($name, $taken, true)) {
            $name = $base.'_'.$n++;
        }

        return $name;
    }

    private function authorize(Request $request): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->isSystemManager(), 403);
    }
}
