<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * What is rented and seems not to be used. It is a question and no order: something may stand ready on purpose. What
 * nobody watched is not idle, it is not known.
 */
final readonly class IdleResources
{
    /** Busier than this on any day, and it is used. */
    private const int BUSY_PERCENT = 5;

    /** Watched on fewer days, and a quiet week would look like idleness. */
    public const int LEAST_DAYS = 14;

    private const RUNS = ['server', 'database'];

    private const SEATED = ['seat_plan', 'licence'];

    /**
     * @param  list<Rented>  $all
     * @return array{idle: list<Idle>, not_watched: list<Rented>} what costs most first
     */
    public static function among(array $all): array
    {
        [$idle, $unwatched, $named] = [[], [], []];

        foreach ($all as $one) {
            $isOn = in_array($one->state, ['on', 'ending', null], true);
            $busiest = $one->busy === [] ? null : array_reduce($one->busy, static fn (BigDecimal $most, string $day): BigDecimal => BigDecimal::max($most, $day), BigDecimal::zero());
            $price = $one->aMonth === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok($one->aMonth);

            if ($one->state === 'off' && ($one->aMonth?->isPositive() ?? false)) {
                $idle[] = new Idle(Idle::OFF_AND_PAID, $one, $price, []);
            } elseif ($isOn && in_array($one->kind, self::RUNS, true)) {
                if (count($one->busy) < self::LEAST_DAYS) {
                    $unwatched[] = $one;
                } elseif ($busiest->isLessThanOrEqualTo(self::BUSY_PERCENT)) {
                    $idle[] = new Idle(Idle::BARELY_USED, $one, $price, ['days' => count($one->busy), 'percent' => (string) $busiest->strippedOfTrailingZeros()]);
                }
            } elseif ($isOn && in_array($one->kind, self::SEATED, true)) {
                if ($one->seats !== null && $one->seats > 0 && $one->seatsUsed !== null && $one->seatsUsed < $one->seats) {
                    $empty = $one->seats - $one->seatsUsed;
                    $idle[] = new Idle(Idle::EMPTY_SEATS, $one, $one->aMonth === null ? $price : Metric::ok($one->aMonth->multipliedBy($empty)->dividedBy($one->seats)), ['empty' => $empty, 'seats' => $one->seats]);
                } elseif ($one->seatsUsed === null) {
                    $unwatched[] = $one;
                }
            }

            // Two of one kind under one name in two places may be one thing paid twice.
            if ($isOn && ! in_array($one->kind, ['repository', 'app', 'other'], true)) {
                $called = $one->kind.' '.mb_strtolower(trim($one->name));
                isset($named[$called]) ? $idle[] = new Idle(Idle::TWICE, $one, $price, ['other' => $named[$called]->key], $named[$called]->source !== $one->source) : $named[$called] = $one;
            }
        }

        usort($idle, static fn (Idle $a, Idle $b): int => ($b->aMonth->money()?->currency === $a->aMonth->money()?->currency ? $b->aMonth->money()?->compareTo($a->aMonth->money() ?? $b->aMonth->money()) : null) ?? ($a->aMonth->isAvailable() ? -1 : 1));

        return ['idle' => $idle, 'not_watched' => $unwatched];
    }

    /**
     * What all of it costs a month in one currency. One thing may seem idle for two reasons and is rented once: only the
     * larger amount of it counts.
     *
     * @param  list<Idle>  $idle
     */
    public static function together(array $idle, string $currency): ?Money
    {
        $most = [];

        foreach ($idle as $one) {
            $amount = $one->aMonth->money();

            if ($amount !== null && $amount->currency === $currency && (! isset($most[$one->what->key]) || $amount->compareTo($most[$one->what->key]) > 0)) {
                $most[$one->what->key] = $amount;
            }
        }

        return array_reduce($most, static fn (?Money $sum, Money $one): Money => $sum?->plus($one) ?? $one);
    }

    /**
     * The same, no surer than it is known that things of one name at two sources are two: were they one, there would be
     * nothing to give up twice.
     *
     * @param  list<Idle>  $idle
     */
    public static function between(array $idle, string $currency): ?Metric
    {
        $most = self::together($idle, $currency);

        if ($most === null) {
            return null;
        }

        $things = [];

        foreach ($idle as $one) {
            $of = $one->mayBeOne ? null : self::together([$one], $currency);

            if ($of !== null) {
                $its = &$things[$one->what->kind.' '.preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($one->what->name))][$one->what->source ?? 0][$one->what->key];
                $its = $its === null || $of->compareTo($its) > 0 ? $of : $its;
                unset($its);
            }
        }

        return $things === [] ? MayBeOne::between(Money::zero($currency), $most) : MayBeOne::sum(array_map(static fn (array $sources): array => array_map(array_values(...), $sources), $things), $most);
    }
}
