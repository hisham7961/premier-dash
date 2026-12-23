<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * An entity's own year, from the day it says its year opens, and never from January by default.
 *
 * A year is twelve months unless something on record makes it otherwise. Three things do: the first
 * period was fixed shorter or longer when the company was formed, the company did not exist when the
 * year would have opened, or it moved its year end and the old year stops where the new one starts.
 * Each such period says which. The day somebody began recording the year is not one of them: a
 * company did not start a year because a form was filled in.
 *
 * Where nobody has recorded when the year opens there is no period, and the caller is told that.
 */
final readonly class FiscalCalendar
{
    public const YEAR = 'year';

    public const QUARTER = 'quarter';

    public const MONTH = 'month';

    public const GRAINS = [self::MONTH, self::QUARTER, self::YEAR];

    /** A length a law may ask a return for. No company says it reports by the half year, so it is not a grain. */
    public const HALF_YEAR = 'half_year';

    /** The first period, whose bounds somebody recorded. */
    public const FIRST_PERIOD = 'first_period_as_recorded';

    /** The company was formed after the year would have opened. */
    public const FORMED_DURING = 'formed_during_it';

    /** The company moved its year end. */
    public const YEAR_END_MOVED = 'year_end_moved';

    /** More periods than anybody reads at once, which is a mistake in the dates and not a question. */
    private const MOST = 400;

    /** @param  Collection<int, LegalEntityFact>  $facts  earliest first */
    private function __construct(private Collection $facts, private ?string $formedOn) {}

    public static function of(LegalEntity $entity): self
    {
        return new self(
            LegalEntityFact::query()
                ->where('legal_entity_id', $entity->id)
                ->ofKind(LegalFactKey::FISCAL_PERIOD)
                ->authoritative()
                ->whereNull('withdrawn_at')
                ->whereNotNull('effective_from')
                ->orderBy('effective_from')->orderBy('id')
                ->get()
                ->filter(static fn (LegalEntityFact $fact): bool => self::opening($fact) !== null)
                ->values(),
            $entity->formation_date?->toDateString(),
        );
    }

    /** The financial year a day falls in, or null where nobody has said when the year opened then. */
    public function yearOf(CarbonImmutable|string $day): ?FiscalPeriod
    {
        $day = self::day($day);
        $fact = $this->inForceOn($day);

        if ($fact === null || ($this->formedOn !== null && $day->toDateString() < $this->formedOn)) {
            return null;
        }

        return $this->firstPeriod($fact, $day) ?? $this->ordinaryYear($fact, $day);
    }

    /** The period of one length a day falls in. */
    public function periodOf(CarbonImmutable|string $day, string $grain): ?FiscalPeriod
    {
        $year = $this->yearOf($day);

        return $year === null || $grain === self::YEAR
            ? $year
            : collect($this->within($year, $grain))->first(static fn (FiscalPeriod $period): bool => $period->contains($day));
    }

    /**
     * Every period of one length that touches these dates, earliest first.
     *
     * @return list<FiscalPeriod>
     */
    public function between(CarbonImmutable|string $from, CarbonImmutable|string $to, string $grain = self::YEAR): array
    {
        $day = self::day($from);
        $last = self::day($to);
        $periods = [];

        while ($day <= $last && count($periods) < self::MOST) {
            $year = $this->yearOf($day);

            if ($year === null) {
                // Nobody has said for this day. The next day anybody has is where to go on from.
                $next = $this->facts->first(static fn (LegalEntityFact $fact): bool => $fact->effective_from->toDateString() > $day->toDateString());
                $formed = $this->formedOn !== null && $this->formedOn > $day->toDateString() ? $this->formedOn : null;
                $on = collect([$next?->effective_from->toDateString(), $formed])->filter()->min();

                if ($on === null) {
                    break;
                }

                $day = self::day($on);

                continue;
            }

            foreach ($grain === self::YEAR ? [$year] : $this->within($year, $grain) as $period) {
                if ($period->to >= self::day($from) && $period->from <= $last) {
                    $periods[] = $period;
                }
            }

            $day = $year->to->addDay();
        }

        return $periods;
    }

    /**
     * The bounds of a period somebody names, or null where the calendar holds none of that name.
     *
     * A name says the year its own year opened in, so only that year and the one after need looking
     * at. A first period of eighteen months reaches into the second.
     */
    public function named(string $name): ?FiscalPeriod
    {
        if (preg_match('/^FY(\d{4})(?:-(Q[1-4]|H[12]|M(?:0[1-9]|1[0-2])|to-\d{4}-\d{2}-\d{2}))?$/D', $name, $parts) !== 1) {
            return null;
        }

        $grain = match (($parts[2] ?? '')[0] ?? '') {
            'Q' => self::QUARTER,
            'H' => self::HALF_YEAR,
            'M' => self::MONTH,
            default => self::YEAR,
        };

        return collect($this->between($parts[1].'-01-01', ((int) $parts[1] + 1).'-12-31', $grain))
            ->first(static fn (FiscalPeriod $period): bool => $period->name === $name);
    }

    /** How long the entity says its reporting periods are, or null where it has not. */
    public function reportingGrain(CarbonImmutable|string $day): ?string
    {
        $grain = $this->inForceOn(self::day($day))?->value['grain'] ?? null;

        return in_array($grain, self::GRAINS, true) ? $grain : null;
    }

    public function isKnown(CarbonImmutable|string $day): bool
    {
        return $this->inForceOn(self::day($day)) !== null;
    }

    private function inForceOn(CarbonImmutable $day): ?LegalEntityFact
    {
        $on = $day->toDateString();

        return $this->facts->last(static fn (LegalEntityFact $fact): bool => $fact->effective_from->toDateString() <= $on
            && ($fact->effective_to === null || $fact->effective_to->toDateString() >= $on));
    }

    /** The first period, on a day inside the bounds somebody gave it. */
    private function firstPeriod(LegalEntityFact $fact, CarbonImmutable $day): ?FiscalPeriod
    {
        $from = $fact->value['first_from'] ?? null;
        $to = $fact->value['first_to'] ?? null;

        if (! is_string($to) || (! is_string($from) && $this->formedOn === null)) {
            return null;
        }

        $first = self::day(is_string($from) ? $from : (string) $this->formedOn);
        $last = self::day($to);

        return $day < $first || $day > $last ? null : self::year($first, $last, self::FIRST_PERIOD);
    }

    private function ordinaryYear(LegalEntityFact $fact, CarbonImmutable $day): FiscalPeriod
    {
        $opens = self::opensBefore($fact, $day);
        $closes = self::opening($fact, $opens->year + 1)->subDay();
        $because = null;

        // The year does not reach back over a first period that somebody gave its own bounds.
        $firstEnds = $fact->value['first_to'] ?? null;

        if (is_string($firstEnds) && $firstEnds >= $opens->toDateString() && $firstEnds < $day->toDateString()) {
            $opens = self::day($firstEnds)->addDay();
            $because = self::FIRST_PERIOD;
        }

        if ($this->formedOn !== null && $this->formedOn > $opens->toDateString()) {
            $opens = self::day($this->formedOn);
            $because = self::FORMED_DURING;
        }

        $before = $this->facts->last(static fn (LegalEntityFact $other): bool => $other->effective_from->lessThan($fact->effective_from));

        // Only where an earlier year end is on record. A first entry dated the day it was typed says
        // nothing about when the year opened.
        if ($before !== null && self::movedTheYear($before, $fact) && $fact->effective_from->toDateString() > $opens->toDateString()) {
            $opens = self::day($fact->effective_from->toDateString());
            $because = self::YEAR_END_MOVED;
        }

        $after = $this->facts->first(static fn (LegalEntityFact $other): bool => $other->effective_from->greaterThan($fact->effective_from));

        if ($after !== null && self::movedTheYear($fact, $after) && $after->effective_from->toDateString() <= $closes->toDateString()) {
            $closes = self::day($after->effective_from->toDateString())->subDay();
            $because = self::YEAR_END_MOVED;
        }

        return self::year($opens, $closes, $because);
    }

    /**
     * A year cut into halves, quarters or months, on the grid its own opening day sets.
     *
     * A short year keeps the names its months would have had, so the third quarter is the third
     * quarter whether or not the company existed for the first two.
     *
     * @return list<FiscalPeriod>
     */
    private function within(FiscalPeriod $year, string $grain): array
    {
        $fact = $this->inForceOn($year->to);

        if ($fact === null) {
            return [];
        }

        [$months, $called] = match ($grain) {
            self::HALF_YEAR => [6, '-H%d'],
            self::QUARTER => [3, '-Q%d'],
            default => [1, '-M%02d'],
        };
        $opens = self::opensBefore($fact, $year->from);
        $periods = [];

        while ($opens <= $year->to) {
            for ($n = 0; $n < 12 / $months; $n++) {
                $from = self::after($fact, $opens, $n * $months);
                $to = self::after($fact, $opens, ($n + 1) * $months)->subDay();

                if ($to < $year->from || $from > $year->to) {
                    continue;
                }

                $periods[] = new FiscalPeriod(
                    'FY'.$opens->format('Y').sprintf($called, $n + 1),
                    $grain,
                    $from < $year->from ? $year->from : $from,
                    $to > $year->to ? $year->to : $to,
                    $from < $year->from || $to > $year->to ? $year->because : null,
                );
            }

            $opens = self::opening($fact, $opens->year + 1);
        }

        return $periods;
    }

    /** A year of twelve months is called by the year it opens in. One that is not also says where it ends. */
    private static function year(CarbonImmutable $from, CarbonImmutable $to, ?string $because): FiscalPeriod
    {
        $whole = $from->addYear()->subDay()->toDateString() === $to->toDateString();

        return new FiscalPeriod(
            'FY'.$from->format('Y').($whole ? '' : '-to-'.$to->toDateString()),
            self::YEAR,
            $from,
            $to,
            $whole ? null : $because,
        );
    }

    /** The last opening day on or before this one. */
    private static function opensBefore(LegalEntityFact $fact, CarbonImmutable $day): CarbonImmutable
    {
        $thisYear = self::opening($fact, $day->year);

        return $day < $thisYear ? self::opening($fact, $day->year - 1) : $thisYear;
    }

    /** So many months after an opening day, on the day of the month the year opens on. */
    private static function after(LegalEntityFact $fact, CarbonImmutable $opens, int $months): CarbonImmutable
    {
        $month = $opens->startOfMonth()->addMonths($months);

        return $month->setDay(min((int) $fact->value['start_day'], $month->daysInMonth));
    }

    /**
     * The day the year opens in a calendar year, or null where the fact does not hold a day.
     *
     * A year said to open on the 31st opens on the last day of a shorter month.
     */
    private static function opening(LegalEntityFact $fact, int $year = 2000): ?CarbonImmutable
    {
        $month = self::whole($fact->value['start_month'] ?? null, 12);
        $day = self::whole($fact->value['start_day'] ?? null, 31);

        if ($month === null || $day === null) {
            return null;
        }

        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0);

        return $first->setDay(min($day, $first->daysInMonth));
    }

    private static function movedTheYear(LegalEntityFact $one, LegalEntityFact $other): bool
    {
        return self::opening($one)?->format('m-d') !== self::opening($other)?->format('m-d');
    }

    private static function whole(mixed $given, int $most): ?int
    {
        $read = is_int($given) || (is_string($given) && preg_match('/^\d{1,2}$/D', trim($given)) === 1) ? (int) $given : 0;

        return $read >= 1 && $read <= $most ? $read : null;
    }

    private static function day(CarbonImmutable|string $day): CarbonImmutable
    {
        return CarbonImmutable::parse(is_string($day) ? $day : $day->toDateString())->startOfDay();
    }
}
