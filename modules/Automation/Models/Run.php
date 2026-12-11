<?php

declare(strict_types=1);

namespace Modules\Automation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One execution of a rule, for the run log.
 *
 * @property int $id
 * @property int $rule_id
 * @property string|null $doctype
 * @property int|null $record_id
 * @property string $status
 * @property string|null $message
 * @property Carbon $created_at
 */
class Run extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'automation_runs';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Rule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class);
    }
}
