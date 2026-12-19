<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Finds the buckets a measured series does not explain.
 *
 * Built on the **median and the median absolute deviation**, not the mean and the standard
 * deviation. The reason is the whole point of the exercise: one enormous month drags a mean
 * up and inflates a standard deviation, so the very outlier being looked for raises the bar
 * until it no longer clears it. A median barely moves, and a MAD barely widens, so the
 * outlier stays an outlier. This is the Iglewicz–Hoaglin modified z-score, and 3.5 is its
 * conventional threshold.
 *
 * Where the series has a season **and enough history to measure one**, the baseline is the
 * series with its season removed, so a December that is always large is not reported as a
 * surprise every December. "Enough" is two conditions and not one: `SEASON_OBSERVATIONS`
 * observations at each position of the cycle, and — because a count is not a pattern — the
 * observations at each position that carries an offset agreeing about it, which
 * `seasonIsAgreedOn()` tests and explains. A series whose positions disagree with themselves
 * has noise sitting at cycle positions, and removing that "season" reports the ordinary buckets
 * against offsets fitted to the unusual ones.
 *
 * A bucket at nothing is scanned like any other. A day the tills did not ring at all is the
 * one finding nobody would forgive the scan for missing, and the value itself cannot say
 * whether the business was shut or open and idle. What can say it is the rest of the cycle:
 * a position whose own figures are usually nothing — every Friday, every closed hour — records
 * the shape of the week rather than an event, and its zeros are left alone. *Usually* is the
 * whole of it: two quiet days on a weekday the business trades is not a closed weekday, and
 * `repeatedlyNothing()` asks the median of the position rather than counting its zeros for
 * exactly that reason. That is the reading the seasonal baseline above arrives at once it has
 * the observations to arrive at it, and `scan()` takes the same reading from the positions
 * alone below that much history.
 *
 * What this deliberately is not: a cause, a ranking of importance, or an alert. It marks
 * buckets worth opening. Nothing here decides that an unusual month was *bad*, because a
 * month can be unusual for a reason the mirror cannot see.
 */
final class AnomalyDetector
{
    /** The modified z-score beyond which a bucket is reported. */
    public const THRESHOLD = '3.5';

    /** 0.6745 is the 0.75 quantile of the normal distribution, which makes MAD comparable to σ. */
    private const CONSISTENCY = '0.6745';

    /** The equivalent constant when the spread is measured as a mean rather than a median. */
    private const MEAN_CONSISTENCY = '0.7979';

    /** Below this there is no distribution to speak of, and anything would look unusual. */
    public const FLOOR = 8;

    /**
     * Observations at a seasonal position before that position's baseline is trusted.
     *
     * Three, and the reason is the same robustness argument the whole class rests on. A
     * position's baseline is the median of the observations at it, and the median of **two**
     * observations is their mean: a day that collapses pulls its own baseline half-way down to
     * meet itself, and lifts the one partner it shares the position with by exactly as much.
     * So at two cycles the single bucket that most needs reporting is the one the baseline
     * moves towards, and an ordinary bucket beside it is reported instead — against a figure
     * the series never recorded. Three observations is the fewest at which the middle value
     * survives one bad one, which is the only property being asked of it.
     *
     * Below this the season is left in. That is a worse baseline for a genuinely seasonal
     * series, and it is an honest one: the comparison is then against the median of figures
     * the business actually recorded, and `removesSeason()` says which of the two was done so
     * the caller can print it beside the finding.
     *
     * This is a floor and not the whole test. Three observations at a position is a count, and
     * a count is not a season: at exactly three the positional median IS one of its own three
     * observations, so a position whose three disagree hands back the largest of them as a
     * "baseline" and the ordinary bucket beside it becomes the finding. `seasonIsAgreedOn()` is
     * the condition that stops it, and the two are deliberately separate — this one asks how
     * much history there is, that one asks whether it says anything.
     */
    public const SEASON_OBSERVATIONS = 3;

    /**
     * How far a bucket must sit from the median, as a share of it, before the degenerate
     * branch below will report it at all.
     *
     * This floor exists only for the mean-deviation fallback, and only because in that branch
     * the score carries no information about the size of the gap. Where exactly one of n
     * buckets differs, the mean absolute deviation is the gap divided by n, so the score is
     * the consistency constant times n — 9.57 at twelve buckets — whatever the gap is. A
     * thousandth of a dinar and a tripling score identically, and 3.5 cannot tell them apart.
     * A hundredth of the median is the smallest difference this will call an event.
     */
    public const MATERIALITY = '0.01';

