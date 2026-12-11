<?php

declare(strict_types=1);

namespace Modules\Automation\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Core\Models\User;

/**
 * "When <trigger> on <doctype>, if <conditions>, do <actions>."
 *
 * @property int $id
 * @property string $name
 * @property bool $is_active
 * @property string|null $doctype
 * @property string $trigger
 * @property string|null $trigger_value
 * @property list<array{field: string, operator: string, value?: mixed}>|null $conditions
 * @property list<array<string, mixed>> $actions
 * @property array<string, mixed>|null $state
 * @property int $run_count
 * @property Carbon|null $last_run_at
 * @property int|null $created_by
 */
class Rule extends Model
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const STATUS_CHANGED = 'status_changed';

    public const WHATSAPP_RECEIVED = 'whatsapp_received';

    public const TRIGGERS = [self::CREATED, self::UPDATED, self::STATUS_CHANGED, self::WHATSAPP_RECEIVED];

    protected $table = 'automation_rules';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'conditions' => 'array',
            'actions' => 'array',
            'state' => 'array',
            'last_run_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Run, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class, 'rule_id');
    }
}
