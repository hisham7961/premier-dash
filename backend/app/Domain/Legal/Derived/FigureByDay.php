<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\BooksLack;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One figure of an entity day by day, from which what any run of its days came to is read off.
 *
 * To find the day a limit was passed, what a year came to has to be known on each day of several years.
 * Read once and added up on the way, every one of those is a subtraction.
 *
 * What cannot be told of a day is kept with the day, so that only the runs it is part of are unknown.
 */
final class FigureByDay
{
    /** Why a run of days is not known, or only known in part: the gaps {@see DerivedFigures} names. */
    public const NOT_READ = 'part_of_the_window_has_not_been_read';

    public const SILENT_MONTH = 'some_months_have_no_entry_in_its_own_books';

    public const NOT_KNOWN_COMPLETE = 'its_own_books_are_not_known_to_be_complete';

    public const NO_RATE = 'the_figures_could_not_be_stated_in_one_currency';

    public const UNTAXED = 'no_document_of_this_side_carries_a_tax';

    /** @var array<string, array{0: BigDecimal, 1: BigDecimal}> what is certain of a day and the most it can be */
    private array $amounts = [];

    /** @var array<string, true> the days an amount of which could not be stated */
    private array $untold = [];

    /** @var array<string, true> the months, as `2026-03`, that may hold more than anybody recorded */
    private array $silent = [];

    /** @var array<string, true> the months with something in them that nothing on record says is all */
    private array $unverified = [];

    /** @var array{0: array<string, true>, 1: array<string, true>}|null the days with something taxed, and those with any trade */
    private ?array $taxed = null;

    /** @var list<BooksLack> what the books do not hold of some of these days */
    private array $lacks = [];

    private ?string $because = null;

    /** @var array<string, int>|null the place of each day in the sums */
    private ?array $at = null;

    /** @var list<array{0: BigDecimal, 1: BigDecimal, 2: int, 3: int, 4: int, 5: int, 6: int}> what all the days before one came to */
    private array $before = [];

    /**
     * @param  string  $unit  what it is counted in, as a rule writes it
     * @param  string|null  $begins  the day the business was formed, before which it traded nothing
     * @param  string|null  $heldFrom  the first day the books are held for, or null where they are held whole
     */
    public function __construct(
        private readonly CarbonImmutable $from,
        private readonly CarbonImmutable $to,
        public readonly string $unit,
        private readonly ?string $begins = null,
        private readonly ?string $heldFrom = null,
    ) {}

    /** @param  string|null  $because  why there may be more, where the two differ */
    public function say(string $day, BigDecimal $least, BigDecimal $most, ?string $because = null): void
    {
        [$had, $hadMost] = $this->amounts[$day] ?? [BigDecimal::zero(), BigDecimal::zero()];
        $this->amounts[$day] = [$had->plus($least), $hadMost->plus($most)];
        $this->because ??= $because;
        $this->at = null;
    }

    public function cannotSay(string $day): void
    {
        $this->untold[$day] = true;
        $this->at = null;
    }

    /** @param  list<string>  $months  as `2026-03`: nobody recorded anything of them, nor that there was nothing */
    public function nobodySpokeOf(array $months): void
    {
        $this->silent = array_fill_keys($months, true);
        $this->at = null;
    }

    /** @param  list<string>  $months  as `2026-03`: something is recorded of them, and no paper and nobody says that it is all */
    public function mayHoldMore(array $months): void
    {
        $this->unverified = array_fill_keys($months, true);
        $this->at = null;
    }

    /**
     * What the books do not hold of some of these days: a run with one of them is that much or more, or
     * where something may have been taken away as well, not known.
     *
     * @param  list<BooksLack>  $lacks
     */
    public function lacking(array $lacks): self
    {
        $this->lacks = $lacks;

        return $this;
    }

    /**
     * That it counts only what carries a tax. Days on which there was trade and none of it was taxed say
     * nothing about how much of it could be.
     *
     * @param  list<string>  $taxed
     * @param  list<string>  $traded
     */
    public function countsWhatIsTaxed(array $taxed, array $traded): void
    {
        $this->taxed = [array_fill_keys($taxed, true), array_fill_keys($traded, true)];
        $this->at = null;
    }

    /**
     * What is certain of these days, the most they can have come to, and why the two are apart or neither
     * can be told. The most is null where nobody can say how much more there may be.
     *
     * @return array{0: BigDecimal|null, 1: BigDecimal|null, 2: string|null}
     */
    public function between(string $from, string $to): array
    {
        $from = max($from, (string) $this->begins);

        if ($from > $to) {
            return [BigDecimal::zero(), BigDecimal::zero(), null];
        }

        if ($this->heldFrom !== null && $from < $this->heldFrom) {
            return [null, null, self::NOT_READ];
        }

        $at = $this->at ??= $this->addUp();
        $then = $this->before[$at[max($from, $this->from->toDateString())] ?? 0];
        $now = $this->before[($at[$to] ?? count($at) - 1) + 1];

        if ($now[2] > $then[2]) {
            return [null, null, self::NO_RATE];
        }

        if ($this->taxed !== null && $now[4] === $then[4] && $now[5] > $then[5]) {
            return [null, null, self::UNTAXED];
        }

        $least = $now[0]->minus($then[0]);
        $lacks = array_filter($this->lacks, static fn (BooksLack $one): bool => $one->from <= $to && $one->to >= $from);
        $unknown = array_find($lacks, static fn (BooksLack $one): bool => $one->isUnknown);

        if ($unknown !== null) {
            return [null, null, $unknown->code];
        }

        if ($lacks !== []) {
            return [$least, null, reset($lacks)->code];
        }

        if ($now[3] > $then[3]) {
            return [$least, null, self::SILENT_MONTH];
        }

        if ($now[6] > $then[6]) {
            return [$least, null, self::NOT_KNOWN_COMPLETE];
        }

        $most = $now[1]->minus($then[1]);

        return [$least, $most, $least->isEqualTo($most) ? null : $this->because];
    }

    /** @return array<string, int> */
    private function addUp(): array
    {
        $at = [];
        $sum = [BigDecimal::zero(), BigDecimal::zero(), 0, 0, 0, 0, 0];
        $this->before = [$sum];

        for ($day = $this->from; $day->lessThanOrEqualTo($this->to); $day = $day->addDay()) {
            $on = $day->toDateString();
            [$least, $most] = $this->amounts[$on] ?? [null, null];
            $sum = [
                $least === null ? $sum[0] : $sum[0]->plus($least),
                $most === null ? $sum[1] : $sum[1]->plus($most),
                $sum[2] + (isset($this->untold[$on]) ? 1 : 0),
                $sum[3] + (isset($this->silent[substr($on, 0, 7)]) ? 1 : 0),
                $sum[4] + (isset($this->taxed[0][$on]) ? 1 : 0),
                $sum[5] + (isset($this->taxed[1][$on]) ? 1 : 0),
                $sum[6] + (isset($this->unverified[substr($on, 0, 7)]) ? 1 : 0),
            ];
            $at[$on] = count($at);
            $this->before[] = $sum;
        }

        return $at;
    }
}
