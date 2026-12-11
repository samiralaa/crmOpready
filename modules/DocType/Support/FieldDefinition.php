<?php

declare(strict_types=1);

namespace Modules\DocType\Support;

use InvalidArgumentException;

/**
 * One field of a DocType, read from its JSON definition (or from the
 * tenant's custom_fields table when $custom is true).
 */
final class FieldDefinition
{
    /**
     * Properties a tenant may override through doctype_customizations.
     */
    public const CUSTOMIZABLE = [
        'label', 'required', 'hidden', 'read_only', 'in_list', 'in_filter',
        'options', 'default', 'hidden_for', 'read_only_for',
    ];

    /**
     * @param  array<string, string>  $label  locale => text
     * @param  string|list<array{value: string, label: array<string, string>|string}>|null  $options
     * @param  list<string>  $hiddenFor  roles that never see this field
     * @param  list<string>  $readOnlyFor  roles that see but cannot change it
     */
    public function __construct(
        public readonly string $name,
        public readonly FieldType $type,
        public readonly array $label,
        public readonly bool $required = false,
        public readonly bool $unique = false,
        public readonly bool $inList = false,
        public readonly bool $inFilter = false,
        public readonly bool $search = false,
        public readonly bool $readOnly = false,
        public readonly bool $hidden = false,
        public readonly string|array|null $options = null,
        public readonly ?string $target = null,
        public readonly mixed $default = null,
        public readonly ?int $length = null,
        public readonly array $hiddenFor = [],
        public readonly array $readOnlyFor = [],
        public readonly bool $custom = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, bool $custom = false): self
    {
        $name = (string) ($data['name'] ?? '');

        if (! preg_match('/^[a-z][a-z0-9_]{0,62}$/', $name)) {
            throw new InvalidArgumentException("Invalid field name [{$name}].");
        }

        $type = FieldType::tryFrom((string) ($data['type'] ?? ''));

        if ($type === null) {
            throw new InvalidArgumentException("Field [{$name}] has an unknown type [".($data['type'] ?? '').'].');
        }

        if (in_array($type, [FieldType::Link, FieldType::Table], true) && empty($data['target'])) {
            throw new InvalidArgumentException("{$type->value} field [{$name}] needs a target.");
        }

        if ($type === FieldType::Select && empty($data['options'])) {
            throw new InvalidArgumentException("Select field [{$name}] needs options.");
        }

        $label = $data['label'] ?? [];

        return new self(
            name: $name,
            type: $type,
            label: is_array($label) ? $label : ['ar' => (string) $label],
            required: (bool) ($data['required'] ?? false),
            unique: (bool) ($data['unique'] ?? false),
            inList: (bool) ($data['in_list'] ?? false),
            inFilter: (bool) ($data['in_filter'] ?? false),
            search: (bool) ($data['search'] ?? false),
            readOnly: (bool) ($data['read_only'] ?? false),
            hidden: (bool) ($data['hidden'] ?? false),
            options: $data['options'] ?? null,
            target: isset($data['target']) ? (string) $data['target'] : null,
            default: $data['default'] ?? null,
            length: isset($data['length']) ? (int) $data['length'] : null,
            hiddenFor: array_values((array) ($data['hidden_for'] ?? [])),
            readOnlyFor: array_values((array) ($data['read_only_for'] ?? [])),
            custom: $custom,
        );
    }

    public function label(string $locale): string
    {
        return $this->label[$locale] ?? $this->label['ar'] ?? $this->label['en'] ?? $this->name;
    }

    /**
     * A copy with the tenant's overrides applied. Unknown properties are ignored.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function with(array $overrides): self
    {
        $overrides = array_intersect_key($overrides, array_flip(self::CUSTOMIZABLE));

        if (isset($overrides['label']) && is_array($overrides['label'])) {
            $overrides['label'] = array_merge($this->label, $overrides['label']);
        }

        return self::fromArray(array_merge($this->toArray(), $overrides), $this->custom);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type->value,
            'label' => $this->label,
            'required' => $this->required,
            'unique' => $this->unique,
            'in_list' => $this->inList,
            'in_filter' => $this->inFilter,
            'search' => $this->search,
            'read_only' => $this->readOnly,
            'hidden' => $this->hidden,
            'options' => $this->options,
            'target' => $this->target,
            'default' => $this->default,
            'length' => $this->length,
            'hidden_for' => $this->hiddenFor,
            'read_only_for' => $this->readOnlyFor,
        ];
    }
}
