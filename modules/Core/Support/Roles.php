<?php

declare(strict_types=1);

namespace Modules\Core\Support;

/**
 * Default roles every company starts with. Names are stable keys used in
 * DocType permission rules; labels are translated in lang/*.json.
 * Companies can add their own roles on top of these.
 */
final class Roles
{
    public const SYSTEM_MANAGER = 'System Manager';

    public const SALES_MANAGER = 'Sales Manager';

    public const SALES_USER = 'Sales User';

    /**
     * @return list<string>
     */
    public static function defaults(): array
    {
        return [
            self::SYSTEM_MANAGER,
            self::SALES_MANAGER,
            self::SALES_USER,
        ];
    }
}
