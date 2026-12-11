<?php

declare(strict_types=1);

namespace Modules\DocType\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Models\User;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Services\ImportNormalizer;
use Modules\DocType\Services\PermissionResolver;
use Modules\DocType\Services\RecordRepository;
use Modules\DocType\Services\SchemaPresenter;
use Modules\DocType\Support\FieldDefinition;
use Modules\DocType\Support\FieldType;
use Modules\DocType\Support\ImportContext;

/**
 * Import any DocType from Excel or CSV. The browser reads the file and sends
 * rows in batches; each row goes through the same checks as the form.
 */
class ImportController
{
    public function __construct(
        private readonly DocTypeRegistry $registry,
        private readonly RecordRepository $records,
        private readonly PermissionResolver $permissions,
    ) {}

    public function show(Request $request, SchemaPresenter $schemas, string $doctype): Response
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);
        $locale = app()->getLocale();

        $this->permissions->authorize($definition, $user, PermissionResolver::CREATE);

        $locked = $this->permissions->readOnlyFields($definition, $user);
        $hidden = $this->permissions->hiddenFields($definition, $user);

        $fields = array_values(array_map(
            fn (FieldDefinition $field) => [
                'name' => $field->name,
                'label' => $field->label($locale),
                'labels' => array_values(array_unique([...array_values($field->label), $field->name])),
                'type' => $field->type->value,
                'required' => $field->required,
                'unique' => $field->unique,
                'options' => $field->type === FieldType::Select ? $this->registry->options($field, $locale) : null,
            ],
            array_filter(
                $definition->fields,
                fn (FieldDefinition $field) => $field->type->isEditable()
                    && $field->type !== FieldType::Table
                    && ! $field->readOnly
                    && ! in_array($field->name, [...$locked, ...$hidden], true),
            ),
        ));

        return Inertia::render('DocType/Import', [
            'schema' => $schemas->forUser($definition, $user, $locale),
            'fields' => $fields,
        ]);
    }

    public function store(Request $request, ImportNormalizer $normalizer, string $doctype): JsonResponse
    {
        $definition = $this->registry->get($doctype);
        $user = $this->user($request);

        $this->permissions->authorize($definition, $user, PermissionResolver::CREATE);

        $data = $request->validate([
            'rows' => ['required', 'array', 'max:200'],
            'rows.*' => ['array'],
            'first_row' => ['integer', 'min:1'],
            'run_automation' => ['boolean'],
        ]);

        $first = (int) ($data['first_row'] ?? 2);
        $created = 0;
        $errors = [];

        ImportContext::run(! ($data['run_automation'] ?? false), function () use ($data, $definition, $user, $normalizer, $first, &$created, &$errors): void {
            foreach (array_values($data['rows']) as $i => $row) {
                try {
                    $this->records->create($definition, $user, $normalizer->row($definition, (array) $row));
                    $created++;
                } catch (ValidationException $e) {
                    $errors[] = ['row' => $first + $i, 'messages' => array_values(array_unique(collect($e->errors())->flatten()->all()))];
                }
            }
        });

        return response()->json(['created' => $created, 'errors' => $errors]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
