<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use Brick\Math\BigDecimal;
use Closure;
use DateTimeImmutable;

/**
 * Which row of one entity's books is the same transaction as a row of the other's.
 *
 * Three footings, in the order they are believed: somebody said so, the two carry one reference, or
 * they are of one amount within a few days and nothing else could be meant. The last is shown as
 * likely and is nobody's word. What pairs with nothing is kept and says so: nothing is cancelled
 * out, and no row is dropped because another came close.
 *
 * It takes rows and gives rows back. It reads no books and adds nothing up.
 *
 * A row is looked for among those that carry one of its references or are worth the same, and never
 * held against every row of the other side: a year between two busy companies is thousands of each.
 */
final class IntercompanyMatching
{
    public const BY_A_PERSON = 'linked_by_a_person';

    public const BY_REFERENCE = 'same_reference';

    public const BY_AMOUNT = 'same_amount_and_near_date';

    /** @var list<string> */
    public const BASES = [self::BY_A_PERSON, self::BY_REFERENCE, self::BY_AMOUNT];

    /** How far apart two rows of one amount may be dated and still be taken for one transaction. */
    public const DAYS_APART = 10;

    /** A reference shorter than this is a word such as "1" or "adv", which any two rows may share. */
    private const SHORTEST_REFERENCE = 4;

    /**
     * Every row posted in the period on either side, each with its counterpart or without one.
     *
     * Rows from outside the period, drafts and cancelled ones are taken in only to explain a row
     * that is in it.
     *
     * @param  list<array<string, mixed>>  $ours
     * @param  list<array<string, mixed>>  $theirs
     * @param  list<array{0: string, 1: string, 2: int}>  $links  our row, their row, and the link that says so
     * @return list<array{ours: array<string, mixed>|null, theirs: array<string, mixed>|null, basis: string|null, link_id: int|null, why: list<string>}>
     */
    public static function of(array $ours, array $theirs, array $links, string $from, string $to): array
    {
        $ours = array_column($ours, null, 'key');
        $theirs = array_column($theirs, null, 'key');
        $rows = [];

        foreach ($links as [$one, $other, $link]) {
            if (isset($ours[$one], $theirs[$other])) {
                $rows[] = self::row($ours[$one], $theirs[$other], self::BY_A_PERSON, $from, $to, $link);
                unset($ours[$one], $theirs[$other]);
            }
        }

        $carrying = self::listed($theirs, self::references(...));

        foreach ($ours as $key => $one) {
            $other = self::nearest($one, self::among($theirs, $carrying, self::references($one), static fn (array $row): bool => $one['reverses'] === $row['reverses']));

            if ($other !== null) {
                $rows[] = self::row($one, $other, self::BY_REFERENCE, $from, $to);
                unset($ours[$key], $theirs[$other['key']]);
            }
        }

        $several = [];
        $oursWorth = self::listed($ours, self::worth(...));
        $theirsWorth = self::listed($theirs, self::worth(...));

        foreach ($ours as $key => $one) {
            $like = self::among($theirs, $theirsWorth, self::worth($one), static fn (array $row): bool => self::couldBe($one, $row));

            if ($like === []) {
                continue;
            }

            $other = reset($like);

            // One and only one on each side. Two of the same amount in one week is a question for a
            // person, and picking the first of them would be an answer nobody gave.
            if (count($like) === 1 && count(self::among($ours, $oursWorth, self::worth($other), static fn (array $row): bool => self::couldBe($row, $other))) === 1) {
                $rows[] = self::row($one, $other, self::BY_AMOUNT, $from, $to);
                unset($ours[$key], $theirs[$other['key']]);

                continue;
            }

            $several += [$key => true] + array_fill_keys(array_keys($like), true);
        }

        foreach ($ours as $one) {
            $rows[] = self::alone($one, null, isset($several[$one['key']]) ? 'several_could_be_it' : 'not_found_on_the_other_side');
        }

        foreach ($theirs as $other) {
            $rows[] = self::alone(null, $other, isset($several[$other['key']]) ? 'several_could_be_it' : 'not_found_on_this_side');
        }

        return array_values(array_filter($rows, static fn (array $row): bool => self::counts($row['ours'], $from, $to)
            || self::counts($row['theirs'], $from, $to)));
    }

