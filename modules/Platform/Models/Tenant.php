<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A customer company. Lives in the central database; its data lives in its
 * own database (tenant<id>).
 *
 * @property string $id
 * @property string $name
 * @property string $plan
 * @property string $status
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase;
    use HasDomains;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    /**
     * Columns stored as real columns; anything else goes to the `data` JSON column.
     *
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'plan',
            'status',
        ];
    }
}
