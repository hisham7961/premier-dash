<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use DateTimeInterface;

/**
 * Needs for capital in the order they would be met, and how far a sum somebody named reaches.
 *
 * What another one waits for comes before it. Among those that wait for nothing the higher score is first, then
 * the earlier month, then the one written down first. One that does not fit is passed over and told; a smaller
 * one after it may still fit. One investment that stands there twice is taken once, and one that is there already
 * is not taken at all.
 *
 * It adds what plans ask for, at the rates of one day. It is no figure of any books.
 */
final readonly class CapitalOrder
{
    public function __construct(private CurrencyConverter $converter) {}

    /**
     * @param  list<CapitalAsk>  $asks
     * @param  list<int>  $there  the keys of what is there already and takes nothing of the sum
     * @return list<LaidCapital> in the order they came
     */
    public function lay(array $asks, string $currency, ?Money $available, DateTimeInterface $ratesOn, array $there = []): array
    {
        $waiting = $all = array_column($asks, null, 'key');
        $left = $worst = $available;
        $states = array_fill_keys($there, LaidCapital::FITS);
        $laid = [];

        while ($waiting !== []) {
            $next = self::next($waiting, $states);
            $isStuck = $next === null;
            $next ??= self::first($waiting);
            unset($waiting[$next->key]);

            $need = $this->in($currency, $next->need, $next->companyId, $ratesOn);
            [$state, $because] = $isStuck ? self::whyItWaits($next, $all, $states) : self::whyNot($next, $states);
            $state ??= match (true) {
                ! $need->isAvailable() => LaidCapital::NOT_KNOWN,
                $left !== null && $need->money()->compareTo($left) > 0 => LaidCapital::TOO_MUCH,
                default => LaidCapital::FITS,
            };
            $states[$next->key] = $state;
            $takes = $state === LaidCapital::FITS && $available !== null;

            if ($takes) {
                $most = $this->in($currency, $next->most ?? $next->need, $next->companyId, $ratesOn);
                $left = $left->minus($need->money());
                // Once one of them is not known, nothing after it can be told for the worse case either.
                $worst = $worst === null || $next->most === null || ! $most->isAvailable() ? null : $worst->minus($most->money());
            }

            $laid[] = new LaidCapital(
                $next->key, count($laid) + 1, $state, $because, $need,
                $takes ? Metric::ok($left)->asSureAs($need) : null,
                $takes && $worst !== null ? Metric::ok($worst)->asSureAs($need) : null,
            );
        }

        return $laid;
    }

    /**
     * What several amounts of plans come to, or nothing where one of them is not known.
     *
     * @param  list<Metric>  $amounts  in one currency
     */
    public static function together(array $amounts, string $currency): Metric
    {
        $sum = Money::zero($currency);

        foreach ($amounts as $one) {
            if ($one->money() === null) {
                return Metric::missingAs($one);
            }

            $sum = $sum->plus($one->money());
        }

        return Metric::ok($sum)->asSureAs(...$amounts);
    }

    /** An amount of a plan at the rate of one day, or why there is none. */
    public function in(string $currency, Metric $amount, ?int $companyId, DateTimeInterface $on): Metric
    {
        $money = $amount->money();

        if ($money === null || $money->currency === $currency) {
            return $amount;
        }

        try {
            return Metric::ok($this->converter->convertAtOneTable($money, $currency, $on, $companyId))->asSureAs($amount);
        } catch (MissingExchangeRateException) {
            return Metric::missing(
                Unavailable::MISSING_EXCHANGE_RATE,
                "No rate from {$money->currency} to {$currency} is on record near {$on->format('Y-m-d')}.",
                "لا يوجد سعر صرف مسجل من {$money->currency} إلى {$currency} قرب {$on->format('Y-m-d')}.",
            );
        }
    }

    /**
     * @param  array<int, CapitalAsk>  $waiting
     * @param  array<int, string>  $states
     */
    private static function next(array $waiting, array $states): ?CapitalAsk
    {
        $free = array_filter($waiting, static fn (CapitalAsk $one): bool => array_filter($one->after, static fn (int $key): bool => ! self::isThere($key, $states)) === []);

        return $free === [] ? null : self::first($free);
    }

    /** @param  non-empty-array<int, CapitalAsk>  $among */
    private static function first(array $among): CapitalAsk
    {
        usort($among, static function (CapitalAsk $one, CapitalAsk $other): int {
            $byScore = match (true) {
                $one->score !== null && $other->score !== null => BigDecimal::of($other->score)->compareTo($one->score),
                default => ($one->score === null) <=> ($other->score === null),
            };

            return $byScore ?: [$one->from ?? '9999', $one->key] <=> [$other->from ?? '9999', $other->key];
        });

        return $among[0];
    }

    /**
     * @param  array<int, string>  $states
     * @return array{0: string|null, 1: list<int>}
     */
    private static function whyNot(CapitalAsk $one, array $states): array
    {
        $twins = array_values(array_filter($one->sameAs, static fn (int $key): bool => self::isThere($key, $states)));
        $against = array_values(array_filter($one->notBeside, static fn (int $key): bool => self::isThere($key, $states)));

        return match (true) {
            $one->isBlocked => [LaidCapital::BLOCKED, []],
            $twins !== [] => [LaidCapital::COUNTED, $twins],
            $against !== [] => [LaidCapital::NOT_BESIDE, $against],
            default => [null, []],
        };
    }

    /**
     * @param  array<int, CapitalAsk>  $all
     * @param  array<int, string>  $states
     * @return array{0: string, 1: list<int>}
     */
    private static function whyItWaits(CapitalAsk $one, array $all, array $states): array
    {
        if ($one->isBlocked) {
            return [LaidCapital::BLOCKED, []];
        }

        $missing = array_values(array_filter($one->after, static fn (int $key): bool => ! self::isThere($key, $states)));
        $seen = [];
        $ahead = $missing;

        while ($ahead !== []) {
            $key = array_pop($ahead);

            if ($key === $one->key) {
                return [LaidCapital::IN_A_CIRCLE, $missing];
            }

            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $ahead = [...$ahead, ...array_filter($all[$key]->after ?? [], static fn (int $its): bool => ! self::isThere($its, $states))];
            }
        }

        return [LaidCapital::WAITS, $missing];
    }

    /** @param  array<int, string>  $states */
    private static function isThere(int $key, array $states): bool
    {
        return in_array($states[$key] ?? null, [LaidCapital::FITS, LaidCapital::COUNTED], true);
    }
}