    /**
     * @param  string|null  $threshold  Override the default, for a reader who wants more or fewer.
     * @return list<Anomaly>
     */
    public function scan(Series $history, string $grain, ?string $threshold = null): array
    {
        if ($history->count() < self::FLOOR) {
            return [];
        }

        $values = $history->values();
        $buckets = $history->buckets();
        $positions = $this->cyclePositions($buckets, $grain);

        $deseasonalised = $this->deseasonalised($values, $positions);
        $shut = $this->repeatedlyNothing($values, $positions);

        $median = $this->median($deseasonalised);
        $deviations = array_map(
            static fn (BigDecimal $value): BigDecimal => $value->minus($median)->abs(),
            $deseasonalised,
        );
        $spread = $this->median($deviations);
        $constant = self::CONSISTENCY;
        $floor = BigDecimal::zero();
        $basis = Anomaly::MEDIAN_ABSOLUTE_DEVIATION;

        if ($spread->isZero()) {
            // More than half the buckets are identical, which makes the median deviation
            // zero and the score undefined. A series of twelve identical months with one
            // enormous one is exactly this shape, and reporting nothing would be the wrong
            // answer, so the spread is measured as a mean instead — the fallback Iglewicz and
            // Hoaglin give for the case, with its own consistency constant. The score it
            // yields depends only on how many buckets there are, so the materiality floor
            // carries the discrimination the score cannot.
            $spread = ForecastMethod::mean($deviations);
            $constant = self::MEAN_CONSISTENCY;
            $floor = $median->abs()->multipliedBy(self::MATERIALITY);
            // Named on every finding this branch produces. The score it yields depends only on
            // how many buckets there are, so the materiality floor carries the discrimination
            // the score cannot — and the finding says which spread it was divided by, so the
            // caller publishes the share of the baseline in the score's place rather than a
            // figure that reads as a modified Z-score on the median absolute deviation.
            $basis = Anomaly::MEAN_ABSOLUTE_DEVIATION;
        }

        if ($spread->isZero()) {
            // Every bucket identical: there is no scale to measure a surprise against, and
            // dividing by it would make the first flicker an infinite one.
            return [];
        }

        $limit = BigDecimal::of($threshold ?? self::THRESHOLD);
        $out = [];

        foreach ($deseasonalised as $index => $value) {
            // Nothing, at a position of the cycle whose figures are usually nothing. The
            // series has already shown that this is what this Friday, or this closed hour,
            // records, so another one is the shape of the week rather than a collapse to
            // report. A position that usually trades is not covered by this and its zeros are
            // scanned, however many of them there are.
            if ($values[$index]->isZero() && $positions !== null && isset($shut[$positions[$index]])) {
                continue;
            }

            $gap = $value->minus($median);

            if ($gap->abs()->compareTo($floor) < 0) {
                continue;
            }

            $score = BigDecimal::of($constant)
                ->multipliedBy($gap)
                ->dividedBy($spread, ForecastMethod::SCALE, RoundingMode::HalfUp);

            if ($score->abs()->compareTo($limit) < 0) {
                continue;
            }

            // Reported against the measured figure and the baseline the reader can see, not
            // against the deseasonalised intermediate, which is an artefact of the method.
            $expected = $values[$index]->minus($value)->plus($median);

            // Nothing is not a typical figure. Where more than half a period records no trade
            // the median is zero, and every trading bucket then scores against it: the card
            // read "5,000.000 KWD against a typical 0.000 KWD", which is not a comparison with
            // what this business usually takes but the absence of one, dressed as a measurement
            // (FOR-01). The scan says nothing here rather than something untrue, and
            // `hasBaseline()` lets the caller say *why* it said nothing.
            if ($expected->isZero() && ! $values[$index]->isZero()) {
                continue;
            }

            $out[] = new Anomaly(
                bucket: $buckets[$index],
                direction: $score->isPositive() ? Anomaly::HIGH : Anomaly::LOW,
                observed: $values[$index],
                expected: $expected->toScale(4, RoundingMode::HalfUp),
                deviation: $values[$index]->minus($expected)->toScale(4, RoundingMode::HalfUp),
                score: $score->toScale(2, RoundingMode::HalfUp),
                spreadBasis: $basis,
                // Against the baseline this bucket was actually compared with, which is the
                // positional one where a season was removed. Null where that baseline is
                // nothing: a share of nothing is not a quantity, and the branch above has
                // already refused to report against a baseline of nothing anyway.
                shareOfBaseline: $expected->isZero()
                    ? null
                    : $values[$index]->minus($expected)
                        ->multipliedBy(100)
                        ->dividedBy($expected->abs(), 2, RoundingMode::HalfUp),
            );
        }

        return $out;
    }

