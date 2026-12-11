<?php

declare(strict_types=1);

namespace Modules\DocType\Registry;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldDefinition;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Knows every DocType. Modules register folders of *.json definitions and
 * option sets; the registry parses them once and, inside a tenant, layers
 * that tenant's customizations and custom fields on top.
 */
class DocTypeRegistry
{
    /** @var list<string> */
    private array $paths = [];

    /** @var array<string, list<array{value: string, label: array<string, string>|string}>> */
    private array $optionSets = [];

    /** @var array<string, DocTypeDefinition>|null */
    private ?array $base = null;

    /** @var array<string, array<string, DocTypeDefinition>> tenant key => name => definition */
    private array $resolved = [];

    public function addPath(string $path): void
    {
        $this->paths[] = rtrim($path, '/\\');
        $this->base = null;
        $this->resolved = [];
    }

    public function addOptions(string $file): void
    {
        foreach ($this->readJson($file) as $set => $options) {
            $this->optionSets[(string) $set] = array_values((array) $options);
        }
    }

    /**
     * Definitions as shipped, without any tenant customization.
     *
     * @return array<string, DocTypeDefinition>
     */
    public function base(): array
    {
        if ($this->base !== null) {
            return $this->base;
        }

        $definitions = [];

        foreach ($this->paths as $path) {
            foreach (glob($path.'/*.json') ?: [] as $file) {
                try {
                    $definition = DocTypeDefinition::fromArray($this->readJson($file));
                } catch (InvalidArgumentException $e) {
                    throw new InvalidArgumentException("{$file}: {$e->getMessage()}", previous: $e);
                }

                if (isset($definitions[$definition->name])) {
                    throw new InvalidArgumentException("DocType [{$definition->name}] is defined twice ({$file}).");
                }

                $definitions[$definition->name] = $definition;
            }
        }

        ksort($definitions);

        return $this->base = $definitions;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->base());
    }

    public function has(string $nameOrSlug): bool
    {
        $name = $this->resolveName($nameOrSlug);

        return $name !== null && ! $this->base()[$name]->isChild;
    }

    /**
     * The definition as the current tenant sees it. Child DocTypes (rows of
     * another document) are not reachable on their own.
     */
    public function get(string $nameOrSlug): DocTypeDefinition
    {
        $definition = $this->resolve($nameOrSlug);

        if ($definition->isChild) {
            throw new NotFoundHttpException("Unknown DocType [{$nameOrSlug}].");
        }

        return $definition;
    }

    /**
     * A child DocType (e.g. QuoteItem), used by its parent's Table field.
     */
    public function child(string $name): DocTypeDefinition
    {
        $definition = $this->resolve($name);

        if (! $definition->isChild) {
            throw new InvalidArgumentException("DocType [{$name}] is not a child DocType.");
        }

        return $definition;
    }

    private function resolve(string $nameOrSlug): DocTypeDefinition
    {
        $name = $this->resolveName($nameOrSlug)
            ?? throw new NotFoundHttpException("Unknown DocType [{$nameOrSlug}].");

        if (! function_exists('tenancy') || ! tenancy()->initialized) {
            return $this->base()[$name];
        }

        $tenantKey = (string) tenant()->getTenantKey();

        return $this->resolved[$tenantKey][$name] ??= $this->applyTenantLayer($this->base()[$name]);
    }

    /**
     * Options of a Select field as value + label pairs (+ indicator colour when set).
     *
     * @return list<array{value: string, label: string, color?: string}>
     */
    public function options(FieldDefinition $field, string $locale): array
    {
        $options = is_string($field->options)
            ? ($this->optionSets[$field->options] ?? throw new InvalidArgumentException("Unknown option set [{$field->options}] on field [{$field->name}]."))
            : (array) $field->options;

        return array_map(function ($option) use ($locale): array {
            if (! is_array($option)) {
                return ['value' => (string) $option, 'label' => (string) $option];
            }

            $label = $option['label'] ?? $option['value'];

            return array_filter([
                'value' => (string) $option['value'],
                'label' => is_array($label) ? (string) ($label[$locale] ?? $label['ar'] ?? reset($label)) : (string) $label,
                'color' => isset($option['color']) ? (string) $option['color'] : null,
            ], fn ($value) => $value !== null);
        }, $options);
    }

    /**
     * @return list<string>
     */
    public function optionValues(FieldDefinition $field): array
    {
        return array_column($this->options($field, 'en'), 'value');
    }

    /**
     * Forget tenant layers, e.g. after a customization change or when a
     * long-running worker switches tenants.
     */
    public function flushTenantLayer(): void
    {
        $this->resolved = [];
    }

    private function resolveName(string $nameOrSlug): ?string
    {
        $base = $this->base();

        if (isset($base[$nameOrSlug])) {
            return $nameOrSlug;
        }

        $name = Str::studly($nameOrSlug);

        return isset($base[$name]) ? $name : null;
    }

    private function applyTenantLayer(DocTypeDefinition $definition): DocTypeDefinition
    {
        $fields = $definition->fields;

        // 1) Overrides on shipped fields and on the DocType itself
        $overrides = DB::table('doctype_customizations')
            ->where('doctype', $definition->name)
            ->get(['field', 'property', 'value']);

        $fieldOverrides = [];

        foreach ($overrides as $row) {
            $value = json_decode((string) $row->value, true);

            if ($row->field === null) {
                if ($row->property === 'label' && is_array($value)) {
                    $definition = $definition->withLabel($value);
                }

                continue;
            }

            $fieldOverrides[$row->field][$row->property] = $value;
        }

        foreach ($fieldOverrides as $fieldName => $properties) {
            if (isset($fields[$fieldName])) {
                $fields[$fieldName] = $fields[$fieldName]->with($properties);
            }
        }

        // 2) Fields the tenant added (stored in the `custom` JSONB column)
        $customFields = DB::table('custom_fields')
            ->where('doctype', $definition->name)
            ->orderBy('position')
            ->get();

        foreach ($customFields as $row) {
            if (isset($fields[$row->name])) {
                continue; // never shadow a shipped field
            }

            $fields[$row->name] = FieldDefinition::fromArray([
                'name' => $row->name,
                'type' => $row->type,
                'label' => json_decode((string) $row->label, true),
                'options' => $row->options !== null ? json_decode((string) $row->options, true) : null,
                'required' => (bool) $row->required,
                'in_list' => (bool) $row->in_list,
            ], custom: true);
        }

        return $definition->withFields($fields);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        try {
            $data = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException("Invalid JSON in {$file}: {$e->getMessage()}", previous: $e);
        }

        return is_array($data) ? $data : [];
    }
}
