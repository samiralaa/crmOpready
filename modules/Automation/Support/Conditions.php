<?php

declare(strict_types=1);

namespace Modules\Automation\Support;

/**
 * Checks a rule's conditions against a record's values. All conditions
 * must hold.
 */
final class Conditions
{
    public const OPERATORS = ['equals', 'not_equals', 'contains', 'not_contains', 'is_empty', 'is_not_empty', 'greater_than', 'less_than', 'in'];

    /**
     * @param  list<array{field: string, operator: string, value?: mixed}>  $conditions
     * @param  array<string, mixed>  $context
     */
    public static function pass(array $conditions, array $context): bool
    {
        foreach ($conditions as $condition) {
            if (! self::check($condition['operator'], $context[$condition['field']] ?? null, $condition['value'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private static function check(string $operator, mixed $actual, mixed $expected): bool
    {
        $actualText = self::text($actual);
        $expectedText = self::text($expected);

        return match ($operator) {
            'equals' => self::same($actualText, $expectedText),
            'not_equals' => ! self::same($actualText, $expectedText),
            'contains' => $expectedText !== '' && mb_stripos($actualText, $expectedText) !== false,
            'not_contains' => $expectedText === '' || mb_stripos($actualText, $expectedText) === false,
            'is_empty' => $actualText === '',
            'is_not_empty' => $actualText !== '',
            'greater_than' => is_numeric($actualText) && is_numeric($expectedText) && (float) $actualText > (float) $expectedText,
            'less_than' => is_numeric($actualText) && is_numeric($expectedText) && (float) $actualText < (float) $expectedText,
            'in' => in_array(mb_strtolower($actualText), array_map(fn ($v) => mb_strtolower(trim($v)), explode(',', $expectedText)), true),
            default => false,
        };
    }

    private static function same(string $a, string $b): bool
    {
        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a === (float) $b;
        }

        return mb_strtolower($a) === mb_strtolower($b);
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => trim((string) $value),
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => '',
        };
    }
}
