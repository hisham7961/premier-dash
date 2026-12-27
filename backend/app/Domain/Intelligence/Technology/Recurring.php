<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What is subscribed by the month at a moment, how it got from one to another, and who of those that began together is
 * still there. It takes subscriptions and gives figures; it reads nothing.
 *
 * The parts are those of the subscriptions in the books (`Business\Subscriptions\SubscriptionMovement`), told finer: who
 * paid before and pays again is `back` and not new, and who only stands still is `paused` and not lost. Both ends are
 * turned over at one rate, so that a currency that moved is no change of a contract.
 */
final class Recurring
{
    /**
     * @param  iterable<Subscribed>  $all
     * @param  array<string, string|null>  $rates  what one of each currency is worth in the one that is asked for; null is not known
     * @param  int|string|null  $project  only this one: what comes to it from another and what goes is then told apart
     */
    public static function between(iterable $all, CarbonImmutable $opens, CarbonImmutable $closes, array $rates, int|string|null $project = null): Moved
    {
        // How often each amount comes, by what it is part of: thousands of subscriptions have a handful of prices.
        $often = array_fill_keys(['opening', 'closing', ...Moved::UP, ...Moved::DOWN], []);
        $counts = array_fill_keys(['trials', ...array_keys($often)], 0);
        $isIn = static fn (?Terms $terms): bool => $terms !== null && ($project === null || $terms->project === $project);
        $unknown = ['unpriced' => 0, 'unturned' => 0, 'inferred' => 0, 'nameless' => 0];
        [$there, $here, $still] = [[], [], []];
        $all = is_array($all) ? $all : iterator_to_array($all, false);
        // Asked for only where somebody begins: looking through everybody is not free.
        $before = null;

        foreach ($all as $one) {
            [$was, $is] = [$one->at($opens), $one->at($closes)];
            $counts['trials'] += $isIn($is) && $is->state === 'trial' ? 1 : 0;
            [$paid, $pays] = [$was?->isPaying() ?? false, $is?->isPaying() ?? false];
            // Whoever holds nothing under a name is one for each subscription.
            $who = $one->customer ?? 'only '.$one->key;
            $paid && $isIn($was) && $there[$who] = true;
            $pays && $isIn($is) && $here[$who] = true;
            $is?->state === 'paused' && $isIn($is) && $still[$who] = true;

            if (! ($paid && $isIn($was)) && ! ($pays && $isIn($is))) {
                continue;
            }

            $unknown['nameless'] += $one->customer === null ? 1 : 0;
            $unknown['inferred'] += ($paid && $one->isInferred($opens)) || ($pays && $one->isInferred($closes)) ? 1 : 0;
            [$old, $new] = [$paid ? self::worth($was, $opens, $rates) : BigDecimal::zero(), $pays ? self::worth($is, $closes, $rates) : BigDecimal::zero()];

            // One without a price at either end is in neither of them, or its price alone would look like a change.
            if (is_string($old) || is_string($new)) {
                $unknown[is_string($old) ? $old : $new]++;

                continue;
            }

            $part = match (true) {
                $paid && $pays && $isIn($was) && $isIn($is) => $old === $new ? null : ['less', null, 'more'][1 + $new->compareTo($old)],
                $paid && $pays => $isIn($is) ? 'moved_in' : 'moved_out',
                $paid => match ($is?->state) {
                    'ended' => 'lost', 'paused' => 'paused', default => 'unclear'
                },
                default => $one->hadPaidBefore($opens) || ($one->customer !== null && isset(($before ??= self::whoPaidBefore($all, $opens))[$one->customer])) ? 'back' : 'new',
            };

            if ($paid && $isIn($was)) {
                self::tally($often['opening'], $old);
                $counts['opening']++;
            }

            if ($pays && $isIn($is)) {
                self::tally($often['closing'], $new);
                $counts['closing']++;
            }

            if ($part !== null) {
                self::tally($often[$part], match ($part) {
                    'more', 'less' => $new->minus($old)->abs(), 'new', 'back', 'moved_in' => $new, default => $old
                });
                $counts[$part]++;
            }
        }

        $gone = array_diff_key($there, $here);

        $sums = array_map(static fn (array $its): BigDecimal => array_reduce($its, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one[1]->multipliedBy($one[0])), BigDecimal::zero()), $often);

