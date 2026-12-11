<?php

declare(strict_types=1);

namespace Modules\DocType\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Record-level permission ("own" records only), applied as a global scope
 * on every query the engine builds, so no screen or API call can skip it.
 *
 * @implements Scope<Model>
 */
class RecordAccessScope implements Scope
{
    public function __construct(
        private readonly string $ownerColumn,
        private readonly int $userId,
    ) {}

    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn($this->ownerColumn), $this->userId);
    }
}
