<?php

declare(strict_types=1);

namespace Modules\DocType\Services;

use DateTimeInterface;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Core\Models\User;
use Modules\DocType\Events\DocumentDeleting;
use Modules\DocType\Events\DocumentSaved;
use Modules\DocType\Events\DocumentSaving;
use Modules\DocType\Events\StatusChanged;
use Modules\DocType\Models\ChildRecord;
use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Models\RecordAccessScope;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldDefinition;
use Spatie\Activitylog\Models\Activity;

/**
 * The only way screens and the API read or change DocType records.
 * Every call goes through permissions, validation, naming, events and the
 * change log, so behaviour is identical wherever a record is touched.
 */
class RecordRepository
{
    public function __construct(
        private readonly RuleBuilder $rules,
        private readonly NamingService $naming,
        private readonly PermissionResolver $permissions,
        private readonly DocTypeRegistry $registry,
        private readonly Dispatcher $events,
    ) {}

    /**
     * A query limited to what $user may see for $action.
     *
     * @return Builder<DynamicRecord>
     */
    public function query(DocTypeDefinition $definition, User $user, string $action = PermissionResolver::READ): Builder
    {
        $scope = $this->permissions->authorize($definition, $user, $action);

        $query = DynamicRecord::forDocType($definition)->newQuery();

        if ($scope === PermissionResolver::SCOPE_OWN) {
            $query->withGlobalScope('record_access', new RecordAccessScope($definition->ownerField(), $user->id));
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $params  q, filters[field], sort (-field for desc), per_page
     * @return LengthAwarePaginator<int, DynamicRecord>
     */
    public function paginate(DocTypeDefinition $definition, User $user, array $params = []): LengthAwarePaginator
    {
        $query = $this->filtered($definition, $user, $params);

        [$column, $direction] = $this->sort($definition, (string) ($params['sort'] ?? $definition->defaultSort));

        $query->orderBy($column, $direction)->orderByDesc('id');

        $perPage = max(1, min((int) ($params['per_page'] ?? 20), 500));

        return $query->paginate($perPage);
    }

    /**
     * Search (q) and field filters applied to the user's visible records.
     *
     * @param  array<string, mixed>  $params
     * @return Builder<DynamicRecord>
     */
    public function filtered(DocTypeDefinition $definition, User $user, array $params = []): Builder
    {
        $query = $this->query($definition, $user);

        $search = trim((string) ($params['q'] ?? ''));

        if ($search !== '') {
            $term = '%'.addcslashes($search, '%_\\').'%';

            $query->where(function (Builder $where) use ($definition, $term): void {
                $where->whereLike('number', $term);

                foreach (array_keys($definition->searchFields()) as $column) {
                    $where->orWhereLike($column, $term);
                }
            });
        }

        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];

        foreach ($definition->filterFields() as $field) {
            $value = $filters[$field->name] ?? null;

            if ($value !== null && $value !== '') {
                $query->where($field->name, $value);
            }
        }

        return $query;
    }

    /**
     * How many visible records have each value of $column (most common first),
     * for the list sidebar and workspace cards.
     *
     * @return list<array{value: mixed, count: int}>
     */
    public function groupCounts(DocTypeDefinition $definition, User $user, string $column, int $limit = 10): array
    {
        if (! array_key_exists($column, $definition->columnFields())) {
            return [];
        }

        return $this->query($definition, $user)
            ->toBase()
            ->select($column)
            ->selectRaw('count(*) as aggregate')
            ->whereNotNull($column)
            ->groupBy($column)
            ->orderByDesc('aggregate')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => ['value' => $row->{$column}, 'count' => (int) $row->aggregate])
            ->values()
            ->all();
    }

