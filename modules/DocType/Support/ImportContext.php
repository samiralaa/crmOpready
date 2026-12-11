<?php

declare(strict_types=1);

namespace Modules\DocType\Support;

/**
 * Set while a spreadsheet import runs, so listeners can skip side effects
 * the person chose not to trigger (e.g. automation rules on every row).
 */
final class ImportContext
{
    public static bool $quiet = false;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(bool $quiet, callable $callback): mixed
    {
        $previous = self::$quiet;
        self::$quiet = $quiet;

        try {
            return $callback();
        } finally {
            self::$quiet = $previous;
        }
    }
}
