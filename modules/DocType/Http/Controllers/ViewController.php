<?php

declare(strict_types=1);

namespace Modules\DocType\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Models\User;
use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\PermissionResolver;
use Modules\DocType\Services\RecordRepository;
use Modules\DocType\Services\SchemaPresenter;
use Modules\DocType\Support\FieldType;

/**
 * List and form screens generated from DocType definitions.
 */
class ViewController extends Controller
{
    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
        private readonly SchemaPresenter $schemas,
        private readonly PermissionResolver $permissions,
    ) {}

    public function index(Request $request, string $doctype): Response
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $page = $this->records->paginate($definition, $user, $request->query());

        return Inertia::render('DocType/List', [
            'schema' => $this->schemas->forUser($definition, $user, app()->getLocale()),
            'records' => [
                'data' => collect($page->items())
                    ->map(fn (DynamicRecord $record) => $this->records->serialize($definition, $user, $record))
                    ->values(),
                'meta' => [
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ],
            'query' => [
                'q' => (string) $request->query('q', ''),
                'filters' => (object) (array) $request->query('filters', []),
                'sort' => (string) $request->query('sort', $definition->defaultSort),
                'per_page' => $page->perPage(),
            ],
            // "Group by" counts for the list sidebar (owner, status, source...)
            'sidebar' => fn () => array_map(
                fn (string $field) => [
                    'field' => $field,
                    'counts' => $this->records->groupCounts($definition, $user, $field),
                ],
                array_keys($definition->filterFields()),
            ),
        ]);
    }

    /**
     * Board view: one column per value of the status field (e.g. deal stages).
     */
    public function kanban(Request $request, string $doctype): Response
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);
        $statusField = $definition->statusField !== null ? $definition->field($definition->statusField) : null;

        abort_if($statusField === null || $statusField->options === null, 404);

        $sumField = $definition->field('amount')?->type === FieldType::Currency ? 'amount' : null;
        $params = $request->query();

        $columns = array_map(function (array $option) use ($definition, $user, $statusField, $sumField, $params): array {
            $query = fn () => $this->records->filtered($definition, $user, $params)->where($statusField->name, $option['value']);

            return [
                ...$option,
                'count' => $query()->count(),
                'sum' => $sumField !== null ? (float) $query()->sum($sumField) : null,
                'records' => $query()
                    ->orderByDesc('updated_at')
                    ->limit(50)
                    ->get()
                    ->map(fn (DynamicRecord $record) => $this->records->serialize($definition, $user, $record))
                    ->values(),
            ];
        }, $this->registry->options($statusField, app()->getLocale()));

        return Inertia::render('DocType/Kanban', [
            'schema' => $this->schemas->forUser($definition, $user, app()->getLocale()),
            'columns' => $columns,
            'sum_field' => $sumField,
            'query' => [
                'q' => (string) $request->query('q', ''),
                'filters' => (object) (array) $request->query('filters', []),
            ],
        ]);
    }

    public function create(Request $request, string $doctype): Response
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $this->permissions->authorize($definition, $user, PermissionResolver::CREATE);

        return Inertia::render('DocType/Form', [
            'schema' => $this->schemas->forUser($definition, $user, app()->getLocale()),
            'record' => null,
            'history' => [],
        ]);
    }

    public function store(Request $request, string $doctype): RedirectResponse
    {
        $definition = $this->registry->get($doctype);

        $record = $this->records->create($definition, $this->user($request), $request->all());

        return redirect()
            ->route('doctype.edit', ['doctype' => $definition->slug(), 'id' => $record->getKey()])
            ->with('success', __('doctype.created', ['number' => $record->getAttribute('number')]));
    }

    public function edit(Request $request, string $doctype, string $id): Response
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $record = $this->records->find($definition, $user, (int) $id);

        return Inertia::render('DocType/Form', [
            'schema' => $this->schemas->forUser($definition, $user, app()->getLocale()),
            'record' => $this->records->serialize($definition, $user, $record, withTables: true),
            'history' => $this->records->history($definition, $record),
        ]);
    }

    public function update(Request $request, string $doctype, string $id): RedirectResponse
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $record = $this->records->find($definition, $user, (int) $id);
        $this->records->update($definition, $user, $record, $request->all());

        return back()->with('success', __('doctype.saved'));
    }

    public function destroy(Request $request, string $doctype, string $id): RedirectResponse
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $this->records->delete($definition, $user, $this->records->find($definition, $user, (int) $id));

        return redirect()
            ->route('doctype.index', ['doctype' => $definition->slug()])
            ->with('success', __('doctype.deleted'));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
