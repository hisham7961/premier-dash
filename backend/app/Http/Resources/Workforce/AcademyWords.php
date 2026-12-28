<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Skills\Words;

/**
 * What an exercise looks at and what has to stand there, in words. The key of a figure or a state is for the engine:
 * whoever reads a trial reads what the figure is called and how the skill ended. What is an amount stays an amount.
 */
final class AcademyWords
{
    /** @return array{en: string, ar: string} the place of a result: `figure.net_profit.before`, `row.sales_by_product.Olive.revenue` */
    public static function place(string $at): array
    {
        [$place, $rest] = [...explode('.', $at, 2), ''];

        // A counter tells two of the same kind apart and is nothing to read.
        return match (true) {
            $rest === '' || ctype_digit($rest) => self::of('place.'.$place) ?? ['en' => $place, 'ar' => $place],
            $place === 'figure' => self::of('figure.'.$rest) ?? self::figure($rest),
            $place === 'row' => self::row($rest),
            default => self::twice(static fn (string $in): string => (self::of('place.'.$place)[$in] ?? $place).': '.str_replace(['.', '_'], ' ', $rest)),
        };
    }

    /** @return array{en: string, ar: string}|null what stands there in words, or null where it is an amount or a quotation */
    public static function value(string $at, ?string $is): ?array
    {
        if ($is === null || $is === '') {
            return null;
        }

        return match (explode('.', $at)[0]) {
            'state' => self::of('ended.'.$is),
            'why' => self::reason($is),
            'figure' => str_starts_with($is, '?') ? self::notKnown(substr($is, 1)) : null,
            'source' => self::of('source.'.$is),
            'unknown' => self::of('unknown.'.str_replace(':', '_', $is)),
            'rights' => self::rights($is),
            'finding' => self::of('finding.'.str_replace('.', '_', $is)),
            default => self::of('plain.'.$is),
        };
    }

    /** @return array{en: string, ar: string} rights as whoever writes the terms finds them on the page where they are given */
    private static function rights(string $keys): array
    {
        $named = array_map(SkillStandings::right(...), explode(', ', $keys));

        return ['en' => implode(', ', array_column($named, 'name')), 'ar' => implode('، ', array_column($named, 'name_ar'))];
    }

    /** @return array{en: string, ar: string}|null the month of the calendar a day of an exercise begins, `@last.from` */
    public static function month(string $from): ?array
    {
        return preg_match('/^@(last|before)\.from$/', $from, $its) === 1 ? self::of('month.'.$its[1]) : null;
    }

    /** @return array{en: string, ar: string} a figure, a table or a column by its name */
    public static function called(string $key): array
    {
        return self::of('called.'.$key) ?? Words::called($key);
    }

    /** @return array{en: string, ar: string}|null */
    private static function reason(string $key): ?array
    {
        $said = AcademyAnswer::why($key);

        return $said === null || ($said['en'] === __('workforce_academy.words.why.not_said', [], 'en') && $key !== 'not_said') ? null : ['en' => $said['en'], 'ar' => $said['ar']];
    }

    /** @return array{en: string, ar: string} */
    private static function notKnown(string $why): array
    {
        $because = self::reason($why);

        return self::twice(static fn (string $in): string => (string) __('workforce_academy.words.not_known', [], $in).($because === null ? '' : ': '.$because[$in]));
    }

    /** @return array{en: string, ar: string} */
    private static function figure(string $key): array
    {
        [$name, $end] = [...explode('.', $key, 2), ''];
        $called = self::called($name);

        return $end !== '' && Words::has('ends.'.$end) ? self::twice(static fn (string $in): string => Words::both('ends.'.$end, ['what_ar' => $called['ar'], 'what' => $called['en']])[$in]) : $called;
    }

    /** @return array{en: string, ar: string} the table, then whose row it is, then the column, unless it is the only one */
    private static function row(string $rest): array
    {
        $parts = explode('.', $rest);
        $table = self::called((string) array_shift($parts));
        $column = (string) array_pop($parts);
        $row = implode('.', $parts);
        $whose = $row === '' ? null : (self::of('row.'.$row) ?? ['en' => $row, 'ar' => $row]);
        $what = $column === 'value' || $column === '' ? null : self::called($column);

        return self::twice(static fn (string $in): string => implode(': ', array_filter([$table[$in], $whose[$in] ?? null, $what[$in] ?? null])));
    }

    /** @return array{en: string, ar: string}|null */
    private static function of(string $key): ?array
    {
        // The words of a row are names with spaces in them, and a dot in one is no way down.
        [$group, $name] = explode('.', $key, 2);
        $said = array_map(static fn (string $in): mixed => ((array) __('workforce_academy.words.'.$group, [], $in))[$name] ?? null, ['en' => 'en', 'ar' => 'ar']);

        return is_string($said['en']) && is_string($said['ar']) ? $said : null;
    }

    /**
     * @param  callable(string): string  $said
     * @return array{en: string, ar: string}
     */
    private static function twice(callable $said): array
    {
        return ['en' => $said('en'), 'ar' => $said('ar')];
    }
}
