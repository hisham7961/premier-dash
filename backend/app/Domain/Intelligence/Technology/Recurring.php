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
 *
 * A person is followed and not a subscription: whoever ends one and begins another on the way pays more or less, and
 * whoever went to another project of the company is not lost to it. Of whom nobody tells any more is told apart.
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
        // By subscriber: there at the beginning, here at the end, and what is known of those who are not here any more.
        [$there, $here, $still, $unsure, $wentTo, $cameFrom, $unpriced, $beganUnpriced] = array_fill(0, 8, []);
        // What each paid and pays of it, what may still be paid, and what ended and began in between.
        [$first, $last, $holds, $maybe, $ended, $begun] = array_fill(0, 6, []);
        $all = is_array($all) ? $all : iterator_to_array($all, false);
        $tell = static function (string $part, BigDecimal $amount) use (&$often, &$counts): void {
            self::tally($often[$part], $amount);
            $counts[$part]++;
        };

        foreach ($all as $one) {
            [$was, $is] = [$one->at($opens), $one->at($closes)];
            $counts['trials'] += $isIn($is) && $is->state === 'trial' ? 1 : 0;
            [$paid, $pays] = [$was?->isPaying() ?? false, $is?->isPaying() ?? false];
            [$paidHere, $paysHere] = [$paid && $isIn($was), $pays && $isIn($is)];
            // Whoever holds nothing under a name is one for each subscription.
            $who = $one->customer ?? 'only '.$one->key;
            $paidHere && $there[$who] = true;
            $paysHere && $here[$who] = true;
            $is?->state === 'paused' && $isIn($is) && $still[$who] = true;
            (($is?->state === 'unknown' && $isIn($is)) || ($paidHere && $is?->state === 'trial')) && $unsure[$who] = true;
            // Paid for in another project now and not at the beginning, or the other way round: that is where somebody went or came from.
            $pays && ! $paysHere && (! $paid || $paidHere) && $wentTo[$who] = true;
            $paid && ! $paidHere && ($paysHere || $is?->state === 'ended') && $cameFrom[$who] = true;

            if (! $paidHere && ! $paysHere) {
                continue;
            }

            $unknown['nameless'] += $one->customer === null ? 1 : 0;
            $unknown['inferred'] += ($paid && $one->isInferred($opens)) || ($pays && $one->isInferred($closes)) ? 1 : 0;
            [$old, $new] = [$paid ? self::worth($was, $opens, $rates) : BigDecimal::zero(), $pays ? self::worth($is, $closes, $rates) : BigDecimal::zero()];

            // One without a price at either end is in neither of them, or its price alone would look like a change.
            if (is_string($old) || is_string($new)) {
                $unknown[is_string($old) ? $old : $new]++;
                $paysHere && $unpriced[$who] = true;
                $paysHere && ! $paid && $beganUnpriced[$who] = true;

                continue;
            }

            if ($paidHere) {
                $tell('opening', $old);
                self::add($first, $who, $old);
            }

            if ($paysHere) {
                $tell('closing', $new);
                self::add($holds, $who, $new);
                $paid && ! $paidHere || self::add($last, $who, $new);
            }

            if (! $paid) {
                $begun[$who][] = [$new, $one->hadPaidBefore($opens)];
            } elseif ($paidHere && $paysHere) {
                $old === $new || $old->isEqualTo($new) || $tell($new->isGreaterThan($old) ? 'more' : 'less', $new->minus($old)->abs());
            } elseif ($pays) {
                $tell($paysHere ? 'moved_in' : 'moved_out', $paysHere ? $new : $old);
                $paysHere || self::add($last, $who, $old);
            } elseif ($is?->state === 'ended') {
                $ended[$who][] = $old;
            } elseif ($is?->state === 'paused') {
                $tell('paused', $old);
            } else {
                $tell('unclear', $old);
                self::add($maybe, $who, $old);
            }
        }

        self::settleWhatBegan($begun, $ended, $there, $cameFrom, $all, $opens, $tell);

        foreach ($ended as $who => $amounts) {
            // Somebody who went to another project is not lost. Of one who changed to something without a price it is not known what is left.
            $part = isset($wentTo[$who]) ? 'moved_out' : (isset($beganUnpriced[$who]) ? 'unclear' : 'lost');

            foreach ($amounts as $amount) {
                $tell($part, $amount);
                $part === 'moved_out' && self::add($last, (string) $who, $amount);
                $part === 'unclear' && self::add($maybe, (string) $who, $amount);
            }
        }

        $gone = array_diff_key($there, $here);
        $apart = [];

        foreach (['moved_out' => $wentTo, 'paused' => $still, 'unclear' => $unsure] as $how => $those) {
            $apart[$how] = count(array_intersect_key($gone, $those));
            $gone = array_diff_key($gone, $those);
        }

        $sums = array_map(self::sum(...), $often);
        $known = array_diff_key($here, $unpriced);

        return new Moved($sums['opening'], $sums['closing'], array_diff_key($sums, ['opening' => 0, 'closing' => 0]), $counts, ['opening' => count($there), 'closing' => count($here), 'lost' => count($gone), 'paused' => $apart['paused']],
            $unknown, $apart['moved_out'], $apart['unclear'], self::same($first, $last, $maybe), ['people' => count($known), 'amount' => array_reduce(array_intersect_key($holds, $unpriced), static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->minus($one), $sums['closing'])]);
    }

    /**
     * What began: new, back again, or something more of somebody who was there all the time. Who ended one and began
     * another changed a plan: only the difference is told, and what ended with it is told by nothing else.
     *
     * @param  array<string, non-empty-list<array{0: BigDecimal, 1: bool}>>  $begun  by subscriber, and whether it had been paid for before
     * @param  array<string, non-empty-list<BigDecimal>>  $ended
     * @param  array<string, true>  $there
     * @param  array<string, true>  $cameFrom
     * @param  list<Subscribed>  $all
     */
    private static function settleWhatBegan(array $begun, array &$ended, array $there, array $cameFrom, array $all, CarbonImmutable $opens, \Closure $tell): void
    {
        // Asked for only where somebody begins: looking through everybody is not free.
        $before = $begun === [] ? [] : self::whoPaidBefore($all, $opens);

        foreach ($begun as $who => $its) {
            if (isset($there[$who], $ended[$who])) {
                $more = BigDecimal::sum(...array_column($its, 0))->minus(BigDecimal::sum(...$ended[$who]));
                $more->isZero() || $tell($more->isPositive() ? 'more' : 'less', $more->abs());
                unset($ended[$who]);

                continue;
            }

            foreach ($its as [$amount, $hadPaid]) {
                $tell(match (true) {
                    isset($there[$who]) => $hadPaid ? 'back' : 'more',
                    isset($cameFrom[$who]) => 'moved_in',
                    default => $hadPaid || isset($before[$who]) ? 'back' : 'new',
                }, $amount);
            }
        }
    }

    /**
     * What those who were there at the beginning pay at the end, each held against what they paid themselves.
     *
     * @param  array<string, BigDecimal>  $first
     * @param  array<string, BigDecimal>  $last
     * @param  array<string, BigDecimal>  $maybe  what they pay besides, if what is no longer told still runs
     * @return array{kept: BigDecimal, kept_at_most: BigDecimal, pays: BigDecimal, pays_at_most: BigDecimal}
     */
    private static function same(array $first, array $last, array $maybe): array
    {
        $often = array_fill_keys(['kept', 'kept_at_most', 'pays', 'pays_at_most'], []);

        foreach ($first as $who => $paid) {
            $pays = $last[$who] ?? null;
            $atMost = isset($maybe[$who]) ? ($pays?->plus($maybe[$who]) ?? $maybe[$who]) : $pays;

            foreach (['' => $pays, '_at_most' => $atMost] as $end => $amount) {
                if ($amount !== null) {
                    self::tally($often['pays'.$end], $amount);
                    self::tally($often['kept'.$end], $amount === $paid || $amount->isGreaterThan($paid) ? $paid : $amount);
                }
            }
        }

        return array_map(self::sum(...), $often);
    }

    /** @param  array<string, BigDecimal>  $of  by subscriber */
    private static function add(array &$of, string $who, BigDecimal $amount): void
    {
        $of[$who] = isset($of[$who]) ? $of[$who]->plus($amount) : $amount;
    }

    /** @param  array<int, array{0: int, 1: BigDecimal}>  $often */
    private static function sum(array $often): BigDecimal
    {
        return array_reduce($often, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one[1]->multipliedBy($one[0])), BigDecimal::zero());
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
     * @return list<array{began: CarbonImmutable, people: int, amount: BigDecimal, stay: list<int>, worth: list<BigDecimal>, unknown: int, unsure: list<int>, untold: list<int>}> `stay` and `worth` begin with the end of the first month; `unsure` are those of whom it is not told whether they are there, `untold` the subscriptions without a known amount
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
            $row = ['began' => $began, 'people' => count($people), 'amount' => BigDecimal::zero(), 'stay' => array_fill(0, count($ends), 0), 'worth' => array_fill(0, count($ends), BigDecimal::zero()), 'unknown' => 0, 'unsure' => array_fill(0, count($ends), 0), 'untold' => array_fill(0, count($ends), 0)];

            foreach ($people as $who) {
                $first = $firstPaid[$who];

                foreach ($of[$who] as $one) {
                    $at = $one->at($first->addSecond());
                    $begins = $at !== null && $one->paidSince()?->equalTo($first) ? self::worth($at, $first, $rates) : BigDecimal::zero();
                    is_string($begins) ? $row['unknown']++ : $row['amount'] = $row['amount']->plus($begins);
                }

                foreach ($ends as $after => $end) {
                    [$isThere, $isUnsure] = [false, false];

                    foreach ($of[$who] as $one) {
                        $at = $one->at($end);

                        if ($at?->state === 'unknown') {
                            $isUnsure = true;
                            $row['untold'][$after]++;
                        }

                        if ($at === null || ! ($at->isPaying() || $at->state === 'paused')) {
                            continue;
                        }

                        $isThere = true;
                        $worth = $at->isPaying() ? self::worth($at, $end, $rates) : BigDecimal::zero();
                        is_string($worth) ? $row['untold'][$after]++ : $row['worth'][$after] = $row['worth'][$after]->plus($worth);
                    }

                    $row['stay'][$after] += $isThere ? 1 : 0;
                    $row['unsure'][$after] += $isUnsure && ! $isThere ? 1 : 0;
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
