<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Modules\Core\Models\User;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\PermissionResolver;
use Modules\DocType\Support\DocTypeDefinition;

/**
 * Workspaces (sidebar sections). Each module registers its own workspace
 * and the DocTypes in it; users only see what they may read.
 */
class Workspace
{
    /** @var array<string, array{key: string, label: array<string, string>, icon: string, doctypes: list<string>, order: int}> */
    private array $sections = [];

    /** @var array<string, list<array{label: array<string, string>, href: string, role: string|null}>> extra links (reports, settings) per section */
    private array $links = [];

    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly PermissionResolver $permissions,
    ) {}

    /**
     * @param  array<string, string>  $label
     * @param  list<string>  $doctypes
     */
    public function addSection(string $key, array $label, string $icon, array $doctypes, int $order = 100): void
    {
        $this->sections[$key] = [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'doctypes' => $doctypes,
            'order' => $order,
        ];
    }

    /**
     * Add DocTypes to a workspace another module created (e.g. settings).
     *
     * @param  list<string>  $doctypes
     */
    public function addDocTypes(string $section, array $doctypes): void
    {
        if (isset($this->sections[$section])) {
            $this->sections[$section]['doctypes'] = array_values(array_unique([...$this->sections[$section]['doctypes'], ...$doctypes]));
        }
    }

    /**
     * A non-DocType page in a workspace (a report, a settings screen).
     * With $role, only users with that role (or System Manager) see it.
     *
     * @param  array<string, string>  $label
     */
    public function addLink(string $section, array $label, string $href, ?string $role = null): void
    {
        $this->links[$section][] = ['label' => $label, 'href' => $href, 'role' => $role];
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->sections);
    }

    /**
     * Workspaces the user can open, each with the DocTypes they may read.
     *
     * @return list<array{key: string, label: string, icon: string, href: string, doctypes: list<DocTypeDefinition>, links: list<array{label: string, href: string}>}>
     */
    public function sectionsFor(User $user, string $locale): array
    {
        $sections = $this->sections;
        uasort($sections, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        $result = [];

        foreach ($sections as $section) {
            $doctypes = [];

            foreach ($section['doctypes'] as $name) {
                if (! $this->registry->has($name)) {
                    continue;
                }

                $definition = $this->registry->get($name);

                if ($this->permissions->can($definition, $user, PermissionResolver::READ)) {
                    $doctypes[] = $definition;
                }
            }

            $links = [];

            foreach ($this->links[$section['key']] ?? [] as $link) {
                if ($link['role'] === null || $user->isSystemManager() || $user->hasRole($link['role'])) {
                    $links[] = ['label' => $link['label'][$locale] ?? $link['label']['ar'] ?? $link['href'], 'href' => $link['href']];
                }
            }

            if ($doctypes !== [] || $links !== []) {
                $result[] = [
                    'key' => $section['key'],
                    'label' => $section['label'][$locale] ?? $section['label']['ar'] ?? $section['key'],
                    'icon' => $section['icon'],
                    'href' => '/app/'.$section['key'],
                    'doctypes' => $doctypes,
                    'links' => $links,
                ];
            }
        }

        return $result;
    }

    /**
     * Sidebar data shared with every page.
     *
     * @return list<array{key: string, label: string, icon: string, href: string, items: list<array{doctype: string|null, label: string, href: string}>}>
     */
    public function menuFor(User $user, string $locale): array
    {
        return array_map(fn (array $section): array => [
            'key' => $section['key'],
            'label' => $section['label'],
            'icon' => $section['icon'],
            'href' => $section['href'],
            'items' => [
                ...array_map(fn (DocTypeDefinition $definition): array => [
                    'doctype' => $definition->name,
                    'label' => $definition->label($locale),
                    'href' => '/app/'.$definition->slug(),
                ], $section['doctypes']),
                ...array_map(fn (array $link): array => ['doctype' => null, ...$link], $section['links']),
            ],
        ], $this->sectionsFor($user, $locale));
    }
}