    /**
     * Whether a row is part of what a side recorded in the period.
     *
     * @param  array<string, mixed>|null  $row
     */
    public static function counts(?array $row, string $from, string $to): bool
    {
        return $row !== null && $row['state'] === RelatedDealings::POSTED && $row['on'] >= $from && $row['on'] <= $to;
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     * @return array{ours: array<string, mixed>, theirs: array<string, mixed>, basis: string, link_id: int|null, why: list<string>}
     */
    private static function row(array $one, array $other, string $basis, string $from, string $to, ?int $link = null): array
    {
        $isOneCurrency = $one['currency'] === $other['currency'];
        $isOneTotal = self::same($one['total'], $other['total']);
        $isOneNet = $one['untaxed'] !== null && $other['untaxed'] !== null && self::same($one['untaxed'], $other['untaxed']);
        $within = static fn (array $row): bool => $row['on'] >= $from && $row['on'] <= $to;

        return ['ours' => $one, 'theirs' => $other, 'basis' => $basis, 'link_id' => $link, 'why' => array_keys(array_filter([
            'the_currencies_differ' => ! $isOneCurrency,
            'only_the_tax_differs' => $isOneCurrency && ! $isOneTotal && $isOneNet,
            'the_amounts_differ' => $isOneCurrency && ! $isOneTotal && ! $isOneNet,
            'it_is_not_posted_on_this_side' => $one['state'] === RelatedDealings::DRAFT,
            'it_is_not_posted_on_the_other_side' => $other['state'] === RelatedDealings::DRAFT,
            'it_was_cancelled_on_this_side' => $one['state'] === RelatedDealings::CANCELLED,
            'it_was_cancelled_on_the_other_side' => $other['state'] === RelatedDealings::CANCELLED,
            'the_two_are_dated_in_different_periods' => $within($one) !== $within($other),
        ]))];
    }

    /**
     * @param  array<string, mixed>|null  $one
     * @param  array<string, mixed>|null  $other
     * @return array{ours: array<string, mixed>|null, theirs: array<string, mixed>|null, basis: null, link_id: null, why: list<string>}
     */
    private static function alone(?array $one, ?array $other, string $why): array
    {
        return ['ours' => $one, 'theirs' => $other, 'basis' => null, 'link_id' => null, 'why' => [$why]];
    }

    /**
     * The rows under each word they can be found by.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  Closure(array<string, mixed>): list<string>  $by
     * @return array<string, array<string, true>> word => the keys of the rows
     */
    private static function listed(array $rows, Closure $by): array
    {
        $listed = [];

        foreach ($rows as $key => $row) {
            foreach ($by($row) as $word) {
                $listed[$word][$key] = true;
            }
        }

        return $listed;
    }

    /**
     * Those of the rows still without a counterpart that stand under one of these words and could be it.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, array<string, true>>  $listed
     * @param  list<string>  $words
     * @param  Closure(array<string, mixed>): bool  $could
     * @return array<string, array<string, mixed>>
     */
    private static function among(array $rows, array $listed, array $words, Closure $could): array
    {
        $found = [];

        foreach ($words as $word) {
            foreach (array_keys($listed[$word] ?? []) as $key) {
                if (isset($rows[$key]) && $could($rows[$key])) {
                    $found[$key] = $rows[$key];
                }
            }
        }

        return $found;
    }

    /**
     * What a row is worth, as a word: rows of one amount and currency stand under the same one.
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private static function worth(array $row): array
    {
        return $row['total'] === null ? [] : [$row['currency'].' '.BigDecimal::of($row['total'])->strippedOfTrailingZeros()];
    }

    /**
     * What a row can be found by: its own number, and what it quotes.
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private static function references(array $row): array
    {
        $words = array_map(
            static fn (mixed $word): string => mb_strtolower((string) preg_replace('/\s+/u', '', (string) $word)),
            [$row['name'], $row['reference']],
        );

        return array_values(array_filter($words, static fn (string $word): bool => mb_strlen($word) >= self::SHORTEST_REFERENCE));
    }

    /**
     * The one of several with this reference that is most like it, and always the same one.
     *
     * @param  array<string, mixed>  $one
     * @param  array<string, array<string, mixed>>  $candidates
     * @return array<string, mixed>|null
     */
    private static function nearest(array $one, array $candidates): ?array
    {
        $rank = static fn (array $row): array => [
            $row['state'] === RelatedDealings::POSTED ? 0 : 1,
            $row['currency'] === $one['currency'] && self::same($row['total'], $one['total']) ? 0 : 1,
            self::daysBetween($one, $row),
            $row['id'],
        ];

        usort($candidates, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));

        return $candidates[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     */
    private static function couldBe(array $one, array $other): bool
    {
        return $one['state'] === RelatedDealings::POSTED && $other['state'] === RelatedDealings::POSTED
            && $one['reverses'] === $other['reverses']
            && $one['currency'] === $other['currency']
            && self::same($one['total'], $other['total'])
            && self::daysBetween($one, $other) <= self::DAYS_APART;
    }

    private static function same(?string $one, ?string $other): bool
    {
        return $one !== null && $other !== null && BigDecimal::of($one)->isEqualTo($other);
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     */
    private static function daysBetween(array $one, array $other): int
    {
        return abs((int) (new DateTimeImmutable($one['on']))->diff(new DateTimeImmutable($other['on']))->format('%r%a'));
    }
}
