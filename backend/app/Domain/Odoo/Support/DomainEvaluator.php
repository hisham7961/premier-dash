<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Evaluates an Odoo search domain against an in-memory record.
 *
 * Used by the mock provider so that demo mode exercises the SAME filtering semantics the
 * real integration relies on — including prefix (Polish) notation for '&', '|' and '!',
 * which is where hand-rolled fakes usually diverge from Odoo and hide real bugs.
 *
 * Domain shape, as Odoo defines it:
 *   [['field', 'operator', value], ...]            implicit AND between leaves
 *   ['|', leafA, leafB]                            OR
 *   ['&', leafA, leafB]                            AND
 *   ['!', leaf]                                    NOT
 *
 * A many2one field is stored as [id, display_name]; comparing it to an int compares the id,
 * exactly as Odoo does.
 */
final class DomainEvaluator
{
    /**
     * @param  list<mixed>  $domain
     * @param  array<string, mixed>  $record
     */
    public static function matches(array $domain, array $record): bool
    {
        if ($domain === []) {
            return true;
        }

        $tokens = array_values($domain);
        $position = 0;
        $results = [];

        // Normalise to a stack machine: parse one expression, then AND any remainder,
        // which is Odoo's implicit-AND rule for consecutive leaves.
        while ($position < count($tokens)) {
            $results[] = self::parse($tokens, $position, $record);
        }

        foreach ($results as $result) {
            if (! $result) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<mixed>  $tokens
     * @param  array<string, mixed>  $record
     */
    private static function parse(array $tokens, int &$position, array $record): bool
    {
        if ($position >= count($tokens)) {
            return true;
        }

        $token = $tokens[$position];

        if ($token === '&') {
            $position++;
            $left = self::parse($tokens, $position, $record);
            $right = self::parse($tokens, $position, $record);

            return $left && $right;
        }

        if ($token === '|') {
            $position++;
            $left = self::parse($tokens, $position, $record);
            $right = self::parse($tokens, $position, $record);

            return $left || $right;
        }

        if ($token === '!') {
            $position++;

            return ! self::parse($tokens, $position, $record);
        }

        $position++;

        if (! is_array($token) || count($token) < 3) {
            return true;
        }

        return self::leaf($token[0], (string) $token[1], $token[2], $record);
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private static function leaf(string $field, string $operator, mixed $expected, array $record): bool
    {
        $actual = self::value($record, $field);

        return match ($operator) {
            '=', '==' => self::looseEquals($actual, $expected),
            '!=', '<>' => ! self::looseEquals($actual, $expected),
            '>' => self::compare($actual, $expected) > 0,
            '>=' => self::compare($actual, $expected) >= 0,
            '<' => self::compare($actual, $expected) < 0,
            '<=' => self::compare($actual, $expected) <= 0,
            'in' => self::inList($actual, $expected),
            'not in' => ! self::inList($actual, $expected),
            'like' => self::contains((string) $actual, (string) $expected, false),
            'not like' => ! self::contains((string) $actual, (string) $expected, false),
            'ilike' => self::contains((string) $actual, (string) $expected, true),
            'not ilike' => ! self::contains((string) $actual, (string) $expected, true),
            '=like' => (bool) preg_match('/^'.str_replace('%', '.*', preg_quote((string) $expected, '/')).'$/', (string) $actual),
            'child_of', 'parent_of' => self::inList($actual, $expected),
            '!=?' => $expected === false || $expected === null ? true : ! self::looseEquals($actual, $expected),
            default => true,
        };
    }

    /**
     * Resolve a field, including Odoo's dotted traversal where the fixture nests it.
     *
     * @param  array<string, mixed>  $record
     */
    private static function value(array $record, string $field): mixed
    {
        if (! str_contains($field, '.')) {
            return $record[$field] ?? null;
        }

        $current = $record;

        foreach (explode('.', $field) as $segment) {
            if (! is_array($current) || ! array_key_exists($segment, $current)) {
                return null;
            }

            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * Odoo represents "no value" as `false`, and a many2one as [id, label].
     */
    private static function normalise(mixed $value): mixed
    {
        if (is_array($value) && count($value) === 2 && is_int($value[0] ?? null)) {
            return $value[0]; // many2one -> id
        }

        if ($value === null) {
            return false;
        }

        return $value;
    }

    private static function looseEquals(mixed $actual, mixed $expected): bool
    {
        $actual = self::normalise($actual);
        $expected = self::normalise($expected);

        if (is_bool($actual) || is_bool($expected)) {
            return self::toBoolish($actual) === self::toBoolish($expected);
        }

        if (is_numeric($actual) && is_numeric($expected)) {
            return self::numericCompare((string) $actual, (string) $expected) === 0;
        }

        return (string) $actual === (string) $expected;
    }

    private static function toBoolish(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return ! ($value === null || $value === '' || $value === 0 || $value === '0' || $value === []);
    }

    private static function compare(mixed $actual, mixed $expected): int
    {
        $actual = self::normalise($actual);
        $expected = self::normalise($expected);

        if ($actual === false || $actual === null) {
            return -1;
        }

        if (is_numeric($actual) && is_numeric($expected)) {
            return self::numericCompare((string) $actual, (string) $expected);
        }

        return strcmp((string) $actual, (string) $expected);
    }

    /**
     * Whether every entry is an integer. The answer for the last list is kept, because the same
     * list is asked about once for every record in a table.
     *
     * @param  array<mixed>  $values
     */
    private static function allIntegers(array $values): bool
    {
        /** @var array{0: array<mixed>, 1: bool} $last */
        static $last = [[], true];

        if ($values !== $last[0]) {
            $last = [$values, array_filter($values, is_int(...)) === $values];
        }

        return $last[1];
    }

    private static function inList(mixed $actual, mixed $expected): bool
    {
        $actual = self::normalise($actual);

        // The relation subqueries put thousands of ids here, and this runs once per record per
        // page: compared one by one as decimals, a demo sync spent seven minutes on it.
        if (is_int($actual) && is_array($expected) && self::allIntegers($expected)) {
            return in_array($actual, $expected, true);
        }

        $list = is_array($expected) ? $expected : [$expected];

        foreach ($list as $candidate) {
            if (self::looseEquals($actual, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private static function contains(string $haystack, string $needle, bool $caseInsensitive): bool
    {
        $needle = trim($needle, '%');

        if ($needle === '') {
            return true;
        }

        return $caseInsensitive
            ? str_contains(mb_strtolower($haystack), mb_strtolower($needle))
            : str_contains($haystack, $needle);
    }

    /**
     * Exact decimal comparison. No floats: comparing monetary strings as doubles is how
     * off-by-a-cent filtering bugs are born.
     */
    private static function numericCompare(string $a, string $b): int
    {
        try {
            return BigDecimal::of($a)->compareTo(BigDecimal::of($b));
        } catch (MathException) {
            return strcmp($a, $b);
        }
    }

    /**
     * Sort records the way Odoo's `order` string would.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<array<string, mixed>>
     */
    public static function sort(array $records, string $order): array
    {
        $clauses = [];

        foreach (explode(',', $order) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $bits = preg_split('/\s+/', $part) ?: [];
            $clauses[] = [
                'field' => $bits[0],
                'desc' => strtolower($bits[1] ?? 'asc') === 'desc',
            ];
        }

        if ($clauses === []) {
            return $records;
        }

        usort($records, function (array $a, array $b) use ($clauses): int {
            foreach ($clauses as $clause) {
                $result = self::compare(
                    self::value($a, $clause['field']),
                    self::value($b, $clause['field']),
                );

                if ($result !== 0) {
                    return $clause['desc'] ? -$result : $result;
                }
            }

            return 0;
        });

        return array_values($records);
    }
}