        return new Moved($sums['opening'], $sums['closing'], array_diff_key($sums, ['opening' => 0, 'closing' => 0]), $counts, ['opening' => count($there), 'closing' => count($here), 'lost' => count(array_diff_key($gone, $still)), 'paused' => count(array_intersect_key($gone, $still))], $unknown);
    }

    /** @param  array<int, array{0: int, 1: BigDecimal}>  $often  how often each amount came */
    private static function tally(array &$often, BigDecimal $amount): void
    {
        $which = spl_object_id($amount);
        $often[$which] ??= [0, $amount];
        $often[$which][0]++;
    }

    /**
     * Those who first paid in one month, and how many of them, and how much of what they first paid, is there after each month.
     *
     * @param  iterable<Subscribed>  $all
     * @param  list<CarbonImmutable>  $months  the first moment of each month, one after the other, and the moment after the last
     * @param  array<string, string|null>  $rates
     * @return list<array{began: CarbonImmutable, people: int, amount: BigDecimal, stay: list<int>, worth: list<BigDecimal>, unknown: int}> `stay` and `worth` begin with the end of the first month
     */
    public static function together(iterable $all, array $months, array $rates): array
    {
        $firstPaid = [];
        $of = [];

        foreach ($all as $one) {
            $who = $one->customer ?? 'only '.$one->key;
            $since = $one->paidSince();
            $of[$who][] = $one;

            if ($since !== null && (! isset($firstPaid[$who]) || $since < $firstPaid[$who])) {
                $firstPaid[$who] = $since;
            }
        }

        $rows = [];

        foreach (array_slice($months, 0, -1) as $nth => $began) {
            $ends = array_slice($months, $nth + 1);
            $people = array_keys(array_filter($firstPaid, static fn (CarbonImmutable $since): bool => $since >= $began && $since < $ends[0]));
            $row = ['began' => $began, 'people' => count($people), 'amount' => BigDecimal::zero(), 'stay' => array_fill(0, count($ends), 0), 'worth' => array_fill(0, count($ends), BigDecimal::zero()), 'unknown' => 0];

            foreach ($people as $who) {
                $first = $firstPaid[$who];

                foreach ($of[$who] as $one) {
                    $at = $one->at($first->addSecond());
                    $begins = $at !== null && $one->paidSince()?->equalTo($first) ? self::worth($at, $first, $rates) : BigDecimal::zero();
                    is_string($begins) ? $row['unknown']++ : $row['amount'] = $row['amount']->plus($begins);
                }

                foreach ($ends as $after => $end) {
                    $isThere = false;

                    foreach ($of[$who] as $one) {
                        $at = $one->at($end);

                        if ($at === null || ! ($at->isPaying() || $at->state === 'paused')) {
                            continue;
                        }

                        $isThere = true;
                        $worth = $at->isPaying() ? self::worth($at, $end, $rates) : BigDecimal::zero();
                        $row['worth'][$after] = is_string($worth) ? $row['worth'][$after] : $row['worth'][$after]->plus($worth);
                    }

                    $row['stay'][$after] += $isThere ? 1 : 0;
                }
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array<string, true> who had paid for something before a moment and held nothing paid at it */
    private static function whoPaidBefore(array $all, CarbonImmutable $moment): array
    {
        [$paid, $pays] = [[], []];

        foreach ($all as $one) {
            if ($one->customer !== null && $one->hadPaidBefore($moment)) {
                $paid[$one->customer] = true;
                ($one->at($moment)?->isPaying() ?? false) && $pays[$one->customer] = true;
            }
        }

        return array_diff_key($paid, $pays);
    }

    /** @param  array<string, string|null>  $rates */
    private static function worth(Terms $terms, CarbonImmutable $at, array $rates): BigDecimal|string
    {
        static $known = [];
        $rate = $rates[$terms->currency] ?? null;
        // A company has thousands of subscriptions and a handful of prices.
        $price = $terms->price.'|'.$terms->currency.'|'.$terms->every.'|'.$terms->everyCount.'|'.($terms->isReduced($at) ? $terms->reduction : '').'|'.$rate;

        if (! isset($known[$price])) {
            $amount = $terms->monthly($at);
            $known = [...(count($known) > 1_000 ? [] : $known), $price => $amount === null ? 'unpriced' : ($rate === null ? 'unturned' : $amount->multipliedBy($rate))];
        }

        return $known[$price];
    }
}
