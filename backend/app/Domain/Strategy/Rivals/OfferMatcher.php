<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Intelligence\Comparable\Measure;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Parties\WhatIsOurs;
use App\Domain\Strategy\Said;
use App\Models\StrategyItemMatch;
use App\Models\StrategyRivalItem;

/**
 * Whether one of our offers and one of theirs are the same, by the numbers on them first, then by brand,
 * name, size, pack, unit and features.
 *
 * Only the number of an article or its maker says that two things are one. Everything else is a likeness, and
 * a person has the last word on it.
 */
final class OfferMatcher
{
    /** Of a hundred words, how many two names have in common to be one name. */
    private const SAME_NAME = 80;

    private const LIKE_NAME = 50;

    private const FAINTLY_LIKE = 30;

    /** Words that tell no article from another. */
    private const SAYS_NOTHING = ['a', 'an', 'and', 'by', 'for', 'from', 'in', 'of', 'the', 'to', 'with', 'و', 'في', 'من', 'مع'];

    /** What is neither the same nor instead of it is no match, and null. */
    public static function judge(OurOffer $ours, StrategyRivalItem $theirs): ?Verdict
    {
        if ($ours->kind !== $theirs->kind && ! self::mayStandForEachOther($ours->kind, $theirs->kind)) {
            return null;
        }

        [$sameNumber, $otherNumber] = self::numbers($ours, $theirs);

        if ($sameNumber !== null) {
            $said = Said::of('strategy_rivals.match.same_'.$sameNumber);

            return new Verdict(StrategyItemMatch::EXACT, [$said], [], Confidence::of(Confidence::HIGH, $said), 1000);
        }

        $against = $otherNumber === null ? [] : [Said::of('strategy_rivals.match.other_'.$otherNumber)];
        [$basis, $strength] = [[], 0];
        $brand = self::brands($ours, $theirs);
        [$alike, $apart] = self::alike($ours, $theirs);
        $category = $ours->category !== null && $theirs->category !== null
            && array_intersect(self::words($ours->category), self::words($theirs->category)) !== [];

        if ($brand === true) {
            $basis[] = Said::of('strategy_rivals.match.same_brand');
            $strength += 200;
        } elseif ($brand === false) {
            $against[] = Said::of('strategy_rivals.match.other_brand');
        }

        if ($alike >= self::LIKE_NAME) {
            $basis[] = Said::of($alike >= self::SAME_NAME ? 'strategy_rivals.match.same_name' : 'strategy_rivals.match.like_name');
        }

        if ($alike >= self::LIKE_NAME && $apart !== []) {
            $against[] = Said::of('strategy_rivals.match.other_words', ['words' => implode(', ', array_slice($apart, 0, 6))]);
        }

        if ($category) {
            $basis[] = Said::of('strategy_rivals.match.same_category');
            $strength += 100;
        }

        $strength += $alike * 3;
        $size = self::size($ours, $theirs);
        in_array($size, ['same_size', 'same_period'], true) ? $basis[] = Said::of('strategy_rivals.match.'.$size) : $against[] = Said::of('strategy_rivals.match.'.$size);
        $shared = array_intersect(array_map(self::fold(...), $ours->features), array_map(self::fold(...), $theirs->features));

        if ($shared !== []) {
            $basis[] = Said::of('strategy_rivals.match.shared_features', ['count' => count($shared)]);
            $strength += 10 * min(5, count($shared));
        }

        $isLikely = $alike >= self::LIKE_NAME || ($category && ($alike >= self::FAINTLY_LIKE || $shared !== []));

        if (! $isLikely) {
            return null;
        }

        // Counted in other units, nothing about the two can be compared, and saying so spares the next one the question.
        if ($size === 'other_unit') {
            return new Verdict(StrategyItemMatch::REFUSED, $basis, $against, Confidence::of(Confidence::MEDIUM, Said::of('strategy_rivals.match.other_unit')), $strength);
        }

        // One word that only one of them has, or one letter, tells two articles of a brand apart.
        $isOne = $brand === true && $alike >= self::SAME_NAME && $apart === [] && in_array($size, ['same_size', 'same_period'], true) && $otherNumber === null;

        return new Verdict(
            $isOne ? StrategyItemMatch::EXACT : StrategyItemMatch::SUBSTITUTE,
            $basis, $against,
            Confidence::of(
                match (true) {
                    $isOne => Confidence::MEDIUM,
                    $brand === true && $alike >= self::SAME_NAME, $category && $alike >= self::LIKE_NAME => Confidence::MEDIUM,
                    default => Confidence::LOW,
                },
                ...array_slice([...$basis, ...$against], 0, 4),
            ),
            $strength + ($isOne ? 300 : 0) + ($size === 'same_size' ? 60 : 0),
        );
    }