    /**
     * Is there a typical figure in this series to measure a surprise against at all?
     *
     * Asked separately because "no anomalies" and "no baseline" are different answers and only
     * one of them is reassuring — the same distinction `Unavailable` exists for. A period in
     * which more than half the buckets record nothing has a median of nothing, and with no
     * season to remove, every bucket's expected figure is that median: the scan can only
     * compare what the business took against nothing at all. It returns no findings in that
     * case, and a caller that cannot tell this from a quiet period would print "nothing
     * unusual happened" over a period it never managed to examine.
     *
     * Computed from the same deseasonalising step `scan()` uses, so the two cannot drift: a
     * baseline exists exactly when at least one bucket would be reported against a figure
     * other than nothing.
     */
    public function hasBaseline(Series $history, string $grain): bool
    {
        if ($history->count() < self::FLOOR) {
            return false;
        }

        $values = $history->values();
        $deseasonalised = $this->deseasonalised($values, $this->cyclePositions($history->buckets(), $grain));
        $median = $this->median($deseasonalised);

        foreach ($deseasonalised as $index => $value) {
            if (! $values[$index]->minus($value)->plus($median)->isZero()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The series with its season removed where there is enough history to measure one.
     *
     * @param  list<BigDecimal>  $values
     * @param  list<int>|null  $positions
     * @return list<BigDecimal>
     */
    private function deseasonalised(array $values, ?array $positions): array
    {
        $seasonal = $this->seasonToRemove($values, $positions);

        return $seasonal === null ? $values : $this->withoutSeason($values, $seasonal);
    }

    /**
     * The positions whose season may be removed from this series, or null to leave it in.
     *
     * Two questions, and both have to answer yes. `enoughObservations()` asks whether there is
     * enough history at each position to measure an offset at all; `seasonIsAgreedOn()` asks
     * whether the observations at the positions that carry an offset agree about it. A count is
     * not a season.
     *
     * @param  list<BigDecimal>  $values
     * @param  list<int>|null  $positions
     * @return list<int>|null
     */
    private function seasonToRemove(array $values, ?array $positions): ?array
    {
        $seasonal = $this->enoughObservations($positions);

        if ($seasonal === null) {
            return null;
        }

        return $this->seasonIsAgreedOn($values, $seasonal) ? $seasonal : null;
    }

    /**
     * Whether a scan of this series at this grain would measure and remove a season.
     *
     * Public because the finding has to be able to say which baseline it was judged against. A
     * card that reports an unusual Saturday reads very differently depending on whether the
     * comparison was against other Saturdays or against every day of the fortnight, and the
     * reader is owed the difference rather than left to assume the better of the two.
     */
    public function removesSeason(Series $history, string $grain): bool
    {
        return $this->seasonToRemove(
            $history->values(),
            $this->cyclePositions($history->buckets(), $grain),
        ) !== null;
    }

    /**
     * The fewest observations any occupied position of the cycle carries, or null where the
     * grain has no cycle.
     *
     * Published so a card can print the number rather than the word: `removesSeason()` says
     * *whether* a season was taken out and this says how much history that decision rested on,
     * which is the figure a reader needs to judge it. Three is the stated minimum and three is
     * also the point at which a positional median is one of its own three observations, so the
     * difference between three and ten is the difference between a baseline and a coincidence.
     */
    public function seasonObservations(Series $history, string $grain): ?int
    {
        $positions = $this->cyclePositions($history->buckets(), $grain);

        if ($positions === null) {
            return null;
        }

        $counts = [];

        foreach ($positions as $position) {
            $counts[$position] = ($counts[$position] ?? 0) + 1;
        }

        return $counts === [] ? null : min($counts);
    }

    /**
     * Whether the observations at each position agree about the offset being taken off it.
     *
     * The condition this class was missing, and the one the count alone cannot supply. An
     * offset is the distance between a position's median and the series' median, and it is
     * subtracted from every bucket at that position — including the buckets that never had it.
     * So the offset is only a measurement where the position's own observations agree about it,
     * and the test for agreement is the position's own spread against the spread of the offsets
     * themselves: a position that disagrees with itself by more than the positions differ from
     * one another has recorded noise sitting at a cycle position, not a season.
     *
     * What this catches, which `SEASON_OBSERVATIONS` could not. Thirty-six months at 100 with
     * five at 130, two of them in April: April's three observations are 130, 100 and 130, their
     * median is 130, and subtracting it reported the ORDINARY April — the month that recorded
     * exactly what 31 of 36 months recorded — as a 28.72-score collapse against an expected
     * 130.0000, while absorbing all five genuinely unusual months into the invented season.
     * Three observations were counted at every position and the count said yes.
     *
     * It is also what stops the thirty-sixth monthly observation changing the answer on a series
     * with no season at all. At three cycles a positional median IS one of its own three
     * observations, so removing it drops a twelfth of the series exactly onto the baseline, the
     * spread collapses and every ordinary bucket scores against a tightened scale: measured on
     * fixed-seed normal data, 9.8% of buckets were reported at 36 observations against 0.3% at
     * 35. Noise does not agree with itself, so this condition declines to call it a season.
     *
     * A position whose median IS the series median carries no offset: it removes nothing, so
     * whatever its own observations do cannot fabricate anything and it is not asked. That is
     * not a loophole but the point — a business that takes nothing two Mondays in five still has
     * a Monday baseline of what it takes on a Monday, and those two Mondays are the finding.
     *
     * Both spreads are MEAN absolute deviations rather than medians of them. A median deviation
     * is nought wherever a majority agrees, which is exactly the case being judged — two of
     * April's three observations agree — so it cannot see the disagreement it is being asked
     * about.
     *
     * @param  list<BigDecimal>  $values
     * @param  list<int>  $positions
     */
    private function seasonIsAgreedOn(array $values, array $positions): bool
    {
        $grouped = [];

        foreach ($positions as $index => $position) {
            $grouped[$position][] = $values[$index];
        }

        $overall = $this->median($values);
        $medians = [];

        foreach ($grouped as $position => $atPosition) {
            $medians[$position] = $this->median($atPosition);
        }

        // How far the positions sit from one another: the typical size of the offsets.
        $offsets = ForecastMethod::mean(array_map(
            static fn (BigDecimal $median): BigDecimal => $median->minus($overall)->abs(),
            array_values($medians),
        ));

        foreach ($grouped as $position => $atPosition) {
            if ($medians[$position]->compareTo($overall) === 0) {
                // No offset: nothing is taken off this position, so nothing can be invented at
                // it either.
                continue;
            }

            $spread = ForecastMethod::mean(array_map(
                static fn (BigDecimal $value): BigDecimal => $value->minus($medians[$position])->abs(),
                $atPosition,
            ));

            if ($spread->compareTo($offsets) >= 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Each bucket's position in the cycle, or null where the grain has no cycle to sit in.
     *
     * Positions come from the bucket's own date rather than from its place in the array, which
     * matters as soon as the series is not one row per period. A caller that leaves out the
     * days a business was closed — a day the shop was shut is not a day it sold nothing — hands
     * over five buckets a week, and under array arithmetic the second week's Sunday would land
     * on the first week's Friday. The same applies to a month the mirror could not measure.
     *
     * Separate from `enoughObservations()` below, which decides whether there is enough history
     * at each position to *remove* a season, because the two questions have different answers
     * and `scan()` needs both. A fortnight cannot be deseasonalised and still knows which of
     * its buckets are Fridays.
     *
     * @param  list<string>  $buckets
     * @return list<int>|null
     */
    private function cyclePositions(array $buckets, string $grain): ?array
    {
        $season = ForecastMethod::seasonFor($grain);

        if ($season === null) {
            return null;
        }

        $positions = [];

        foreach ($buckets as $bucket) {
            try {
                $date = CarbonImmutable::parse($bucket);
            } catch (\Throwable) {
                return null;
            }

            $position = match ($grain) {
                Grain::HOUR => $date->hour,
                Grain::DAY => $date->dayOfWeekIso - 1,
                // A 53-week year folds its last week onto the 52nd rather than inventing a
                // position no other year has.
                Grain::WEEK => min($date->isoWeek(), $season) - 1,
                Grain::MONTH => $date->month - 1,
                Grain::QUARTER => $date->quarter - 1,
                default => null,
            };

            if ($position === null) {
                return null;
            }

            $positions[] = $position;
        }

        return $positions;
    }

    /**
     * The same positions back, or null when one of them has too little history behind it.
     *
     * A season is removed only where every occupied position carries `SEASON_OBSERVATIONS`
     * observations; one short position is enough to leave the whole season in, because the
     * offsets are subtracted from one shared median and a baseline computed from two
     * observations moves to meet the very bucket the scan is looking for.
     *
     * @param  list<int>|null  $positions
     * @return list<int>|null
     */
    private function enoughObservations(?array $positions): ?array
    {
        if ($positions === null) {
            return null;
        }

        $counts = [];

        foreach ($positions as $position) {
            $counts[$position] = ($counts[$position] ?? 0) + 1;
        }

        foreach ($counts as $count) {
            if ($count < self::SEASON_OBSERVATIONS) {
                return null;
            }
        }

        return $positions;
    }

    /**
     * The positions of the cycle at which nothing is what this series usually records.
     *
     * This is the only thing that tells a closed Friday from a Friday the shop opened and sold
     * nothing, and it is not the bucket's own value: the query engine fills the time axis so a
     * chart has no holes in it, so both of them arrive as a measured 0.000 and no caller can
     * hand over the difference. What the series does say is whether nothing is what this
     * position usually records, and the test for that is the median of the figures at the
     * position, not a count of the zeros among them. Counting was wrong in the one direction
     * that costs a finding: a weekday the business trades on, quiet on two of four, was marked
     * shut on the strength of those two zeros alone, and both then went unreported — from the
     * Insights card and the Outlook rings at once, because this rule sits in the one place
     * both callers share. The median asks the majority instead, so [0, 0] is a closed Friday
     * and [1000, 0, 0, 1050] is a business that twice took nothing on a day it trades.
     *
     * More than one observation is still required, because a lone bucket at a position has no
     * precedent there and the scan has nothing to compare it against but the median of the
     * series. One consequence is worth naming rather than leaving to be discovered:
     * `DateRange::granularity()` reads any range of two days or fewer at hour grain, so a
     * one-day window holds exactly one cycle and this rule cannot speak in it at all.
     *
     * It settles the fortnight, which is where the question is live. Above
     * `SEASON_OBSERVATIONS` cycles the season answers it instead, and answers it the same way,
     * because it *is* the same reading: `withoutSeason()` gives a position whose median is
     * nothing an offset of minus the series median, which lands that position's own zeros
     * exactly on the median, where they are no longer a surprise. Below it there is no season,
     * the comparison is against the median of the whole period, and four shut days in a
     * fortnight were reported as four collapses against a figure the business never takes on
     * a Friday.
     *
     * @param  list<BigDecimal>  $values
     * @param  list<int>|null  $positions
     * @return array<int, true>
     */
    private function repeatedlyNothing(array $values, ?array $positions): array
    {
        if ($positions === null) {
            return [];
        }

        $grouped = [];

        foreach ($positions as $index => $position) {
            $grouped[$position][] = $values[$index];
        }

        $repeated = [];

        foreach ($grouped as $position => $atPosition) {
            if (count($atPosition) > 1 && $this->median($atPosition)->isZero()) {
                $repeated[$position] = true;
            }
        }

        return $repeated;
    }

    /**
     * @param  list<BigDecimal>  $values
     * @param  list<int>  $positions
     * @return list<BigDecimal>
     */
    private function withoutSeason(array $values, array $positions): array
    {
        $grouped = [];

        foreach ($positions as $index => $position) {
            $grouped[$position][] = $values[$index];
        }

        $overall = $this->median($values);
        $offsets = [];

        foreach ($grouped as $position => $atPosition) {
            $offsets[$position] = $this->median($atPosition)->minus($overall);
        }

        $out = [];

        foreach ($positions as $index => $position) {
            $out[] = $values[$index]->minus($offsets[$position]);
        }

        return $out;
    }

    /** @param list<BigDecimal> $values */
    private function median(array $values): BigDecimal
    {
        if ($values === []) {
            return BigDecimal::zero();
        }

        usort($values, static fn (BigDecimal $a, BigDecimal $b): int => $a->compareTo($b));
        $count = count($values);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return $values[$middle];
        }

        return $values[$middle - 1]
            ->plus($values[$middle])
            ->dividedBy(2, ForecastMethod::SCALE, RoundingMode::HalfUp);
    }
}
