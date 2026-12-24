<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Books\Completeness;
use App\Domain\Legal\Books\MonthStanding;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use Carbon\CarbonImmutable;

/**
 * What a company's own entries say of a span of days, and which of its months they say nothing of.
 *
 * A month with an entry was kept, and a month somebody said was quiet had nothing in it. Any other
 * month is unknown, and what the entries come to is then a part of the whole.
 */
final readonly class EntriesRead
{
    /**
     * @param  Metric  $income  what income accounts came to, credit less debit
     * @param  Metric  $expenses  what expense accounts came to, debit less credit
     * @param  int  $months  the months of the span on which there was a company
     * @param  list<string>  $without  those nobody said anything about, as `2026-03`
     * @param  list<string>  $quiet  those somebody said had nothing to book
     * @param  list<MonthStanding>  $standings  how far each month is known to be complete
     */
    public function __construct(
        public string $from,
        public string $to,
        public ?string $currency,
        public Metric $income,
        public Metric $expenses,
        public int $lines,
        public ?string $firstOn,
        public ?string $lastOn,
        public int $months,
        public array $without,
        public array $quiet,
        public array $standings = [],
    ) {}

    /** How far these days are known to be all there, as the least sure of their months is. */
    public function state(): string
    {
        return Completeness::together($this->standings);
    }

    /** Whether somebody has said yes to every one of these months. Only then is a result of them final. */
    public function isApproved(): bool
    {
        return $this->state() === MonthStanding::APPROVED;
    }

    /** Whether what the books hold is what the papers say, with or without somebody's yes. */
    public function isVerified(): bool
    {
        return in_array($this->state(), [MonthStanding::RECONCILED, MonthStanding::APPROVED], true);
    }

    /** Whether something is known by name to be missing from them, and not only on its way. */
    public function isKnownToBeShort(): bool
    {
        foreach ($this->standings as $month) {
            if (array_intersect(array_column($month->reasons, 'code'), ['expected_missing', 'balance_differs', 'gap_open']) !== []) {
                return true;
            }
        }

        return false;
    }

    /** What stands in the way of reading them as the last word. */
    public function saidOfTheState(string $locale): string
    {
        return (string) __('legal_books.completeness.said.'.$this->state(), [], $locale);
    }

    /**
     * Whether every month has an entry or somebody's word that there was none. That something is there says
     * nothing of whether it is all: {@see self::state()} does.
     */
    public function hasSomethingInEveryMonth(): bool
    {
        return $this->without === [];
    }

    /** Whether it ended before there was a company, with nothing booked for one either. */
    public function isBeforeTheCompany(): bool
    {
        return $this->months === 0 && $this->lines === 0;
    }

    /** Whether there is anything to add up: an entry, or somebody's word that there was nothing. */
    public function saysAnything(): bool
    {
        return $this->lines > 0 || $this->hasSomethingInEveryMonth();
    }

    /**
     * Their income, as the figure a limit is measured on. An entry says it is income and not which of
     * it is a sale, so all of it counts and the figure says so. It names the months it is short of too, and
     * where it is short of all of them there is none.
     */
    public function turnover(): Metric
    {
        // Nought is what somebody's word or an entry says, and never what nobody spoke of.
        if (! $this->saysAnything()) {
            return $this->whyNotWhole();
        }

        $money = $this->income->money();

        if ($money === null) {
            return $this->income;
        }

        $basis = fn (string $locale): string => implode(' ', [
            $this->saidOfThem($locale), self::one('all_income_counts', $locale), ...($this->hasSomethingInEveryMonth() ? [] : [$this->saidOfTheRest($locale)]), ...($this->isVerified() ? [] : [$this->saidOfTheState($locale)]),
        ]);

        return Metric::estimated($money, $basis('en'), $this->meta(), $basis('ar'));
    }

    /** Income less expenses. A month that is missing could add to it or take from it, so it needs them all. */
    public function profit(): Metric
    {
        [$income, $expenses] = [$this->income->money(), $this->expenses->money()];

        return $this->whyNoResult() ?? match (true) {
            $income === null => $this->income,
            $expenses === null => $this->expenses,
            default => $this->result($income->minus($expenses)),
        };
    }

    /** A result of these days: the last word where somebody has said that they are complete, and an estimate until then. */
    public function result(Money $amount): Metric
    {
        return $this->isApproved() ? Metric::ok($amount, $this->meta())
            : Metric::estimated($amount, $this->saidOfThem('en').' '.$this->saidOfTheState('en'), $this->meta(), $this->saidOfThem('ar').' '.$this->saidOfTheState('ar'));
    }

    /**
     * What was entered in one currency, as far as it goes: the last word once every month is approved, and
     * until then an estimate that says which months are missing and how far the rest is known to be complete.
     */
    public function asEntered(Money $amount): Metric
    {
        $basis = fn (string $locale): string => implode(' ', [
            ...($this->hasSomethingInEveryMonth() ? [] : [$this->saidOfTheRest($locale)]), $this->saidOfTheState($locale),
        ]);

        return $this->isApproved() ? Metric::ok($amount, $this->meta()) : Metric::estimated($amount, $basis('en'), $this->meta(), $basis('ar'));
    }

    /**
     * Why these days have no profit or loss to state, or null where they have one. Days before there was
     * a company have none, which is not one of nought.
     */
    public function whyNoResult(): ?Metric
    {
        return match (true) {
            $this->isBeforeTheCompany() => Metric::missing(Unavailable::MONTHS_WITHOUT_ENTRIES, $this->saidOfThem('en'), $this->saidOfThem('ar'), $this->meta()),
            ! $this->hasSomethingInEveryMonth() => $this->whyNotWhole(),
            $this->isKnownToBeShort() => Metric::missing(
                Unavailable::DATA_NOT_AVAILABLE,
                (string) __('legal_books.completeness.no_result', [], 'en'), (string) __('legal_books.completeness.no_result', [], 'ar'), $this->meta(),
            ),
            default => null,
        };
    }

    /** The answer to a figure that needs every month, where some of them are missing. */
    public function whyNotWhole(): Metric
    {
        return Metric::missing(Unavailable::MONTHS_WITHOUT_ENTRIES, $this->saidOfTheRest('en'), $this->saidOfTheRest('ar'), $this->meta());
    }

    /** Where the figure comes from and the days its entries are from. */
    public function saidOfThem(string $locale): string
    {
        return $this->firstOn === null || $this->lastOn === null
            ? self::one($this->isBeforeTheCompany() ? 'before_the_company' : 'nothing_was_booked', $locale, ['period' => PeriodName::between($this->from, $this->to, $locale, true)])
            : self::one('from_entries', $locale, ['days' => PeriodName::between($this->firstOn, $this->lastOn, $locale, true)]);
    }

    /** Which months nothing is known of, by name where they are few. */
    public function saidOfTheRest(string $locale): string
    {
        $missing = count($this->without);

        if ($missing > 3) {
            return self::one('nothing_of_many', $locale, [
                'count' => (string) $missing, 'of' => (string) $this->months, 'first' => self::month($this->without[0], $locale),
            ]);
        }

        $names = array_map(static fn (string $month): string => self::month($month, $locale), $this->without);
        $last = array_pop($names);

        return self::one('nothing_of', $locale, [
            'months' => $names === [] ? (string) $last : implode($locale === 'ar' ? '، ' : ', ', $names).($locale === 'ar' ? ' و' : ' and ').$last,
        ]);
    }

    /**
     * What travels with every figure made of them.
     *
     * @return array{own_books: array<string, mixed>}
     */
    public function meta(): array
    {
        return ['own_books' => [
            'from' => $this->from, 'to' => $this->to, 'first_on' => $this->firstOn, 'last_on' => $this->lastOn,
            'lines' => $this->lines, 'months' => $this->months, 'months_without' => $this->without, 'months_quiet' => $this->quiet,
            'completeness' => $this->state(),
        ]];
    }

    private static function month(string $month, string $locale): string
    {
        return PeriodName::between($month.'-01', CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(), $locale, true);
    }

    /** @param  array<string, string>  $with */
    private static function one(string $key, string $locale, array $with = []): string
    {
        return (string) __('legal_books.figures.'.$key, $with, $locale);
    }
}
