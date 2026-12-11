<?php

declare(strict_types=1);

namespace Modules\DocType\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;
use Modules\DocType\Registry\DocTypeRegistry;
use Modules\DocType\Support\DocTypeDefinition;
use Modules\DocType\Support\FieldDefinition;
use Modules\DocType\Support\FieldType;
use Throwable;

/**
 * Turns spreadsheet cells into the values a form would send: choice labels
 * to their codes, linked names to ids, "نعم" to true, Excel dates to ISO
 * dates, Arabic digits to Latin ones. Anything it cannot read is passed on
 * as typed, so validation explains what is wrong.
 */
class ImportNormalizer
{
    /** @var array<string, array<string, int>> lookup tables per link target */
    private array $links = [];

    public function __construct(private readonly DocTypeRegistry $registry) {}

    /**
     * @param  array<string, mixed>  $row  field name => cell
     * @return array<string, mixed>
     */
    public function row(DocTypeDefinition $definition, array $row): array
    {
        $values = [];

        foreach ($row as $name => $cell) {
            $field = $definition->field((string) $name);

            if ($field === null) {
                continue;
            }

            $text = is_scalar($cell) ? trim((string) $cell) : '';

            if ($text === '') {
                continue; // empty cells keep the default
            }

            $values[$field->name] = $this->value($field, $text);
        }

        return $values;
    }

    private function value(FieldDefinition $field, string $text): mixed
    {
        return match ($field->type) {
            FieldType::Int => $this->integer($text),
            FieldType::Float, FieldType::Currency, FieldType::Percent => $this->number($text),
            FieldType::Check => $this->boolean($text),
            FieldType::Date => $this->date($text, false),
            FieldType::Datetime => $this->date($text, true),
            FieldType::Select => $this->option($field, $text),
            FieldType::Link => $this->link($field, $text),
            FieldType::Phone => $this->digits($text),
            default => $text,
        };
    }

    private function digits(string $text): string
    {
        return strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٫' => '.', '٬' => ',',
        ]);
    }

    private function number(string $text): string
    {
        $clean = str_replace([',', ' ', '%'], '', $this->digits($text));

        return preg_replace('/[^\d.\-]/u', '', $clean) === $clean ? $clean : $text;
    }

    private function integer(string $text): string
    {
        $number = $this->number($text);

        return is_numeric($number) && (float) $number === floor((float) $number) ? (string) (int) $number : $number;
    }

    private function boolean(string $text): mixed
    {
        $value = mb_strtolower($this->digits($text));

        return match (true) {
            in_array($value, ['1', 'true', 'yes', 'y', 'نعم', 'اه', 'أيوه', 'ايوه', 'صح', '✓', 'x', 'مفعل', 'نشط'], true) => true,
            in_array($value, ['0', 'false', 'no', 'n', 'لا', 'غلط', '✗', 'غير مفعل', 'غير نشط'], true) => false,
            default => $text,
        };
    }

    /**
     * Excel serial numbers (45000 = 2023-03-15) or common written formats.
     */
    private function date(string $text, bool $withTime): string
    {
        $text = $this->digits($text);
        $format = $withTime ? 'Y-m-d H:i:s' : 'Y-m-d';

        if (is_numeric($text) && (float) $text > 20000 && (float) $text < 80000) {
            $seconds = (int) round(((float) $text - 25569) * 86400);

            return CarbonImmutable::createFromTimestampUTC($seconds)->format($format);
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y H:i', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d'] as $pattern) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$pattern, $text);
            } catch (Throwable) {
                continue;
            }

            if ($date !== null && $date->format($pattern) === $text) {
                return $date->format($format);
            }
        }

        return $text;
    }

    private function option(FieldDefinition $field, string $text): string
    {
        $needle = mb_strtolower($text);

        foreach (['ar', 'en'] as $locale) {
            foreach ($this->registry->options($field, $locale) as $option) {
                if (mb_strtolower((string) $option['value']) === $needle || mb_strtolower((string) $option['label']) === $needle) {
                    return (string) $option['value'];
                }
            }
        }

        return $text;
    }

    /**
     * A linked record by its number (ORG-00001), title (company name) or id;
     * users by name or email.
     */
    private function link(FieldDefinition $field, string $text): mixed
    {
        $target = (string) $field->target;
        $key = mb_strtolower($text);
        $lookup = $this->links[$target] ??= $this->lookup($target);

        if (isset($lookup[$key])) {
            return $lookup[$key];
        }

        return ctype_digit($text) ? (int) $text : $text;
    }

    /**
     * @return array<string, int>
     */
    private function lookup(string $target): array
    {
        $map = [];

        if ($target === 'User') {
            foreach (User::query()->get(['id', 'name', 'email']) as $user) {
                $map[mb_strtolower($user->email)] = $user->id;
                $map[mb_strtolower($user->name)] ??= $user->id;
            }

            return $map;
        }

        if (! $this->registry->has($target)) {
            return [];
        }

        $definition = $this->registry->get($target);
        $columns = array_unique(['id', 'number', $definition->field($definition->titleField)?->custom === false ? $definition->titleField : 'number']);

        foreach (DB::table($definition->table)->whereNull('deleted_at')->orderBy('id')->limit(20000)->get($columns) as $row) {
            $map[mb_strtolower((string) $row->number)] = (int) $row->id;

            $title = $row->{$definition->titleField} ?? null;

            if (is_string($title) && $title !== '') {
                $map[mb_strtolower(trim($title))] ??= (int) $row->id;
            }
        }

        return $map;
    }
}
