<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Support\ReadOnce;
use Closure;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Rows that are worked out of the facts for one question. A page asks for them several times, by channel, by month and
 * altogether: while it does they are worked out once and lie in a table of this connection alone.
 */
final class WorkedOut
{
    /** @var list<string> the tables that were made while the same work went on */
    private static array $made = [];

    private static ?stdClass $work = null;

    /**
     * What stands in a `from`: the statement itself, or the table that holds its rows while a page is being made.
     *
     * @param  string  $what  names the rows with everything they were asked for
     * @param  Closure(): string  $statement
     */
    public static function rows(string $what, Closure $statement): string
    {
        if (! ReadOnce::isGoingOn()) {
            return '('.$statement().')';
        }

        return ReadOnce::of($what, static function () use ($statement): string {
            $work = ReadOnce::of('the work that asks for what is worked out', static fn (): stdClass => new stdClass);

            if ($work !== self::$work) {
                [$before, self::$work, self::$made] = [self::$made, $work, []];
                $before === [] || DB::statement('drop table if exists '.implode(', ', $before));
            }

            $rows = $statement();
            self::$made[] = $name = 'pg_temp.worked_out_'.count(self::$made).'_'.bin2hex(random_bytes(4));
            DB::statement("create temporary table {$name} as {$rows}");
            DB::statement("analyze {$name}");

            return $name;
        });
    }
}
