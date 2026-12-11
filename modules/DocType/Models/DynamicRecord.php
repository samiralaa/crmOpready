<?php

declare(strict_types=1);

namespace Modules\DocType\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;
use Modules\DocType\Support\DocTypeDefinition;

/**
 * One Eloquent model for every DocType: the table and casts come from the
 * definition. Always create it with DynamicRecord::forDocType($definition).
 *
 * Mass assignment is open on purpose: the RecordRepository only ever passes
 * validated values for fields the definition knows.
 */
class DynamicRecord extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    private ?DocTypeDefinition $definition = null;

    /** @var array<string, list<array<string, mixed>>> pending child-table rows, by Table field */
    private array $childRows = [];

    public static function forDocType(DocTypeDefinition $definition): self
    {
        $model = new self;
        $model->setTable($definition->table);
        $model->mergeCasts($definition->casts());
        $model->definition = $definition;

        return $model;
    }

    /**
     * Keep table, casts and definition on every instance the query builder hydrates.
     *
     * @param  array<string, mixed>  $attributes
     * @param  bool  $exists
     */
    public function newInstance($attributes = [], $exists = false): static
    {
        $model = parent::newInstance($attributes, $exists);
        $model->mergeCasts($this->casts);
        $model->definition = $this->definition;

        return $model;
    }

    /**
     * Rows for a Table field that will be saved with this record. Listeners
     * on DocumentSaving may read and change them (e.g. to compute amounts).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function setChildRows(string $field, array $rows): void
    {
        $this->childRows[$field] = $rows;
    }

    /**
     * @return list<array<string, mixed>>|null null when the Table field is not being changed
     */
    public function childRows(string $field): ?array
    {
        return $this->childRows[$field] ?? null;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function pendingChildRows(): array
    {
        return $this->childRows;
    }

    public function forgetChildRows(): void
    {
        $this->childRows = [];
    }

    public function definition(): DocTypeDefinition
    {
        return $this->definition ?? throw new LogicException('DynamicRecord used without a DocType definition.');
    }
}
