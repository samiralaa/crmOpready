<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Models\User;
use Modules\Core\Support\Workspace;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\RecordRepository;
use Modules\DocType\Support\DocTypeDefinition;

/**
 * Workspace pages: the home page (every workspace) or one workspace, with
 * number cards, shortcuts and link cards built from its DocTypes.
 */
class WorkspaceController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        DocTypeRegistry $registry,
        RecordRepository $records,
        ?string $workspaceKey = null,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $locale = app()->getLocale();

        $sections = $workspace->sectionsFor($user, $locale);

        if ($workspaceKey !== null) {
            $sections = array_values(array_filter($sections, fn (array $s) => $s['key'] === $workspaceKey));
            abort_if($sections === [], 404);
        }

        $numberCards = [];
        $shortcuts = [];
        $linkCards = [];

        foreach ($sections as $section) {
            $links = [];

            foreach ($section['doctypes'] as $definition) {
                $href = '/app/'.$definition->slug();
                $total = $records->count($definition, $user);
                $statuses = $this->statusCounts($definition, $user, $registry, $records, $locale);

                // One card per DocType; a workspace page adds the count per status under it.
                $numberCards[] = [
                    'label' => $definition->label($locale),
                    'count' => $total,
                    'href' => $href,
                    'color' => null,
                    'breakdown' => $workspaceKey !== null
                        ? array_values(array_filter($statuses, fn (array $status) => $status['count'] > 0))
                        : [],
                ];

                $first = $statuses[0] ?? null;

                $shortcuts[] = [
                    'label' => $definition->label($locale),
                    'href' => $href,
                    'icon' => $section['icon'],
                    'pill' => $first !== null && $first['count'] > 0
                        ? ['count' => $first['count'], 'label' => $first['label'], 'color' => $first['color'], 'href' => $first['href']]
                        : null,
                ];

                $links[] = ['label' => $definition->label($locale), 'href' => $href];
                $links[] = ['label' => __('doctype.new_link', ['doctype' => $definition->label($locale)]), 'href' => $href.'/new'];

                foreach ($statuses as $status) {
                    $links[] = ['label' => $status['label'], 'href' => $status['href'], 'count' => $status['count']];
                }
            }

            foreach ($section['links'] as $link) {
                $links[] = $link;
            }

            $linkCards[] = ['label' => $section['label'], 'icon' => $section['icon'], 'href' => $section['href'], 'links' => $links];
        }

        $current = $workspaceKey !== null ? $sections[0] : null;

        return Inertia::render('Workspace/Home', [
            'workspace' => $current !== null ? ['key' => $current['key'], 'label' => $current['label'], 'icon' => $current['icon']] : null,
            'number_cards' => $numberCards,
            'shortcuts' => $shortcuts,
            'link_cards' => $linkCards,
        ]);
    }

    /**
     * Record count per status value, in the order the options are defined.
     *
     * @return list<array{value: string, label: string, color: string|null, count: int, href: string}>
     */
    private function statusCounts(DocTypeDefinition $definition, User $user, DocTypeRegistry $registry, RecordRepository $records, string $locale): array
    {
        $field = $definition->statusField !== null ? $definition->field($definition->statusField) : null;

        if ($field === null || $field->options === null) {
            return [];
        }

        $counts = array_column($records->groupCounts($definition, $user, $field->name, 50), 'count', 'value');
        $result = [];

        foreach ($registry->options($field, $locale) as $option) {
            $result[] = [
                'value' => $option['value'],
                'label' => $option['label'],
                'color' => $option['color'] ?? null,
                'count' => (int) ($counts[$option['value']] ?? 0),
                'href' => '/app/'.$definition->slug().'?'.http_build_query(['filters' => [$field->name => $option['value']]]),
            ];
        }

        return $result;
    }
}
