<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A condition written as SQL keeps its own "or" in brackets.
 *
 * `whereRaw()` goes into the statement as it stands. After `company_id in (…) and`, the text `a or b`
 * is read as "this company's rows where a, or any row at all where b", so the company and the legal
 * entity that stood before it are let go of. Such a page answers without an error, with other
 * people's rows in it.
 *
 * Every test asks this of every statement it runs, whatever the text was put together from.
 */
trait RawConditionsAreBracketed
{
    protected function watchRawConditions(): void
    {
        $connection = DB::connection();

        $connection->setQueryGrammar(new class($connection) extends PostgresGrammar
        {
            /** @param  array<string, mixed>  $where */
            protected function whereRaw(Builder $query, $where): string
            {
                return self::closed((string) parent::whereRaw($query, $where));
            }

            /** @param  array<string, mixed>  $having */
            protected function compileHaving(array $having): string
            {
                $sql = (string) parent::compileHaving($having);

                return $having['type'] === 'Raw' ? self::closed($sql) : $sql;
            }

            private static function closed(string $sql): string
            {
                if (OpenOr::in($sql)) {
                    throw new LogicException("A raw condition says \"or\" outside brackets, so it lets go of every condition before it: {$sql}");
                }

                return $sql;
            }
        });
    }
}
