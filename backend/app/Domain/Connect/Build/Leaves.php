<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

/** The places of an answer, in the words a manifest names them with. */
final class Leaves
{
    public const MOST = 400;

    private const DEEPEST = 8;

    /**
     * Those of several rows together, each once. A place that is empty in one row and full in another is told as full.
     *
     * @param  list<mixed>  $rows
     * @return array<string, Leaf> by place
     */
    public static function of(array $rows): array
    {
        $found = [];

        foreach (array_slice($rows, 0, 20) as $row) {
            self::walk($row, '', 0, $found);
        }

        return array_slice($found, 0, self::MOST, true);
    }

    /**
     * Where the rows of an answer most likely stand: the longest list of things, nearest to the top. `''` is the answer
     * itself, null none.
     */
    public static function rowsIn(mixed $answer): ?string
    {
        if (is_array($answer) && array_is_list($answer)) {
            return $answer === [] || is_array($answer[0]) ? '' : null;
        }

        for ($depth = 1, $level = ['' => $answer]; $depth <= 3; $depth++) {
            [$best, $next] = [null, []];

            foreach ($level as $at => $one) {
                foreach (is_array($one) ? $one : [] as $name => $value) {
                    $place = ltrim($at.'.'.self::named((string) $name), '.');

                    if (is_array($value) && $value !== [] && array_is_list($value) && is_array($value[0])) {
                        $best = $best === null || count($value) > $best[1] ? [$place, count($value)] : $best;
                    } elseif (is_array($value) && ! array_is_list($value)) {
                        $next[$place] = $value;
                    }
                }
            }

            if ($best !== null) {
                return $best[0];
            }

            $level = $next;
        }

        return null;
    }

    /** @param  array<string, Leaf>  $found */
    private static function walk(mixed $one, string $at, int $depth, array &$found): void
    {
        if (count($found) >= self::MOST || $depth > self::DEEPEST) {
            return;
        }

        if (is_array($one) && ! array_is_list($one)) {
            foreach ($one as $name => $value) {
                self::walk($value, ltrim($at.'.'.self::named((string) $name), '.'), $depth + 1, $found);
            }

            return;
        }

        if ($at === '') {
            return;
        }

        if (is_array($one)) {
            $found[$at] ??= new Leaf($at, 'list');

            foreach (array_slice($one, 0, 5) as $value) {
                is_array($value) && self::walk($value, $at.'[*]', $depth + 1, $found);
            }

            return;
        }

        $kind = self::kindOf($one);

        if (! isset($found[$at]) || $found[$at]->kind === 'nothing') {
            $found[$at] = new Leaf($at, $kind, is_scalar($one) ? mb_substr(is_bool($one) ? ($one ? 'true' : 'false') : (string) $one, 0, 60) : null);
        }
    }

    public static function kindOf(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '' => 'nothing',
            is_bool($value) => 'flag',
            is_int($value) => match (true) {
                $value >= 1_000_000_000_000 && $value < 5_000_000_000_000 => 'ms',
                $value >= 1_000_000_000 && $value < 5_000_000_000 => 'unix',
                default => 'number',
            },
            is_array($value) => 'list',
            is_string($value) && preg_match('/^\d{4}-\d\d-\d\d[T ]\d\d:\d\d/', $value) === 1 => 'moment',
            is_string($value) && preg_match('/^\d{4}-\d\d-\d\d$/D', $value) === 1 => 'day',
            is_string($value) && preg_match('/^-?\d{1,15}\.\d{1,6}$/D', $value) === 1 => 'amount',
            is_string($value) && preg_match('/^-?\d{1,18}$/D', $value) === 1 => 'number',
            is_string($value) && preg_match('/^[A-Z]{3}$/D', $value) === 1 => 'currency',
            is_string($value) && preg_match('~^https?://~', $value) === 1 => 'address',
            default => 'text',
        };
    }

    /** A name with a sign in it that would be read as a step stands in quotes. */
    public static function named(string $name): string
    {
        return preg_match('/^[A-Za-z_@][A-Za-z0-9_@-]*$/D', $name) === 1 ? $name : '"'.str_replace('"', '', $name).'"';
    }

    /**
     * The places a manifest reads of a row, its children's too, each written from the row on.
     *
     * @param  array<string, mixed>  $dataset
     * @return list<string>
     */
    public static function used(array $dataset): array
    {
        $used = self::placesOf((array) ($dataset['map'] ?? []));
        array_push($used, ...array_keys((array) ($dataset['keep_if'] ?? [])));

        foreach ((array) ($dataset['with'] ?? []) as $child) {
            $rows = is_array($child) && is_string($child['rows'] ?? null) ? $child['rows'] : null;
            $rows === null || $used[] = $rows;

            foreach (is_array($child) ? self::placesOf((array) ($child['map'] ?? [])) : [] as $place) {
                $used[] = str_starts_with($place, '^.') ? substr($place, 2) : ($rows === null ? $place : "{$rows}[*].{$place}");
            }

            foreach (is_array($child) && is_array($child['each'] ?? null) ? $child['each'] : [] as $map) {
                array_push($used, ...self::placesOf((array) $map));
            }
        }

        return array_values(array_unique($used));
    }

    /** What stands in the rows and is read by nothing: told, because it may be the very field somebody looks for. @param array<string, Leaf> $leaves @param list<string> $used @return list<Leaf> */
    public static function undescribed(array $leaves, array $used): array
    {
        $plain = static fn (string $place): string => (string) preg_replace('/\[[^\]]*\]/', '[*]', $place);
        $used = array_map($plain, $used);

        return array_values(array_filter($leaves, static fn (Leaf $one): bool => $one->kind !== 'list' && ! array_any($used, static fn (string $its): bool => $its === $plain($one->place) || str_starts_with($plain($one->place), "{$its}.") || str_starts_with($plain($one->place), "{$its}[*]."))));
    }

    /** @param  array<array-key, mixed>  $map  @return list<string> */
    private static function placesOf(array $map): array
    {
        $places = [];
        $take = static function (mixed $one) use (&$places): void {
            is_string($one) && $one !== '' && $places[] = ltrim($one, '-');
        };

        foreach ($map as $told) {
            if (! is_array($told)) {
                $take($told);

                continue;
            }

            isset($told[0]) && $take($told[0]);

            foreach (['first_of', 'sum_of', 'join', 'list_of', 'map_of'] as $several) {
                foreach ((array) ($told[$several] ?? []) as $one) {
                    $take(is_array($one) ? ($one[0] ?? null) : $one);
                }
            }
        }

        return $places;
    }
}
