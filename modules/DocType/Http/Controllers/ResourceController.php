<?php

declare(strict_types=1);

namespace Modules\DocType\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Core\Models\User;
use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\RecordRepository;

/**
 * GET/POST/PUT/DELETE /api/v1/resource/{doctype} for every DocType.
 */
class ResourceController extends Controller
{
    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
    ) {}

    public function index(Request $request, string $doctype): JsonResponse
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $page = $this->records->paginate($definition, $user, $request->query());

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (DynamicRecord $record) => $this->records->serialize($definition, $user, $record))
                ->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function store(Request $request, string $doctype): JsonResponse
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $record = $this->records->create($definition, $user, $request->all());

        return response()->json(['data' => $this->records->serialize($definition, $user, $record, withTables: true)], 201);
    }

    public function show(Request $request, string $doctype, string $id): JsonResponse
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $record = $this->records->find($definition, $user, (int) $id);

        return response()->json(['data' => $this->records->serialize($definition, $user, $record, withTables: true)]);
    }

    public function update(Request $request, string $doctype, string $id): JsonResponse
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $record = $this->records->find($definition, $user, (int) $id);
        $record = $this->records->update($definition, $user, $record, $request->all());

        return response()->json(['data' => $this->records->serialize($definition, $user, $record, withTables: true)]);
    }

    public function destroy(Request $request, string $doctype, string $id): Response
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $this->records->delete($definition, $user, $this->records->find($definition, $user, (int) $id));

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
