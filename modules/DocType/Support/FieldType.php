<?php

declare(strict_types=1);

namespace Modules\DocType\Support;

/**
 * Field types supported by the engine in v1.
 */
enum FieldType: string
{
    case Data = 'Data';               // short text
    case Text = 'Text';               // long text
    case TextEditor = 'TextEditor';   // rich text
    case Int = 'Int';
    case Float = 'Float';
    case Currency = 'Currency';
    case Percent = 'Percent';
    case Date = 'Date';
    case Datetime = 'Datetime';
    case Check = 'Check';             // yes / no
    case Select = 'Select';
    case Link = 'Link';               // reference to another DocType (or User)
    case Table = 'Table';             // child table, e.g. quote items (phase 3)
    case Attach = 'Attach';           // file (phase 2)
    case Phone = 'Phone';
    case Email = 'Email';

    /**
     * Eloquent cast for the stored value.
     */
    public function cast(): ?string
    {
        return match ($this) {
            self::Int => 'integer',
            self::Float, self::Percent => 'float',
            self::Currency => 'decimal:4',
            self::Check => 'boolean',
            self::Date => 'date:Y-m-d',
            self::Datetime => 'datetime',
            default => null,
        };
    }

    /**
     * Whether users can edit this type through the generic form/API yet.
     */
    public function isEditable(): bool
    {
        return $this !== self::Attach;
    }

    /**
     * Whether a value of this type lives in its own table column.
     */
    public function hasColumn(): bool
    {
        return $this !== self::Table;
    }
}
