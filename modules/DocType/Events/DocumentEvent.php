<?php

declare(strict_types=1);

namespace Modules\DocType\Events;

use Modules\Core\Models\User;
use Modules\DocType\Models\DynamicRecord;
use Modules\DocType\Support\DocTypeDefinition;

/**
 * Base for the fixed events every DocType raises. Modules listen with
 * plain PHP and filter by DocType:
 *
 *   Event::listen(StatusChanged::class, function (StatusChanged $e) {
 *       if ($e->is('Lead') && $e->to === 'qualified') { ... }
 *   });
 */
abstract class DocumentEvent
{
    public function __construct(
        public readonly DocTypeDefinition $doctype,
        public readonly DynamicRecord $record,
        public readonly ?User $user = null,
    ) {}

    public function is(string $doctype): bool
    {
        return $this->doctype->name === $doctype;
    }
}
