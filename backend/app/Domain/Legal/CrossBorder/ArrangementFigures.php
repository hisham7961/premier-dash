<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Models\IntercompanyAllocationShare;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyArrangementEntry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What an agreement comes to, worked out from its terms and from what was recorded under it.
 *
 * Estimates, stored nowhere and posted nowhere. Every sum is multiplied out in full and divided
 * once. Where a total is shown in parts, each part is the difference of two rounded running totals,
 * so the parts always add up to the total they are parts of.
 */
final class ArrangementFigures
{
    /**
     * What it came to between two days, or why that cannot be said.
     *
     * Interest on a loan, the charges under a fee or a royalty, the cost that was shared, and the
     * whole of a dividend, which is one event.
     */
    public static function due(IntercompanyArrangement $arrangement, CarbonImmutable $from, CarbonImmutable $to): Metric
    {
        return match ($arrangement->kind) {
            CrossBorderVocabulary::LOAN => self::interest($arrangement, $from, $to)['total'],
            CrossBorderVocabulary::DIVIDEND => Metric::ok(Money::fromDatabase($arrangement->gross_amount, $arrangement->currency_code)),
            default => self::charges($arrangement, $from, $to)['total'],
        };
    }

    /**
     * The payment something may be withheld from: the amount given, or what the agreement came to.
     *
     * Null where there is none. An agreement that cannot be added up has no amount, not an amount of
     * nothing.
     */
    public static function payment(IntercompanyArrangement $arrangement, ?string $given, CarbonImmutable $from, CarbonImmutable $to): ?Money
    {
        $due = $given === null ? self::due($arrangement, $from, $to) : null;
        $amount = $given === null
            ? ($due->isAvailable() ? $due->value : null)
            : Money::of($given, (string) $arrangement->currency_code);

        return $amount instanceof Money && $amount->isPositive() ? $amount : null;
    }

    /**
     * Simple interest on what was outstanding each day, in the stretches the balance held still.
     *
     * A sum bears interest from the day it is drawn and stops on the day it is repaid. What is still
     * owed after the last day of the agreement is said, and no interest is made up for those days:
     * nothing on record says what was agreed for them.
     *
     * @return array{total: Metric, outstanding: Metric, stretches: list<array{from: string, to: string, days: int, balance: Money, interest: Money}>}
     */
    public static function interest(IntercompanyArrangement $loan, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $movements = self::between($loan, null, $to);
        $currency = (string) $loan->currency_code;

        if (! $movements->contains('kind', CrossBorderVocabulary::DRAW)) {
            $nothing = Metric::unavailable(
                Unavailable::NO_ACTIVITY,
                self::said('nothing_was_drawn', 'en'), [], self::said('nothing_was_drawn', 'ar'),
            );

            return ['total' => $nothing, 'outstanding' => $nothing, 'stretches' => []];
        }

        $first = $from->max($loan->effective_from);
        // The day after the last one that bears interest.
        $end = ($loan->effective_to === null ? $to : $to->min($loan->effective_to))->addDay();
        $breaks = $movements->map(static fn (IntercompanyArrangementEntry $one): string => $one->entry_on->toDateString())
            ->filter(static fn (string $day): bool => $day > $first->toDateString() && $day < $end->toDateString())
            ->unique()->sort()->values();

        $days = $first->lessThan($end) ? [$first->toDateString(), ...$breaks, $end->toDateString()] : [];
        [$perYear, $counted] = self::dayCount((string) $loan->day_count);
        $precision = CurrencyPrecision::for($currency);
        $running = BigDecimal::zero();
        $rounded = BigDecimal::zero();
        $stretches = [];

        for ($i = 0; $i < count($days) - 1; $i++) {
            $balance = self::balanceOn($movements, $days[$i]);
            $length = $counted(CarbonImmutable::parse($days[$i]), CarbonImmutable::parse($days[$i + 1]));

            if ($balance->isZero() || $length === 0) {
                continue;
            }

            $running = $running->plus($balance->multipliedBy($length)->multipliedBy((string) $loan->annual_rate_percent));
            $total = $running->dividedBy(100 * $perYear, $precision, RoundingMode::HalfUp);

            $stretches[] = [
                'from' => $days[$i],
                'to' => CarbonImmutable::parse($days[$i + 1])->subDay()->toDateString(),
                'days' => $length,
                'balance' => Money::of($balance, $currency),
                'interest' => Money::of($total->minus($rounded), $currency),
            ];
            $rounded = $total;
        }

        $terms = ['rate' => self::plain((string) $loan->annual_rate_percent)];
        $isLate = $loan->effective_to !== null && $to->toDateString() > $loan->effective_to->toDateString()
            && self::balanceOn($movements, $loan->effective_to->addDay()->toDateString())->isPositive();
        $how = static fn (string $locale): string => self::said('interest_'.$loan->day_count, $locale, $terms)
            .($isLate ? ' '.self::said('still_owed_after_the_last_day', $locale) : '');

        return [
            'total' => Metric::estimated(Money::of($rounded, $currency), $how('en'), [], $how('ar')),
            'outstanding' => Metric::ok(Money::of(self::balanceOn($movements, $to->toDateString()), $currency)),
            'stretches' => $stretches,
        ];
    }