    public function find(DocTypeDefinition $definition, User $user, int $id): DynamicRecord
    {
        /** @var DynamicRecord */
        return $this->query($definition, $user)->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $where
     */
    public function count(DocTypeDefinition $definition, User $user, array $where = []): int
    {
        return $this->query($definition, $user)->where($where)->count();
    }

    /**
     * @param  array<string, mixed>  $input  flat field => value (custom fields and child rows included)
     */
    public function create(DocTypeDefinition $definition, User $user, array $input): DynamicRecord
    {
        $this->permissions->authorize($definition, $user, PermissionResolver::CREATE);

        [$data, $tables] = $this->validate($definition, $user, $this->withDefaults($definition, $input), null);

        return DB::transaction(function () use ($definition, $user, $data, $tables): DynamicRecord {
            $record = DynamicRecord::forDocType($definition);
            $this->fill($record, $data);

            foreach ($definition->tableFields() as $name => $field) {
                $record->setChildRows($name, $tables[$name] ?? []);
            }

            if ($definition->hasField('owner_id') && $record->getAttribute('owner_id') === null) {
                $record->setAttribute('owner_id', $user->id);
            }

            $record->setAttribute('number', $this->naming->next($definition));
            $record->setAttribute('created_by', $user->id);
            $record->setAttribute('updated_by', $user->id);

            $this->events->dispatch(new DocumentSaving($definition, $record, $user));
            $record->save();
            $this->saveChildRows($definition, $record);
            $record->refresh(); // pick up database defaults
            $this->events->dispatch(new DocumentSaved($definition, $record, $user));

            $created = array_filter($this->values($definition, $record->attributesToArray()), fn ($value) => $value !== null);

            foreach (array_keys($definition->tableFields()) as $name) {
                $created[$name] = count($this->childRows($definition, $record, $name));
            }

            $this->log($definition, $user, $record, 'created', [], $created);

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $input  only the fields being changed
     */
    public function update(DocTypeDefinition $definition, User $user, DynamicRecord $record, array $input): DynamicRecord
    {
        $this->permissions->authorizeRecord($definition, $user, PermissionResolver::WRITE, $record);

        [$data, $tables] = $this->validate($definition, $user, $input, $record);

        return DB::transaction(function () use ($definition, $user, $record, $data, $tables): DynamicRecord {
            $statusField = $definition->statusField;
            $previousStatus = $statusField !== null ? $record->getAttribute($statusField) : null;

            $this->fill($record, $data);

            // Child tables: only the ones sent, and only if their rows changed.
            $oldTables = [];

            foreach ($tables as $name => $rows) {
                $current = $this->childRows($definition, $record, $name);

                if ($this->rowsDiffer($current, $rows)) {
                    $oldTables[$name] = count($current);
                    $record->setChildRows($name, $rows);
                }
            }

            if (! $record->isDirty() && $oldTables === []) {
                return $record;
            }

            $this->events->dispatch(new DocumentSaving($definition, $record, $user));

            $dirty = array_keys($record->getDirty());
            $old = $this->values($definition, $this->originalValues($record, $dirty));

            $record->setAttribute('updated_by', $user->id);
            $record->save();
            $this->saveChildRows($definition, $record);
            $this->events->dispatch(new DocumentSaved($definition, $record, $user));

            if ($statusField !== null && $record->wasChanged($statusField)) {
                $this->events->dispatch(new StatusChanged(
                    $definition,
                    $record,
                    $user,
                    from: $previousStatus !== null ? (string) $previousStatus : null,
                    to: $record->getAttribute($statusField) !== null ? (string) $record->getAttribute($statusField) : null,
                ));
            }

            $new = $this->values($definition, array_intersect_key($record->attributesToArray(), array_flip($dirty)));

            foreach ($oldTables as $name => $count) {
                $old[$name] = $count;
                $new[$name] = count($this->childRows($definition, $record, $name));
            }

            $this->log($definition, $user, $record, 'updated', $old, $new);

            return $record;
        });
    }

    /**
     * Write fields the system manages (read-only on screen, e.g. an AI score),
     * with the same events and change log as a user edit. No permission
     * check or validation: callers decide what is written.
     *
     * @param  array<string, mixed>  $values  field => value
     */
    public function setSystemValues(DocTypeDefinition $definition, DynamicRecord $record, array $values, ?User $user = null): DynamicRecord
    {
        return DB::transaction(function () use ($definition, $record, $values, $user): DynamicRecord {
            $data = [];

            foreach ($values as $name => $value) {
                $field = $definition->field($name);

                if ($field === null || ! $field->type->hasColumn()) {
                    continue;
                }

                if ($field->custom) {
                    $data['custom'][$name] = $value;
                } else {
                    $data[$name] = $value;
                }
            }

            $this->fill($record, $data);

            if (! $record->isDirty()) {
                return $record;
            }

            $dirty = array_keys($record->getDirty());
            $old = $this->values($definition, $this->originalValues($record, $dirty));

            if ($user !== null) {
                $record->setAttribute('updated_by', $user->id);
            }

            $record->save();
            $this->events->dispatch(new DocumentSaved($definition, $record, $user));

            if ($user !== null) {
                $this->log($definition, $user, $record, 'updated', $old, $this->values($definition, array_intersect_key($record->attributesToArray(), array_flip($dirty))));
            }

            return $record;
        });
    }

    public function delete(DocTypeDefinition $definition, User $user, DynamicRecord $record): void
    {
        $this->permissions->authorizeRecord($definition, $user, PermissionResolver::DELETE, $record);

        DB::transaction(function () use ($definition, $user, $record): void {
            $this->events->dispatch(new DocumentDeleting($definition, $record, $user));
            $record->delete();
            $this->log($definition, $user, $record, 'deleted', [], []);
        });
    }

    /**
     * A record as the API and screens return it, without fields hidden from $user.
     * Child-table rows are included only when $withTables is true (forms, API).
     *
     * @return array<string, mixed>
     */
    public function serialize(DocTypeDefinition $definition, User $user, DynamicRecord $record, bool $withTables = false): array
    {
        $attributes = $record->attributesToArray();
        $hidden = array_flip($this->permissions->hiddenFields($definition, $user));
        $values = array_diff_key($this->values($definition, $attributes), $hidden);

        if ($withTables) {
            foreach (array_keys($definition->tableFields()) as $name) {
                if (! isset($hidden[$name])) {
                    $values[$name] = $this->childRows($definition, $record, $name, withIds: true);
                }
            }
        }

        $title = $definition->titleField === 'number'
            ? ($attributes['number'] ?? null)
            : ($values[$definition->titleField] ?? $attributes['number'] ?? null);

        return [
            'id' => $record->getKey(),
            'number' => $attributes['number'] ?? null,
            'title' => $title,
            'values' => $values,
            'can' => [
                'write' => $this->permissions->canOnRecord($definition, $user, PermissionResolver::WRITE, $record),
                'delete' => $this->permissions->canOnRecord($definition, $user, PermissionResolver::DELETE, $record),
            ],
            'created_at' => $attributes['created_at'] ?? null,
            'updated_at' => $attributes['updated_at'] ?? null,
        ];
    }

    /**
     * Saved rows of a Table field, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function childRows(DocTypeDefinition $definition, DynamicRecord $record, string $field, bool $withIds = false): array
    {
        $tableField = $definition->tableFields()[$field] ?? null;

        if ($tableField === null || ! $record->exists) {
            return [];
        }

        $child = $this->registry->child((string) $tableField->target);

        return ChildRecord::forDocType($child)
            ->newQuery()
            ->where('parent_id', $record->getKey())
            ->orderBy('idx')
            ->get()
            ->map(function (ChildRecord $row) use ($child, $withIds): array {
                $values = $this->values($child, $row->attributesToArray());

                return $withIds ? ['id' => $row->getKey(), ...$values] : $values;
            })
            ->values()
            ->all();
    }

    /**
     * Change log of a record, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function history(DocTypeDefinition $definition, DynamicRecord $record): array
    {
        if (! $definition->trackChanges) {
            return [];
        }

        return Activity::query()
            ->where('log_name', $definition->name)
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey())
            ->with('causer')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (Activity $activity): array => [
                'id' => $activity->id,
                'event' => $activity->event,
                'causer' => $activity->causer?->getAttribute('name'),
                'old' => $activity->properties->get('old', []),
                'new' => $activity->properties->get('attributes', []),
                'created_at' => $activity->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: array<string, mixed>, 1: array<string, list<array<string, mixed>>>} column data, child rows by Table field
     */
    private function validate(DocTypeDefinition $definition, User $user, array $input, ?DynamicRecord $record): array
    {
        $locked = $this->permissions->readOnlyFields($definition, $user);
        $data = [];

        foreach ($definition->fields as $field) {
            if (! $field->type->isEditable()
                || $field->readOnly
                || in_array($field->name, $locked, true)
                || ! array_key_exists($field->name, $input)) {
                continue;
            }

            if ($field->custom) {
                $data['custom'][$field->name] = $input[$field->name];
            } else {
                $data[$field->name] = $input[$field->name];
            }
        }

        $ignoreId = $record?->getKey();

        $validated = Validator::make(
            $data,
            $this->rules->rules($definition, is_int($ignoreId) ? $ignoreId : null, partial: $record !== null, skip: $locked),
            [],
            $this->rules->attributes($definition, app()->getLocale()),
        )->validate();

        $tables = [];

        foreach ($definition->tableFields() as $name => $field) {
            if (! array_key_exists($name, $validated)) {
                continue;
            }

            $child = $this->registry->child((string) $field->target);
            $editable = array_keys(array_filter(
                $child->columnFields(),
                fn (FieldDefinition $f) => $f->type->isEditable() && ! $f->readOnly,
            ));

            $tables[$name] = array_values(array_map(
                fn ($row) => array_intersect_key(is_array($row) ? $row : [], array_flip($editable)),
                (array) ($validated[$name] ?? []),
            ));

            unset($validated[$name]);
        }

        return [$validated, $tables];
    }

    private function saveChildRows(DocTypeDefinition $definition, DynamicRecord $record): void
    {
        foreach ($record->pendingChildRows() as $name => $rows) {
            $field = $definition->tableFields()[$name] ?? null;

            if ($field === null) {
                continue;
            }

            $child = $this->registry->child((string) $field->target);
            $columns = array_flip(array_keys($child->columnFields()));

            ChildRecord::forDocType($child)->newQuery()->where('parent_id', $record->getKey())->delete();

            foreach (array_values($rows) as $index => $row) {
                $model = ChildRecord::forDocType($child);
                $model->fill(array_intersect_key($row, $columns));
                $model->setAttribute('parent_id', $record->getKey());
                $model->setAttribute('idx', $index + 1);
                $model->save();
            }
        }

        $record->forgetChildRows();
    }

    /**
     * @param  list<array<string, mixed>>  $current
     * @param  list<array<string, mixed>>  $new
     */
    private function rowsDiffer(array $current, array $new): bool
    {
        $normalize = fn (array $rows): string => json_encode(array_map(
            fn (array $row) => array_map(fn ($value) => $value === null ? null : (string) (is_bool($value) ? (int) $value : $value), array_filter($row, fn ($value) => $value !== null && $value !== '')),
            $rows,
        ));

        // Compare only the keys the new rows carry, so computed columns don't count.
        $keys = array_unique(array_merge(...array_map('array_keys', $new ?: [[]])));
        $current = array_map(fn (array $row) => array_intersect_key($row, array_flip($keys)), $current);

        return $normalize($current) !== $normalize($new);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function withDefaults(DocTypeDefinition $definition, array $input): array
    {
        foreach ($definition->fields as $field) {
            if ($field->default !== null && ! array_key_exists($field->name, $input)) {
                $input[$field->name] = $field->default;
            }
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(DynamicRecord $record, array $data): void
    {
        foreach ($data as $key => $value) {
            if ($key === 'custom') {
                $current = $record->getAttribute('custom');
                $record->setAttribute('custom', array_merge(is_array($current) ? $current : [], (array) $value));

                continue;
            }

            $record->setAttribute($key, $value);
        }
    }

    /**
     * Field values (custom fields flattened) from a record's attribute array.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function values(DocTypeDefinition $definition, array $attributes): array
    {
        $custom = is_array($attributes['custom'] ?? null) ? $attributes['custom'] : [];
        $values = [];

        foreach ($definition->fields as $field) {
            if ($field->custom) {
                if (array_key_exists($field->name, $custom)) {
                    $values[$field->name] = $custom[$field->name];
                }
            } elseif ($field->type->hasColumn() && array_key_exists($field->name, $attributes)) {
                $values[$field->name] = $attributes[$field->name];
            }
        }

        return $values;
    }

    /**
     * Original (cast) values of the given attributes, before the pending change.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function originalValues(DynamicRecord $record, array $keys): array
    {
        $original = [];

        foreach ($keys as $key) {
            $value = $record->getOriginal($key);

            // Dates as plain strings, so the change log stores readable values.
            if ($value instanceof DateTimeInterface) {
                $value = str_starts_with((string) ($record->getCasts()[$key] ?? ''), 'date:')
                    ? $value->format('Y-m-d')
                    : $value->format(DATE_ATOM);
            }

            $original[$key] = $value;
        }

        return $original;
    }

    /**
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    private function sort(DocTypeDefinition $definition, string $sort): array
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, $definition->sortableColumns(), true)) {
            return ['created_at', 'desc'];
        }

        return [$column, $direction];
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function log(DocTypeDefinition $definition, User $user, DynamicRecord $record, string $event, array $old, array $new): void
    {
        if (! $definition->trackChanges) {
            return;
        }

        activity($definition->name)
            ->performedOn($record)
            ->causedBy($user)
            ->event($event)
            ->withProperties(array_filter(['old' => $old, 'attributes' => $new]))
            ->log($event);
    }
}
