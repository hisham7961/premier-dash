<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Comparable;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Lays two stated prices on one basis: one currency by the rate of the day each was stated on, one quantity,
 * one period, the same terms and the same market. Where one of these cannot be made the same, there is no
 * comparison and it says which.
 */
final readonly class ComparablePrices
{
    /** Two prices further apart in time are of two seasons. */
    public const MOST_DAYS_APART = 92;

    /** Up to here they are of about the same time, and beyond it is said. */
    private const SAME_TIME = 31;

    private const MONTHS = ['month' => 1, 'quarter' => 3, 'year' => 12];

    /** How many times the middle of the others a price has to be, up or down, to be left out. */
    private const FAR_OFF = 3;

    public function __construct(private ?CurrencyConverter $converter = null) {}

    /**
     * The two stand in the currency that is asked for, or in their own where both have the same one and no rate
     * leads from it.
     *
     * @param  bool  $isTheSamePack  a number on both says they are one and the same article
     * @param  int|null  $companyId  whose books hold the rates
     */
    public function between(StatedPrice $ours, StatedPrice $theirs, string $currency, ?int $companyId, bool $isTheSamePack = false): PricePair
    {
        [$why, $limits] = $this->terms($ours, $theirs);
        [$basis, $forOurs, $forTheirs, $unlike] = self::quantity($ours, $theirs, $isTheSamePack);
        $why = [...$why, ...$unlike];
        // What sending costs is added on the side that asks for it, where the other has it in its price.
        $withSending = $ours->shipping !== $theirs->shipping && $ours->shipping !== 'unknown' && $theirs->shipping !== 'unknown';
        $in = fn (string $currency): array => [$this->worth($ours, $currency, $companyId, $withSending), $this->worth($theirs, $currency, $companyId, $withSending)];
        [$here, $there] = $in($currency);

        if (($here === null || $there === null) && $ours->amount->currency === $theirs->amount->currency) {
            // Both are stated in one currency, and beside one another they need no rate.
            [$here, $there] = $in($ours->amount->currency);
        }

        if ($here === null || $there === null) {
            $why[] = 'no_rate';
        } elseif ($why === []) {
            [$here, $there] = [self::share($here, $forOurs), self::share($there, $forTheirs)];

            if (! $here->isPositive()) {
                $why[] = 'our_price_is_nought';
            }
        }

        return $why !== []
            ? new PricePair(why: array_values(array_unique($why)), limits: $limits)
            : new PricePair($basis, $here, $there, self::percent($here, $there), [], $limits);
    }

    /** What one price comes to on the basis of its own quantity, or null where no rate was known on its day. */
    public function onItsOwn(StatedPrice $price, string $currency, ?int $companyId): ?Money
    {
        $worth = $this->worth($price, $currency, $companyId);

        return $worth === null ? null : self::share($worth, self::quantity($price, $price, false)[1]);
    }

    /**
     * The middle, lowest and highest of several prices on one basis, without those that stand far off.
     *
     * @param  array<int|string, Money>  $prices
     * @return array{middle: ?Money, low: ?Money, high: ?Money, counted: int, far_off: list<int|string>}
     */
    public static function among(array $prices): array
    {
        $far = [];

        // With two there is no telling which of them is the odd one.
        foreach (count($prices) < 4 ? [] : $prices as $key => $price) {
            $middle = self::middle(array_diff_key($prices, [$key => true]));

            if ($price->compareTo($middle->multipliedBy(self::FAR_OFF)) > 0 || $price->multipliedBy(self::FAR_OFF)->compareTo($middle) < 0) {
                $far[] = $key;
            }
        }

        $counted = array_diff_key($prices, array_flip($far));
        uasort($counted, static fn (Money $a, Money $b): int => $a->compareTo($b));

        return [
            'middle' => $counted === [] ? null : self::middle($counted), 'low' => reset($counted) ?: null, 'high' => end($counted) ?: null,
            'counted' => count($counted), 'far_off' => $far,
        ];
    }

    /** How far the second stands from the first, in percent with one place. */
    public static function percent(Money $from, Money $to): ?string
    {
        return $from->isZero() ? null : (string) $to->minus($from)->amount->multipliedBy(100)->dividedBy($from->amount, 1, RoundingMode::HalfUp);
    }

    /** @return array{list<string>, list<string>} what prevents it, and what weakens it */
    private function terms(StatedPrice $ours, StatedPrice $theirs): array
    {
        $why = $limits = [];
        $apart = (int) CarbonImmutable::parse($ours->on)->diffInDays(CarbonImmutable::parse($theirs->on), true);

        if (! $ours->isSure || ! $theirs->isSure) {
            $why[] = 'price_in_doubt';
        }

        if ($ours->place !== null && $theirs->place !== null) {
            $ours->place === $theirs->place || $why[] = 'markets_differ';
        } else {
            $limits[] = 'place_not_stated';
        }

        if ($ours->tax === 'unknown' || $theirs->tax === 'unknown') {
            $limits[] = 'tax_not_stated';
        } elseif ($ours->tax !== $theirs->tax) {
            // The rate of a tax is law and not guessed here.
            $why[] = 'tax_differs';
        }

        if ($ours->shipping === 'unknown' || $theirs->shipping === 'unknown') {
            $limits[] = 'shipping_not_stated';
        } elseif ($ours->shipping !== $theirs->shipping && ($ours->shipping === 'extra' ? $ours : $theirs)->shippingAmount === null) {
            $why[] = 'shipping_differs';
        }

        if ($apart > self::MOST_DAYS_APART) {
            $why[] = 'too_far_apart_in_time';
        } elseif ($apart > self::SAME_TIME) {
            $limits[] = 'some_time_apart';
        }

        return [$why, $limits];
    }

    /**
     * What each price has to be multiplied with and divided by to stand on one basis.
     *
     * @return array{string, array{string, BigDecimal}, array{string, BigDecimal}, list<string>}
     */
    private static function quantity(StatedPrice $ours, StatedPrice $theirs, bool $isTheSamePack): array
    {
        $one = ['1', BigDecimal::one()];
        [$here, $there] = [$ours->measure, $theirs->measure];

        if ($ours->period !== null || $theirs->period !== null) {
            [$over, $forOurs, $forTheirs, $why] = self::period($ours->period, $theirs->period);

            // Five of them a month and fifty of them a month are two prices, as five and fifty pieces are.
            return match (true) {
                $here === null && $there === null => [$over, $forOurs, $forTheirs, $why],
                $here === null || $there === null => [$over, $one, $one, [...$why, 'size_not_stated']],
                $here->kind !== $there->kind => [$over, $one, $one, [...$why, 'units_differ']],
                default => [$here->basis()[0].'.'.$over, [$here->basis()[1], $here->whole()->multipliedBy($forOurs[1])], [$there->basis()[1], $there->whole()->multipliedBy($forTheirs[1])], $why],
            };
        }

        return match (true) {
            $here !== null && $there !== null && $here->kind !== $there->kind => ['per_pack', $one, $one, ['units_differ']],
            $here !== null && $there !== null => [$here->basis()[0], [$here->basis()[1], $here->whole()], [$there->basis()[1], $there->whole()], []],
            $isTheSamePack => ['per_pack', $one, $one, []],
            default => ['per_pack', $one, $one, ['size_not_stated']],
        };
    }

    /** @return array{string, array{string, BigDecimal}, array{string, BigDecimal}, list<string>} */
    private static function period(?string $ours, ?string $theirs): array
    {
        $one = ['1', BigDecimal::one()];

        return match (true) {
            $ours === null || $theirs === null => ['per_month', $one, $one, ['period_not_stated']],
            isset(self::MONTHS[$ours], self::MONTHS[$theirs]) => ['per_month', ['1', BigDecimal::of(self::MONTHS[$ours])], ['1', BigDecimal::of(self::MONTHS[$theirs])], []],
            $ours === $theirs => ['per_'.$ours, $one, $one, []],
            default => ['per_month', $one, $one, ['periods_differ']],
        };
    }

    private function worth(StatedPrice $price, string $currency, ?int $companyId, bool $withSending = false): ?Money
    {
        $asked = $withSending && $price->shipping === 'extra' && $price->shippingAmount !== null ? $price->amount->plus($price->shippingAmount) : $price->amount;

        try {
            return ($this->converter ?? CurrencyConverter::make())->convertAtOneTable($asked, $currency, CarbonImmutable::parse($price->on), $companyId);
        } catch (MissingExchangeRateException) {
            return null;
        }
    }

    /** @param  array{string, BigDecimal}  $for */
    private static function share(Money $price, array $for): Money
    {
        return $price->multipliedBy($for[0])->dividedBy($for[1]);
    }

    /** @param  array<int|string, Money>  $prices  at least one */
    private static function middle(array $prices): Money
    {
        $prices = array_values($prices);
        usort($prices, static fn (Money $a, Money $b): int => $a->compareTo($b));
        $half = intdiv(count($prices), 2);

        return count($prices) % 2 === 1 ? $prices[$half] : $prices[$half - 1]->plus($prices[$half])->dividedBy(2);
    }
}