    /**
     * What was charged or shared in a period, entry by entry.
     *
     * @return array{total: Metric, charges: list<array{entry_id: int, on: string, period_from: string|null, period_to: string|null, base: Money|null, charge: Money}>}
     */
    public static function charges(IntercompanyArrangement $arrangement, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $currency = (string) $arrangement->currency_code;
        $total = Money::zero($currency);
        $charges = [];
        $isWorkedOut = false;

        foreach (self::between($arrangement, $from, $to) as $entry) {
            $isBase = $entry->kind === CrossBorderVocabulary::PRICE_BASE;
            $isWorkedOut = $isWorkedOut || $isBase;
            $charge = $isBase ? self::priced($arrangement, $entry) : Money::fromDatabase($entry->amount, $currency)->rounded();
            $total = $total->plus($charge);
            $charges[] = [
                'entry_id' => (int) $entry->id,
                'on' => $entry->entry_on->toDateString(),
                'period_from' => $entry->period_from?->toDateString(),
                'period_to' => $entry->period_to?->toDateString(),
                'base' => $isBase ? Money::fromDatabase($entry->amount, $currency) : null,
                'charge' => $charge,
            ];
        }

        if ($charges === []) {
            return ['total' => Metric::unavailable(
                Unavailable::NO_ACTIVITY,
                self::said('nothing_was_recorded', 'en'), [], self::said('nothing_was_recorded', 'ar'),
            ), 'charges' => []];
        }

        $terms = ['rate' => self::plain((string) $arrangement->price_rate_percent)];
        $how = 'price_'.$arrangement->price_basis;

        return [
            'total' => $isWorkedOut
                ? Metric::estimated($total, self::said($how, 'en', $terms), [], self::said($how, 'ar', $terms))
                : Metric::ok($total),
            'charges' => $charges,
        ];
    }