    /** @return list<string> the words two names are found by, without brand, size and pack */
    public static function words(?string $name, ?string $brand = null): array
    {
        $gone = $brand === null ? [] : explode(' ', self::fold($brand));

        return array_values(array_unique(array_filter(
            explode(' ', self::fold(Measure::without((string) preg_replace('/(?<=\p{L})[\'’]s(?!\p{L})/u', 's', (string) $name)))),
            static fn (string $word): bool => $word !== '' && ! in_array($word, $gone, true),
        )));
    }

    public static function fold(?string $words): string
    {
        return WhatIsOurs::folded([$words])[0] ?? '';
    }

    /** Barcodes of 8, 12, 13 and 14 digits are one number with noughts before it. */
    public static function number(string $kind, string $number): string
    {
        $number = WhatIsOurs::number($number);

        return $kind === 'gtin' ? str_pad($number, 14, '0', STR_PAD_LEFT) : $number;
    }

    /** A service that is billed by the month and a plan are the same kind of thing under two names. */
    private static function mayStandForEachOther(string $one, string $other): bool
    {
        $billed = [StrategyRivalItem::SERVICE, StrategyRivalItem::PLAN, StrategyRivalItem::APP];

        return in_array($one, $billed, true) && in_array($other, $billed, true);
    }

    /** @return array{?string, ?string} the kind of number that is the same, or the kind that is another */
    private static function numbers(OurOffer $ours, StrategyRivalItem $theirs): array
    {
        $other = null;

        foreach (OurOffer::PUBLIC_NUMBERS as $kind) {
            [$here, $there] = [$ours->identifiers[$kind] ?? null, $theirs->identifiers[$kind] ?? null];

            if ($here === null || $there === null) {
                continue;
            }

            // Two makers may give two articles the same number of their own.
            if (self::number($kind, $here) === self::number($kind, $there) && ($kind === 'gtin' || self::brands($ours, $theirs) === true)) {
                return [$kind, null];
            }

            $other ??= $kind;
        }

        return [null, $other];
    }

    private static function brands(OurOffer $ours, StrategyRivalItem $theirs): ?bool
    {
        if ($ours->brand === null) {
            return null;
        }

        if ($theirs->brand !== null) {
            return self::fold($ours->brand) === self::fold($theirs->brand);
        }

        // Many shops write the brand into the name and nowhere else.
        return str_contains(' '.self::fold($theirs->name).' ', ' '.self::fold($ours->brand).' ') ? true : null;
    }

    /**
     * Of the words of both names together, how many of a hundred are in both, and which only one of them has.
     * In whichever language they are nearest.
     *
     * @return array{int, list<string>}
     */
    private static function alike(OurOffer $ours, StrategyRivalItem $theirs): array
    {
        $best = [0, []];

        foreach (array_filter([$ours->name, $ours->nameAr]) as $here) {
            foreach (array_filter([$theirs->name, $theirs->name_ar]) as $there) {
                [$a, $b] = [self::words($here, $ours->brand), self::words($there, $theirs->brand ?? $ours->brand)];
                $all = array_values(array_unique([...$a, ...$b]));
                $alike = $all === [] ? 0 : intdiv(count(array_intersect($a, $b)) * 100, count($all));
                $alike <= $best[0] || $best = [$alike, array_values(array_diff($all, array_intersect($a, $b), self::SAYS_NOTHING))];
            }
        }

        return $best;
    }

    private static function size(OurOffer $ours, StrategyRivalItem $theirs): string
    {
        $there = Items::measureOf($theirs);

        if ($ours->kind !== StrategyRivalItem::PRODUCT && $ours->measure === null && $there === null) {
            return self::period($ours, $theirs);
        }

        $size = match (true) {
            $ours->measure === null || $there === null => 'size_not_stated',
            $ours->measure->kind !== $there->kind => 'other_unit',
            $ours->measure->isAsMuchAs($there) && $ours->measure->pack === $there->pack => 'same_size',
            default => 'other_size',
        };

        return $ours->kind !== StrategyRivalItem::PRODUCT && $size === 'same_size' ? self::period($ours, $theirs) : $size;
    }

    private static function period(OurOffer $ours, StrategyRivalItem $theirs): string
    {
        return match (true) {
            $ours->period === null || $theirs->period === null => 'period_not_stated',
            $ours->period === $theirs->period => 'same_period',
            default => 'other_period',
        };
    }
}
