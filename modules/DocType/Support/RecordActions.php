<?php

declare(strict_types=1);

namespace Modules\DocType\Support;

/**
 * Extra buttons other modules put on a DocType's form (e.g. "WhatsApp" on a
 * lead). The DocType module knows nothing about those modules.
 */
final class RecordActions
{
    /** @var array<string, list<array{key: string, label: array<string, string>, icon: string, href: string, when_any: list<string>}>> */
    private array $actions = [];

    /**
     * @param  array<string, string>  $label  per locale
     * @param  string  $href  URL with {id} for the record id
     * @param  list<string>  $whenAny  show only when one of these fields has a value
     */
    public function add(string $doctype, string $key, array $label, string $icon, string $href, array $whenAny = []): void
    {
        $this->actions[$doctype][] = [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'href' => $href,
            'when_any' => $whenAny,
        ];
    }

    /**
     * @return list<array{key: string, label: string, icon: string, href: string, when_any: list<string>}>
     */
    public function for(string $doctype, string $locale): array
    {
        return array_map(fn (array $action) => [
            ...$action,
            'label' => $action['label'][$locale] ?? $action['label']['en'] ?? reset($action['label']),
        ], $this->actions[$doctype] ?? []);
    }
}