    /**
     * A pooled cost over the people who share it, down to the last decimal of the currency.
     *
     * @return list<array{share_id: int, party_id: int|null, quantity: string, of: string, percent: string, amount: Money}>
     */
    public static function allocation(IntercompanyArrangementEntry $entry, string $currency): array
    {
        /** @var Collection<int, IntercompanyAllocationShare> $shares */
        $shares = $entry->shares->sortBy('id')->values();
        $all = $shares->reduce(static fn (BigDecimal $sum, IntercompanyAllocationShare $share): BigDecimal => $sum->plus($share->quantity), BigDecimal::zero());

        if ($all->isZero()) {
            return [];
        }

        $precision = CurrencyPrecision::for($currency);
        $cost = BigDecimal::of($entry->amount)->toScale($precision, RoundingMode::HalfUp);
        $counted = BigDecimal::zero();
        $given = BigDecimal::zero();
        $rows = [];

        foreach ($shares as $share) {
            $counted = $counted->plus($share->quantity);
            $upToHere = $cost->multipliedBy($counted)->dividedBy($all, $precision, RoundingMode::HalfUp);
            $rows[] = [
                'share_id' => (int) $share->id,
                'party_id' => $share->related_party_id === null ? null : (int) $share->related_party_id,
                'quantity' => self::plain((string) $share->quantity),
                'of' => self::plain((string) $all),
                'percent' => (string) BigDecimal::of($share->quantity)->multipliedBy(100)->dividedBy($all, 2, RoundingMode::HalfUp),
                'amount' => Money::of($upToHere->minus($given), $currency),
            ];
            $given = $upToHere;
        }

        return $rows;
    }

    /** A percentage of what was recorded, or a cost with a percentage put on top of it. */
    private static function priced(IntercompanyArrangement $arrangement, IntercompanyArrangementEntry $entry): Money
    {
        $currency = (string) $arrangement->currency_code;
        $percent = $arrangement->price_basis === 'cost_plus'
            ? BigDecimal::of($arrangement->price_rate_percent)->plus(100)
            : BigDecimal::of($arrangement->price_rate_percent);

        return Money::of(
            BigDecimal::of($entry->amount)->multipliedBy($percent)->dividedBy(100, CurrencyPrecision::for($currency), RoundingMode::HalfUp),
            $currency,
        );
    }

    /** @return Collection<int, IntercompanyArrangementEntry> in the order they happened */
    private static function between(IntercompanyArrangement $arrangement, ?CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $arrangement->entries
            ->filter(static fn (IntercompanyArrangementEntry $entry): bool => $entry->entry_on->toDateString() <= $to->toDateString()
                && ($from === null || $entry->entry_on->toDateString() >= $from->toDateString()))
            ->sortBy([['entry_on', 'asc'], ['id', 'asc']])->values();
    }

    /** @param  Collection<int, IntercompanyArrangementEntry>  $movements */
    private static function balanceOn(Collection $movements, string $day): BigDecimal
    {
        return $movements
            ->filter(static fn (IntercompanyArrangementEntry $entry): bool => $entry->entry_on->toDateString() <= $day)
            ->reduce(static fn (BigDecimal $balance, IntercompanyArrangementEntry $entry): BigDecimal => $entry->kind === CrossBorderVocabulary::DRAW
                ? $balance->plus($entry->amount) : $balance->minus($entry->amount), BigDecimal::zero());
    }

    /**
     * How long a year is, and how the days between two dates are counted.
     *
     * On the 30/360 footing every month has thirty days, so the thirty-first is the thirtieth.
     *
     * @return array{0: int, 1: callable(CarbonImmutable, CarbonImmutable): int}
     */
    private static function dayCount(string $convention): array
    {
        $actual = static fn (CarbonImmutable $from, CarbonImmutable $to): int => (int) $from->diffInDays($to);
        $number = static fn (CarbonImmutable $day): int => 360 * $day->year + 30 * $day->month + min($day->day, 30);

        return match ($convention) {
            'actual_360' => [360, $actual],
            'thirty_360' => [360, static fn (CarbonImmutable $from, CarbonImmutable $to): int => $number($to) - $number($from)],
            default => [365, $actual],
        };
    }

    private static function plain(string $number): string
    {
        return (string) BigDecimal::of($number === '' ? '0' : $number)->strippedOfTrailingZeros();
    }

    /** @param  array<string, string>  $with */
    private static function said(string $key, string $locale, array $with = []): string
    {
        return (string) __('legal_cross_border.figures.'.$key, $with, $locale);
    }
}
