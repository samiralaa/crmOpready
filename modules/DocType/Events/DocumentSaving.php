<?php

declare(strict_types=1);

namespace Modules\DocType\Events;

/**
 * Before a record is inserted or updated. Listeners may change $record.
 */
class DocumentSaving extends DocumentEvent {}
