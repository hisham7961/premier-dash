<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use Carbon\CarbonImmutable;

/**
 * One stretch of history the audit judges as a unit, and the key that makes it unique within a run.
 *
 * ## Why the period is the unit, and not the transaction
 *
 * Because the law is dated by period, not by row. A rate takes effect on a date and the question a
 * reader asks is "what did this quarter owe", so the quarter is what gets an answer, a rule version
 * and a coverage statement. Judging row by row would need the same rule walk per row — a rate rule
 * resolution for every invoice line in six years — and would produce a finding per line that nobody
 * can read. `ObligationPeriod` made the same choice for the same reason, and its key format is
 * deliberately imitated here (`2026-Q4`, `2026-03`, `2026`) so that a reader seeing both recognises
 * them as the same kind of label.
 *
 * ## Whole periods, even where the caller asked for part of one
 *
 * A window of 15 January to 10 March audited monthly yields January, February and March **entire**.
 * Clipping January to its second half would produce a tax figure for a stretch of time no return
 * covers, and the first thing anybody does with a tax figure is copy it onto a return. So the run
 * widens the caller's window to whole periods and says in its reply that it did — which is why
 * {@see self::spanOf()} exists beside the enumeration.
 *
 * ## No fiscal year here
 *
 * `ObligationPeriod` can place a fiscal year because an obligation belongs to one entity whose own
 * `fiscal_period` fact says when its year opens. This enumerates a multi-year sweep and would have
 * to read that fact to place every period in it; where the fact is absent there is no fiscal year
 * to compute and §1 forbids assuming January. Rather than have a frequency that silently fails for
 * most entities, the three offered are the three the calendar can always place, and an entity
 * auditing on its own fiscal year is left for the milestone that reads the fact.
 */
final readonly class AuditPeriod
{
    public const MONTH = 'month';

    public const QUARTER = 'quarter';

    public const YEAR = 'year';

    /** @var list<string> */
    public const FREQUENCIES = [self::MONTH, self::QUARTER, self::YEAR];

    private function __construct(
        public string $key,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    /**
     * The period of this frequency containing a date.
     *
     * @throws \InvalidArgumentException on a frequency this cannot place, which is a programming
     *                                   error rather than a data one: the three are validated at the
     *                                   route and held by a CHECK on the run.
     */
    public static function containing(string $frequency, CarbonImmutable $day): self
    {
        $day = $day->startOfDay();

        return match ($frequency) {
            self::MONTH => new self($day->format('Y-m'), $day->startOfMonth(), $day->endOfMonth()->startOfDay()),
            self::QUARTER => new self(
                $day->format('Y').'-Q'.(string) $day->quarter,
                $day->firstOfQuarter(),
                $day->lastOfQuarter()->startOfDay(),
            ),
            self::YEAR => new self($day->format('Y'), $day->startOfYear(), $day->endOfYear()->startOfDay()),
            default => throw new \InvalidArgumentException('Unknown audit period frequency: '.$frequency),
        };
    }

    /**
     * Every whole period of this frequency that intersects the window, oldest first.
     *
     * Oldest first because the audit walks forward through history and a resumed pass continues
     * where the last one stopped. A reverse sweep would make "how far have we got" a date rather
     * than a count, and a resumed pass would have to know which direction the previous one ran in.
     *
     * @return list<self>
     */
    public static function enumerate(string $frequency, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($to->lessThan($from)) {
            return [];
        }

        $periods = [];
        $cursor = self::containing($frequency, $from);
        $last = self::containing($frequency, $to);

        // Bounded by the key rather than by a date comparison, because the final period's end is
        // beyond `$to` by construction and a `lessThanOrEqualTo($to)` loop would stop one short.
        while (true) {
            $periods[] = $cursor;

            if ($cursor->key === $last->key) {
                break;
            }

            $cursor = self::containing($frequency, $cursor->end->addDay());
        }

        return $periods;
    }

    /**
     * How many whole periods of this frequency a window covers, without building them.
     *
     * Used to refuse an unreasonable sweep before it is written down. Enumerating six hundred years
     * of months to discover there are too many of them is the kind of answer nobody waits for.
     */
    public static function countIn(string $frequency, CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($to->lessThan($from)) {
            return 0;
        }

        $first = self::containing($frequency, $from);
        $last = self::containing($frequency, $to);

        return match ($frequency) {
            self::MONTH => ($last->start->year - $first->start->year) * 12 + ($last->start->month - $first->start->month) + 1,
            self::QUARTER => ($last->start->year - $first->start->year) * 4 + ($last->start->quarter - $first->start->quarter) + 1,
            self::YEAR => $last->start->year - $first->start->year + 1,
            default => 0,
        };
    }

    /**
     * The whole-period window a caller's window widens to, as two dates.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function spanOf(string $frequency, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            self::containing($frequency, $from)->start,
            self::containing($frequency, $to)->end,
        ];
    }

    /**
     * The first date whose law decides anything in this period.
     *
     * A version that takes over later in the period decides the sales from its own start
     * ({@see HistoricalAudit}), so this is where the reading begins and not the one date it is made
     * at.
     */
    public function governingDate(): string
    {
        return $this->start->toDateString();
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'start' => $this->start->toDateString(),
            'end' => $this->end->toDateString(),
        ];
    }
}
