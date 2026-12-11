<?php

declare(strict_types=1);

namespace Modules\DocType\Events;

/**
 * After a record was inserted or updated (inside the same transaction).
 */
class DocumentSaved extends DocumentEvent {}
