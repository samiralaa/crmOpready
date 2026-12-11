<?php

declare(strict_types=1);

namespace Modules\DocType\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\DocType\Support\DocTypeDefinition;

/**
 * Document numbers from naming series, ERPNext style:
 *   "LEAD-.YYYY.-.#####"  →  LEAD-2026-00001, LEAD-2026-00002, ... (restarts every year)
 *
 * Parts are separated by dots. YYYY, YY, MM and DD are replaced by the date,
 * a run of # is the zero-padded counter, anything else is kept as is.
 * The counter is kept per resolved prefix and incremented under a row lock.
 */
class NamingService
{
    public function next(DocTypeDefinition $definition, ?CarbonInterface $now = null): string
    {
        $pattern = $definition->naming ?? Str::upper($definition->slug()).'-.#####';
        ['prefix' => $prefix, 'digits' => $digits] = $this->parse($pattern, $now ?? now());

        $next = DB::transaction(function () use ($prefix): int {
            DB::table('naming_series')->insertOrIgnore([
                'prefix' => $prefix,
                'current' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $current = (int) DB::table('naming_series')
                ->where('prefix', $prefix)
                ->lockForUpdate()
                ->value('current');

            DB::table('naming_series')
                ->where('prefix', $prefix)
                ->update(['current' => $current + 1, 'updated_at' => now()]);

            return $current + 1;
        });

        return $prefix.str_pad((string) $next, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{prefix: string, digits: int}
     */
    public function parse(string $pattern, CarbonInterface $now): array
    {
        $prefix = '';
        $digits = 0;

        foreach (explode('.', $pattern) as $part) {
            if ($part !== '' && preg_match('/^#+$/', $part)) {
                $digits = strlen($part);

                continue;
            }

            $prefix .= match ($part) {
                'YYYY' => $now->format('Y'),
                'YY' => $now->format('y'),
                'MM' => $now->format('m'),
                'DD' => $now->format('d'),
                default => $part,
            };
        }

        return ['prefix' => $prefix, 'digits' => $digits > 0 ? $digits : 5];
    }
}
