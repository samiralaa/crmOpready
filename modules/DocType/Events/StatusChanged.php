<?php

declare(strict_types=1);

namespace Modules\DocType\Events;

use Modules\Core\Models\User;
use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Support\DocTypeDefinition;

/**
 * The DocType's status field changed, e.g. a Lead moved to "qualified".
 */
class StatusChanged extends DocumentEvent
{
    public function __construct(
        DocTypeDefinition $doctype,
        DynamicRecord $record,
        ?User $user,
        public readonly ?string $from,
        public readonly ?string $to,
    ) {
        parent::__construct($doctype, $record, $user);
    }
}
