<?php

declare(strict_types=1);

namespace Tests\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PostCondition;

/**
 * A moment that goes to the database is told in UTC, because that is how the database keeps it.
 *
 * A moment is handed over as it reads on its own clock, without the name of that clock. "Since midnight",
 * worked out for a business in Kuwait and handed over as it is, would ask for what happened since midnight
 * in UTC, which is three hours later. Nothing fails, and nobody sees it at noon.
 *
 * A day is no moment. It is held against a column that keeps days, on the calendar of whoever asks.
 *
 * Every test asks this of every statement it runs and of everything a model is given to keep.
 */
trait TimesAreToldInUtc
{
    /** @var array<string, array<string, string>>|null column => table => its type */
    private static ?array $typesOfColumns = null;

    /** @var array<string, true> */
    private array $localTimes = [];

    protected function watchTimes(): void
    {
        DB::connection()->beforeExecuting(function (string $query, array $bindings): void {
            foreach (array_values($bindings) as $place => $value) {
                if ($value instanceof DateTimeInterface && $value->getOffset() !== 0 && ($column = self::momentAt($query, $place)) !== null) {
                    $this->foundALocalTime($column, $value);
                }
            }
        });

        // Every moment a model is given passes here on its way into text.
        Date::useCallable(function (mixed $made): mixed {
            if (! $made instanceof CarbonInterface) {
                return $made;
            }

            if ($made->getOffset() !== 0) {
                $this->lookWhetherItIsKept($made);
            }

            return CarbonImmutable::instance($made);
        });
    }

    #[PostCondition]
    protected function everyMomentWasToldInUtc(): void
    {
        if ($this->localTimes !== []) {
            self::fail("The database keeps moments in UTC, and was given these by another clock. Say ->utc() where it is handed over:\n - ".implode("\n - ", array_keys($this->localTimes)));
        }
    }

    private function lookWhetherItIsKept(CarbonInterface $made): void
    {
        $isKept = false;

        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 14) as $step) {
            if (! ($step['object'] ?? null) instanceof Model) {
                continue;
            }

            $isKept = $isKept || $step['function'] === 'fromDateTime';

            if ($isKept && $step['function'] === 'setAttribute') {
                $column = (string) ($step['args'][0] ?? '');
                $table = $step['object']->getTable();
                (self::types()[$column][$table] ?? '') === 'date' || $this->foundALocalTime($table.'.'.$column, $made);

                return;
            }
        }
    }

    private function foundALocalTime(string $column, DateTimeInterface $value): void
    {
        $from = array_find(
            debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS),
            static fn (array $step): bool => str_starts_with($file = (string) ($step['file'] ?? ''), base_path('app/')) || (str_starts_with($file, base_path('tests/')) && $file !== __FILE__),
        );

        $this->localTimes[sprintf('%s:%d gives %s "%s"', str_replace(base_path().'/', '', (string) ($from['file'] ?? '?')), $from['line'] ?? 0, $column, $value->format('Y-m-d H:i:s P'))] = true;
    }

    /** What the placeholder is held against, or null where that is a day. */
    private static function momentAt(string $query, int $place): ?string
    {
        if (preg_match('/^insert into "(\w+)" \(([^)]+)\) values/i', $query, $into) === 1) {
            $columns = array_map(static fn (string $one): string => trim($one, ' "'), explode(',', $into[2]));
            $column = $columns[$place % count($columns)];

            return self::keepsADay($column, $query) ? null : $into[1].'.'.$column;
        }

        $before = implode('?', array_slice(explode('?', $query), 0, $place + 1));
        // Only what belongs to this comparison, and not the conditions before it.
        $own = (string) preg_replace('/^.*(?:\bwhere\b|\band\b(?!\s*$)|\bor\b|\bon\b|\bhaving\b|\bset\b|\bwhen\b|\bselect\b)/is', '', $before);

        if (preg_match('/::\s*date\b|\bdate\s*\(|as date\)/i', $own) === 1) {
            return null;
        }

        preg_match_all('/"?([a-z_][a-z0-9_]*)"?/i', $own, $named);
        $column = array_find(array_reverse($named[1]), static fn (string $one): bool => isset(self::types()[$one]));

        return $column === null ? trim(mb_substr($before, -80)) : (self::keepsADay($column, $query) ? null : $column);
    }

    private static function keepsADay(string $column, string $query): bool
    {
        $everywhere = self::types()[$column] ?? [];
        $here = array_filter($everywhere, static fn (string $type, string $table): bool => preg_match('/\b'.$table.'\b/', $query) === 1, ARRAY_FILTER_USE_BOTH) ?: $everywhere;

        return $here !== [] && array_all($here, static fn (string $type): bool => $type === 'date');
    }

    /** @return array<string, array<string, string>> */
    private static function types(): array
    {
        if (self::$typesOfColumns === null) {
            $rows = DB::connection()->getPdo()->query('select table_name, column_name, data_type from information_schema.columns where table_schema = current_schema()');

            foreach ($rows as $row) {
                self::$typesOfColumns[$row['column_name']][$row['table_name']] = $row['data_type'];
            }
        }

        return self::$typesOfColumns ?? [];
    }
}
