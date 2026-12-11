<?php

declare(strict_types=1);

namespace Modules\DocType\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A document type (Lead, Deal, Quote...) as read from its JSON definition,
 * optionally with the tenant's customizations layered on top.
 */
final class DocTypeDefinition
{
    /**
     * Columns every DocType table has, managed by the engine.
     */
    public const SYSTEM_COLUMNS = ['id', 'number', 'owner_id', 'custom', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * @param  array<string, string>  $label
     * @param  array<string, FieldDefinition>  $fields
     * @param  list<array{section?: array<string, string>, columns?: list<list<string>>}>  $layout
     * @param  list<array<string, mixed>>  $permissions
     */
    public function __construct(
        public readonly string $name,
        public readonly array $label,
        public readonly string $module,
        public readonly string $table,
        public readonly ?string $naming,
        public readonly string $titleField,
        public readonly array $fields,
        public readonly array $layout,
        public readonly array $permissions,
        public readonly bool $trackChanges = true,
        public readonly string $defaultSort = '-created_at',
        public readonly ?string $statusField = null,
        public readonly bool $isChild = false,
        public readonly ?string $printUrl = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $name = (string) ($data['name'] ?? '');

        if (! preg_match('/^[A-Z][A-Za-z0-9]{1,62}$/', $name)) {
            throw new InvalidArgumentException("Invalid DocType name [{$name}].");
        }

        $fields = [];

        foreach ((array) ($data['fields'] ?? []) as $fieldData) {
            $field = FieldDefinition::fromArray((array) $fieldData);

            if (isset($fields[$field->name]) || in_array($field->name, ['id', 'number', 'custom', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'], true)) {
                throw new InvalidArgumentException("DocType [{$name}] has a duplicate or reserved field [{$field->name}].");
            }

            $fields[$field->name] = $field;
        }

        $titleField = (string) ($data['title_field'] ?? array_key_first($fields) ?? 'number');

        if ($titleField !== 'number' && ! isset($fields[$titleField])) {
            throw new InvalidArgumentException("DocType [{$name}] title field [{$titleField}] does not exist.");
        }

        $label = $data['label'] ?? $name;

        return new self(
            name: $name,
            label: is_array($label) ? $label : ['ar' => (string) $label],
            module: (string) ($data['module'] ?? 'Core'),
            table: (string) ($data['table'] ?? Str::snake(Str::pluralStudly($name))),
            naming: isset($data['naming']) ? (string) $data['naming'] : null,
            titleField: $titleField,
            fields: $fields,
            layout: array_values((array) ($data['layout'] ?? [])),
            permissions: array_values((array) ($data['permissions'] ?? [])),
            trackChanges: (bool) ($data['track_changes'] ?? true),
            defaultSort: (string) ($data['sort'] ?? '-created_at'),
            statusField: $data['status_field'] ?? (isset($fields['status']) ? 'status' : null),
            isChild: (bool) ($data['is_child'] ?? false),
            printUrl: isset($data['print']) ? (string) $data['print'] : null,
        );
    }

    public function slug(): string
    {
        return Str::kebab($this->name);
    }

    public function label(string $locale): string
    {
        return $this->label[$locale] ?? $this->label['ar'] ?? $this->label['en'] ?? $this->name;
    }

    public function field(string $name): ?FieldDefinition
    {
        return $this->fields[$name] ?? null;
    }

    public function hasField(string $name): bool
    {
        return isset($this->fields[$name]);
    }

    /**
     * Column that decides "own" records for record-level permissions.
     */
    public function ownerField(): string
    {
        return $this->hasField('owner_id') ? 'owner_id' : 'created_by';
    }

    /**
     * @return array<string, FieldDefinition>
     */
    public function columnFields(): array
    {
        return array_filter($this->fields, fn (FieldDefinition $f) => ! $f->custom && $f->type->hasColumn());
    }

    /**
     * Child-table fields (e.g. quote items).
     *
     * @return array<string, FieldDefinition>
     */
    public function tableFields(): array
    {
        return array_filter($this->fields, fn (FieldDefinition $f) => $f->type === FieldType::Table);
    }

    /**
     * @return array<string, FieldDefinition>
     */
    public function customFields(): array
    {
        return array_filter($this->fields, fn (FieldDefinition $f) => $f->custom);
    }

    /**
     * @return array<string, FieldDefinition>
     */
    public function searchFields(): array
    {
        return array_filter($this->columnFields(), fn (FieldDefinition $f) => $f->search);
    }

    /**
     * @return array<string, FieldDefinition>
     */
    public function filterFields(): array
    {
        return array_filter($this->columnFields(), fn (FieldDefinition $f) => $f->inFilter);
    }

    /**
     * Columns the list can be sorted by.
     *
     * @return list<string>
     */
    public function sortableColumns(): array
    {
        $fields = array_keys(array_filter(
            $this->columnFields(),
            fn (FieldDefinition $f) => $f->inList || $f->inFilter,
        ));

        return array_values(array_unique([...$fields, 'number', 'created_at', 'updated_at']));
    }

    /**
     * Eloquent casts for records of this DocType.
     *
     * @return array<string, string>
     */
    public function casts(): array
    {
        $casts = ['custom' => 'array'];

        foreach ($this->columnFields() as $field) {
            if ($cast = $field->type->cast()) {
                $casts[$field->name] = $cast;
            }
        }

        return $casts;
    }

    /**
     * A copy with a different set of fields (used for tenant customizations).
     *
     * @param  array<string, FieldDefinition>  $fields
     */
    public function withFields(array $fields): self
    {
        return new self(
            name: $this->name,
            label: $this->label,
            module: $this->module,
            table: $this->table,
            naming: $this->naming,
            titleField: $this->titleField,
            fields: $fields,
            layout: $this->layout,
            permissions: $this->permissions,
            trackChanges: $this->trackChanges,
            defaultSort: $this->defaultSort,
            statusField: $this->statusField,
            isChild: $this->isChild,
            printUrl: $this->printUrl,
        );
    }

    /**
     * @param  array<string, string>  $label
     */
    public function withLabel(array $label): self
    {
        return new self(
            name: $this->name,
            label: array_merge($this->label, $label),
            module: $this->module,
            table: $this->table,
            naming: $this->naming,
            titleField: $this->titleField,
            fields: $this->fields,
            layout: $this->layout,
            permissions: $this->permissions,
            trackChanges: $this->trackChanges,
            defaultSort: $this->defaultSort,
            statusField: $this->statusField,
            isChild: $this->isChild,
            printUrl: $this->printUrl,
        );
    }
}
