<?php

declare(strict_types=1);

namespace Modules\DocType\Services;

use Modules\Core\Models\User;
use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldDefinition;
use Modules\DocType\Support\FieldType;
use Modules\DocType\Support\RecordActions;

/**
 * The definition as the frontend needs it for one user: labels in the
 * current language, options resolved, hidden fields removed, locked fields
 * marked read-only, child tables described, and what the user may do.
 */
class SchemaPresenter
{
    /** @var array<string, list<array{value: int, label: string}>> Link options per target, per request */
    private array $linkOptions = [];

    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly PermissionResolver $permissions,
        private readonly RecordRepository $records,
        private readonly RecordActions $actions,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forUser(DocTypeDefinition $definition, User $user, string $locale): array
    {
        $hidden = $this->permissions->hiddenFields($definition, $user);
        $locked = $this->permissions->readOnlyFields($definition, $user);

        $fields = [];

        foreach ($definition->fields as $field) {
            if (in_array($field->name, $hidden, true)) {
                continue;
            }

            $fields[$field->name] = $this->field($field, $user, $locale, in_array($field->name, $locked, true));
        }

        $listFields = array_keys(array_filter($fields, fn (array $f) => $f['in_list'] && $f['type'] !== 'Table'));

        if ($definition->titleField !== 'number' && isset($fields[$definition->titleField])) {
            $listFields = array_values(array_unique([$definition->titleField, ...$listFields]));
        }

        return [
            'name' => $definition->name,
            'slug' => $definition->slug(),
            'label' => $definition->label($locale),
            'title_field' => $definition->titleField,
            'status_field' => $definition->statusField,
            'fields' => array_values($fields),
            'layout' => $this->layout($definition, $fields, $locale),
            'list_fields' => $listFields,
            'filter_fields' => array_keys(array_filter($fields, fn (array $f) => $f['in_filter'])),
            'abilities' => $this->permissions->abilities($definition, $user),
            'print_url' => $definition->printUrl,
            'actions' => $this->actions->for($definition->name, $locale),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function field(FieldDefinition $field, User $user, string $locale, bool $locked): array
    {
        $schema = [
            'name' => $field->name,
            'type' => $field->type->value,
            'label' => $field->label($locale),
            'required' => $field->required,
            'read_only' => $field->readOnly || ! $field->type->isEditable() || $locked,
            'hidden' => $field->hidden,
            'in_list' => $field->inList,
            'in_filter' => $field->inFilter,
            'custom' => $field->custom,
            'default' => $field->default,
            'target' => $field->target,
            'target_slug' => null,
            'options' => $this->options($field, $user, $locale),
        ];

        if ($field->type === FieldType::Link && $field->target !== 'User' && $this->registry->has((string) $field->target)) {
            $schema['target_slug'] = $this->registry->get((string) $field->target)->slug();
        }

        if ($field->type === FieldType::Table) {
            $child = $this->registry->child((string) $field->target);
            $schema['child'] = array_values(array_map(
                fn (FieldDefinition $childField) => $this->field($childField, $user, $locale, $locked),
                $child->columnFields(),
            ));
        }

        return $schema;
    }

    /**
     * Sections from the definition's layout, with any field not placed there
     * (e.g. the tenant's custom fields) in a final "More fields" section.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @return list<array{label: string|null, columns: list<list<string>>}>
     */
    private function layout(DocTypeDefinition $definition, array $fields, string $locale): array
    {
        $sections = [];
        $placed = [];

        foreach ($definition->layout as $section) {
            $columns = [];

            foreach ((array) ($section['columns'] ?? []) as $column) {
                $visible = array_values(array_filter((array) $column, fn ($name) => isset($fields[$name]) && ! $fields[$name]['hidden']));
                $placed = [...$placed, ...(array) $column];

                if ($visible !== []) {
                    $columns[] = $visible;
                }
            }

            if ($columns !== []) {
                $label = $section['section'] ?? null;
                $sections[] = [
                    'label' => is_array($label) ? ($label[$locale] ?? $label['ar'] ?? null) : $label,
                    'columns' => $columns,
                ];
            }
        }

        $rest = array_values(array_filter(
            array_keys($fields),
            fn (string $name) => ! in_array($name, $placed, true) && ! $fields[$name]['hidden'],
        ));

        if ($rest !== []) {
            $sections[] = [
                'label' => $sections === [] ? null : __('doctype.more_fields'),
                'columns' => [$rest],
            ];
        }

        return $sections;
    }

    /**
     * @return list<array{value: string|int, label: string, color?: string}>
     */
    private function options(FieldDefinition $field, User $user, string $locale): array
    {
        return match ($field->type) {
            FieldType::Select => $this->registry->options($field, $locale),
            FieldType::Link => $this->linkOptions((string) $field->target, $user),
            default => [],
        };
    }

    /**
     * Choices for a Link field: users, or the target DocType's records the
     * user can see (up to 500; a searchable picker comes later).
     *
     * @return list<array{value: int, label: string}>
     */
    private function linkOptions(string $target, User $user): array
    {
        if (isset($this->linkOptions[$target])) {
            return $this->linkOptions[$target];
        }

        if ($target === 'User') {
            return $this->linkOptions[$target] = User::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name'])
                ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])
                ->values()
                ->all();
        }

        if (! $this->registry->has($target)) {
            return [];
        }

        $definition = $this->registry->get($target);

        if (! $this->permissions->can($definition, $user, PermissionResolver::READ)) {
            return [];
        }

        $title = $definition->titleField;

        return $this->linkOptions[$target] = $this->records->query($definition, $user)
            ->orderBy($title === 'number' ? 'number' : $title)
            ->limit(500)
            ->get(array_values(array_unique(['id', 'number', $title])))
            ->map(fn (DynamicRecord $record) => [
                'value' => (int) $record->getKey(),
                'label' => $title === 'number'
                    ? (string) $record->getAttribute('number')
                    : (string) ($record->getAttribute($title) ?? $record->getAttribute('number')),
            ])
            ->values()
            ->all();
    }
}
