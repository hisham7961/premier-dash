<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use Closure;
use Illuminate\Support\Collection;

/**
 * One reading for several sets of books, for a page that asks each of them the same.
 *
 * A statement of cash works out the tax of each entity and each period by itself, and every one of these
 * read the documents of the whole mirror for its share. Between {@see self::during()} and its end the
 * first that asks reads the period for all the books named there, and every other is given its own rows of it.
 *
 * Only for a reading whose rows are each of one set of books, so that taking the rows of one out of it is the
 * same as asking for that one. Whose books a reader may see is settled before, by whoever names them, and
 * a set of books that was not named is read by itself.
 */
final class BooksReadTogether
{
    /** @var list<int> */
    private static array $companies = [];

    /** @var array<string, Collection<int, Collection<int, \stdClass>>> what was read, by company */
    private static array $read = [];

    /**
     * @template T
     *
     * @param  array<array-key, int>  $companies
     * @param  Closure(): T  $work
     * @return T
     */
    public static function during(array $companies, Closure $work): mixed
    {
        if (self::$companies !== []) {
            return $work();
        }

        self::$companies = array_values(array_unique($companies));

        try {
            return $work();
        } finally {
            self::$companies = [];
            self::$read = [];
        }
    }

    /**
     * @param  string  $what  the question, with everything but the books and the days its rows depend on
     * @param  list<int>  $companies
     * @param  Closure(list<int>): Collection<int, \stdClass>  $read  each row with its `company_id`
     * @return Collection<int, \stdClass>
     */
    public static function rows(string $what, array $companies, string $from, string $to, Closure $read): Collection
    {
        if (count(self::$companies) < 2 || count($companies) !== 1 || array_diff($companies, self::$companies) !== []) {
            return $read($companies);
        }

        $kept = self::$read[$what.'|'.$from.'|'.$to] ??= $read(self::$companies)->groupBy('company_id');

        return new Collection($kept->get($companies[array_key_first($companies)])?->all() ?? []);
    }
}
