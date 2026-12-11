<?php

declare(strict_types=1);

namespace Modules\DocType\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\DocType\Support\DocTypeDefinition;

/**
 * A row of a child DocType (e.g. a quote item). Rows have no number, owner
 * or soft deletes: they live and die with their parent document.
 */
class ChildRecord extends Model
{
    protected $guarded = [];

    public static function forDocType(DocTypeDefinition $definition): self
    {
        $model = new self;
        $model->setTable($definition->table);
        $model->mergeCasts($definition->casts());

        return $model;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  bool  $exists
     */
    public function newInstance($attributes = [], $exists = false): static
    {
        $model = parent::newInstance($attributes, $exists);
        $model->mergeCasts($this->casts);

        return $model;
    }
}
