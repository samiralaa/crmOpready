<?php

declare(strict_types=1);

namespace Modules\Platform\Support;

use RuntimeException;

/**
 * Sets keys in a .env file: existing lines are replaced in place, new keys
 * are appended. Values are quoted so passwords with #, $, spaces or quotes
 * are read back exactly.
 */
class EnvFile
{
    /**
     * @param  array<string, string>  $values
     */
    public static function set(string $path, array $values): void
    {
        $contents = is_file($path) ? (string) file_get_contents($path) : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.self::quote($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            $contents = preg_match($pattern, $contents)
                ? (string) preg_replace_callback($pattern, fn (): string => $line, $contents, 1)
                : rtrim($contents, "\n")."\n".$line."\n";
        }

        if (file_put_contents($path, $contents) === false) {
            throw new RuntimeException("Can't write {$path}");
        }
    }

    public static function quote(string $value): string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_.\/:@-]+$/', $value)) {
            return $value;
        }

        // Single quotes are literal; values that contain one use escaped double quotes.
        return str_contains($value, "'")
            ? '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"'
            : "'".$value."'";
    }
}
