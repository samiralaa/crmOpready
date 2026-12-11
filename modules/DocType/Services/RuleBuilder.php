<?php

declare(strict_types=1);

namespace Modules\DocType\Services;

use Illuminate\Validation\Rule;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldDefinition;
use Modules\DocType\Support\FieldType;

/**
 * Turns a DocType definition into Laravel validation rules.
 */
class RuleBuilder
{
    public function __construct(private readonly DocTypeRegistry $registry) {}

    /**
     * @param  list<string>  $skip  fields the current user may not change
     * @return array<string, list<mixed>>
     */
    public function rules(DocTypeDefinition $definition, ?int $ignoreId = null, bool $partial = false, array $skip = []): array
    {
        $rules = [];

        foreach ($definition->fields as $field) {
            if (! $field->type->isEditable() || $field->readOnly || in_array($field->name, $skip, true)) {
                continue;
            }

            if ($field->type === FieldType::Table) {
                $rules = [...$rules, ...$this->tableRules($field, $partial)];

                continue;
            }

            $key = $field->custom ? "custom.{$field->name}" : $field->name;

            $fieldRules = $partial ? ['sometimes'] : [];
            $fieldRules[] = $field->required ? 'required' : 'nullable';
            $fieldRules = [...$fieldRules, ...$this->typeRules($field)];

            if ($field->unique && ! $field->custom) {
                $fieldRules[] = Rule::unique($definition->table, $field->name)->ignore($ignoreId);
            }

            $rules[$key] = $fieldRules;
        }

        if ($definition->customFields() !== []) {
            $rules['custom'] = ['sometimes', 'array'];
        }

        return $rules;
    }

    /**
     * Human names for validation messages ("الاسم مطلوب" instead of "full_name").
     *
     * @return array<string, string>
     */
    public function attributes(DocTypeDefinition $definition, string $locale): array
    {
        $attributes = [];

        foreach ($definition->fields as $field) {
            $attributes[$field->custom ? "custom.{$field->name}" : $field->name] = $field->label($locale);

            if ($field->type === FieldType::Table) {
                foreach ($this->registry->child((string) $field->target)->fields as $childField) {
                    $attributes["{$field->name}.*.{$childField->name}"] = $childField->label($locale);
                }
            }
        }

        return $attributes;
    }

    /**
     * Rules for a child table: the list itself and each column of its rows.
     *
     * @return array<string, list<mixed>>
     */
    private function tableRules(FieldDefinition $field, bool $partial): array
    {
        $listRules = $partial ? ['sometimes'] : [];
        $listRules[] = $field->required ? 'required' : 'nullable';
        $listRules[] = 'array';

        if ($field->required) {
            $listRules[] = 'min:1';
        }

        $rules = [$field->name => $listRules];

        foreach ($this->registry->child((string) $field->target)->fields as $childField) {
            if (! $childField->type->isEditable() || $childField->readOnly || $childField->type === FieldType::Table) {
                continue;
            }

            $rules["{$field->name}.*.{$childField->name}"] = [
                $childField->required ? 'required' : 'nullable',
                ...$this->typeRules($childField),
            ];
        }

        return $rules;
    }

    /**
     * @return list<mixed>
     */
    private function typeRules(FieldDefinition $field): array
    {
        return match ($field->type) {
            FieldType::Data => ['string', 'max:'.($field->length ?? 255)],
            FieldType::Text => ['string', 'max:65535'],
            FieldType::TextEditor => ['string', 'max:200000'],
            FieldType::Int => ['integer', 'between:-2147483648,2147483647'],
            FieldType::Float => ['numeric'],
            FieldType::Currency => ['numeric', 'decimal:0,4', 'between:-99999999999999,99999999999999'],
            FieldType::Percent => ['numeric', 'between:0,100'],
            FieldType::Date => ['date_format:Y-m-d'],
            FieldType::Datetime => ['date'],
            FieldType::Check => ['boolean'],
            FieldType::Select => ['string', Rule::in($this->registry->optionValues($field))],
            FieldType::Link => ['integer', Rule::exists($this->linkTable((string) $field->target), 'id')],
            FieldType::Phone => ['string', 'max:32', 'regex:/^\+?[0-9][0-9\s\-()]{5,30}$/'],
            FieldType::Email => ['string', 'email', 'max:255'],
            FieldType::Table, FieldType::Attach => [],
        };
    }

    private function linkTable(string $target): string
    {
        return $target === 'User' ? 'users' : $this->registry->get($target)->table;
    }
}
