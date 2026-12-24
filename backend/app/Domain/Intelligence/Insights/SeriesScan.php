<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;

/**
 * One metric over time, scanned for the bucket that does not look like the others.
 *
 * Written once because two detectors ask the same statistical question of two different figures -
 * revenue in {@see Detectors\AnomalousPeriod}, operating expenses in {@see Detectors\UnusualExpense}
 * - and the question is subtle enough that a second copy would be a second set of judgements. Every
 * rule below was arrived at by getting it wrong first:
 *
 * - **A bucket with no measurement is left out; a bucket measuring nought is not.** A period the
 *   sync never covered is not a period with no trade, and feeding it in as zero invents an anomaly
 *   in the bucket after it. A measured nought, though, is the finding an owner most needs.
 * - **The floor is counted on buckets with movement, and the scan is not shortened to them.** Ten
 *   empty days and one with an order are eleven measurements and one piece of information: the
 *   median absolute deviation of mostly-zero data is zero, and a deviation of zero makes every
 *   non-zero value an anomaly. Counting and filtering are different operations, and an earlier
 *   version that did both could no longer report a day the tills did not ring at all.
 * - **Enough buckets and still no baseline is its own answer.** Where most of a period records
 *   nothing the median is nothing, and a finding measured against it reads "against a typical
 *   0.000" - an absence of a baseline wearing the shape of one.
 * - **A bucket the range cuts short is not a measurement of the same thing.** Half a December
 *   sitting among whole months is not a quiet December; it is seventeen days. Left in, it pulls
 *   the median down, widens the spread for every other bucket, and then reports itself as the
 *   finding - so every scan of a to-date range ended in "unusually low", about the one period
 *   the owner already knows is incomplete. §33 trims the same bucket out of a demand rate for
 *   the same reason, and both edges of a range can be short, not only the trailing one.
 * - **The worst is the furthest from normal in either direction.** Sorting by the signed score put
 *   every rise above every fall, so a collapse was replaced on screen by a day that was merely
 *   busy, and the drilldown under it pointed at the milder bucket.
 *
 * What stays with each detector is the prose: what the figure is, what it cannot tell you, and what
 * to do about it. This class knows arithmetic and nothing about the business.
 */
final class SeriesScan
{
    public function __construct(
        private readonly QueryEngine $engine,
        private readonly AnomalyDetector $detector,
        private readonly Reading $reading,
    ) {}

    /**
     * Scan one metric over the context's own range.
     *
     * @param  (Closure(Anomaly): bool)|null  $isUsual  what stands out of its days and is known to come back
     * @return array{worst: Anomaly, found: int, season_removed: bool, season_observations: ?int}|Unavailable|null null when
     *                                                                                                             the scan ran
     *                                                                                                             and found
     *                                                                                                             nothing
     */
    public function worst(
        string $metric,
        string $grain,
        MetricContext $context,
        ?User $user,
        string $countedNoun,
        string $countedNounAr,
        ?Closure $isUsual = null,
    ): array|Unavailable|null {
        $byBucket = $this->series($metric, $grain, $context, $user);

        $withMovement = array_filter(
            $byBucket,
            static fn (BigDecimal $value): bool => ! $value->isZero(),
        );

        if (count($withMovement) < AnomalyDetector::FLOOR) {
            return Unavailable::tooLittleHistory(
                AnomalyDetector::FLOOR,
                count($withMovement),
                $grain.' buckets with '.$countedNoun,
                Grain::noun($grain, 'ar').' فيه '.$countedNounAr,
            );
        }

        $series = Series::of($byBucket);

        if (! $this->detector->hasBaseline($series, $grain)) {
            return Unavailable::noBaseline(Grain::noun($grain), Grain::noun($grain, 'ar'));
        }

        $anomalies = $this->detector->scan($series, $grain);

        if ($isUsual !== null) {
            $anomalies = array_values(array_filter($anomalies, static fn (Anomaly $one): bool => ! $isUsual($one)));
        }

        if ($anomalies === []) {
            return null;
        }

        // compareTo rather than `<=>`, which on BigDecimal compares only by luck when every score
        // happens to carry the same scale.
        usort(
            $anomalies,
            static fn (Anomaly $a, Anomaly $b): int => $b->score->abs()->compareTo($a->score->abs()),
        );

        return [
            'worst' => $anomalies[0],
            'found' => count($anomalies),
            'season_removed' => $this->detector->removesSeason($series, $grain),
            // How much history the season decision rested on, so the card can print the number
            // rather than the word. Null where the grain has no cycle to sit in at all.
            'season_observations' => $this->detector->seasonObservations($series, $grain),
        ];
    }

    /**
     * The measured value per bucket, with unmeasured buckets absent.
     *
     * @return array<string, BigDecimal>
     */
    private function series(string $metric, string $grain, MetricContext $context, ?User $user): array
    {
        $result = $this->engine->run(
            AnalyticsQuery::asked([
                'metrics' => [$metric],
                'grain' => $grain,
                'limit' => AnalyticsQuery::MAX_LIMIT,
                // The buckets are the whole point; the period's total is not read. Saying so
                // matters because the flag defaults to true, and a totals row costs a second
                // aggregation of the same period without the grain.
                'totals' => false,
            ], $user, $context),
            $context,
        );

        $byBucket = [];

        foreach ($result->rows as $row) {
            /** @var ResultRow $row */
            $value = $row->metrics[$metric] ?? null;

            if ($row->bucket === null || ! $value instanceof Metric) {
                continue;
            }

            if (! $this->coversWholeBucket($grain, $row->bucket, $context)) {
                continue;
            }

            $amount = $this->reading->amount($value);

            if ($amount !== null) {
                $byBucket[$row->bucket] = $amount;
            }
        }

        return $byBucket;
    }

    /**
     * Whether the range holds all of the bucket, rather than a slice of it.
     *
     * Only the first and the last bucket can be short - everything between is whole by
     * construction - and the range's own end is the test for the trailing one, because every
     * to-date preset ends today and none of them reaches into the future. The end is a date, so
     * it stands for the close of that day: a bucket is short only when it reaches past the last
     * day the range covers, not merely past its midnight.
     */
    private function coversWholeBucket(string $grain, string $bucket, MetricContext $context): bool
    {
        $start = CarbonImmutable::parse($bucket, BusinessTime::zone());

        if ($start->lessThan($context->range->start->startOfDay())) {
            return false;
        }

        return Grain::bucketEnd($grain, $bucket)
            ->lessThanOrEqualTo($context->range->end->endOfDay());
    }

    /**
     * The bucket as a person reads it.
     *
     * The engine keys buckets by timestamp whatever the grain, which is right for arithmetic and
     * wrong on a card: a day is a date, a week is the week it starts, a month is a month.
     */
    public function label(string $bucket, string $grain, bool $arabic): string
    {
        $date = substr($bucket, 0, 10);

        return match ($grain) {
            'month' => substr($bucket, 0, 7),
            'week' => $arabic ? 'الأسبوع المبتدئ '.$date : 'the week of '.$date,
            'hour' => substr($bucket, 0, 16),
            default => $date,
        };
    }

    /** "4 such days", not "4 such day". */
    public function noun(string $grain, int $count): string
    {
        return $count === 1 ? $grain : $grain.'s';
    }

    /**
     * Which baseline this finding was measured against.
     *
     * Said on the card because the two are different claims. "Unusually low for a Saturday" and
     * "unusually low for a day this fortnight" can disagree completely about the same bucket, and a
     * reader deciding whether to act on it needs to know which one was computed. The minimum comes
     * from the detector rather than being written out here, so the sentence cannot drift away from
     * the arithmetic it describes.
     */
    public function seasonSentence(bool $removed, string $grain, bool $arabic, ?int $observations = null): string
    {
        $minimum = AnomalyDetector::SEASON_OBSERVATIONS;
        $counted = $observations ?? $minimum;

        if ($removed) {
            return $arabic
                ? 'وقد أُزيلت الموسمية أولاً: كل '.Grain::noun($grain, 'ar').' يُقارَن بالموضع نفسه '
                    .'من الدورة، على '.$counted.' قياسات لكل موضع على الأقل.'
                : 'Seasonality was removed first: each '.$grain.' is compared with the same position '
                    .'in the cycle, on '.$counted.' observations per position.';
        }

        /*
         * Two reasons now, and the card must not state the wrong one. A season is removed only
         * where every position carries `SEASON_OBSERVATIONS` observations AND the observations at
         * each position that carries an offset agree about it — see
         * `AnomalyDetector::seasonIsAgreedOn()`, which exists because counting three observations
         * let positional noise become the baseline, and the reader was then told the count was
         * short when it was not.
         */
        if ($observations !== null && $observations >= $minimum) {
            return $arabic
                ? 'ولم تُزَل الموسمية: القياسات عند مواضع الدورة لا تتفق على موسم، فالمقارنة هي '
                    .'مع وسيط الفترة كلها لا مع الموضع نفسه من الدورة.'
                : 'Seasonality was not removed: the observations at the positions of the cycle do '
                    .'not agree on a season, so the comparison is with the median of the whole '
                    .'period rather than with the same position in the cycle.';
        }

        return $arabic
            ? 'ولم تُزَل الموسمية: لا يتوفّر '.$minimum.' قياسات لكل موضع في الدورة، فالمقارنة هي '
                .'مع وسيط الفترة كلها لا مع الموضع نفسه من الدورة.'
            : 'Seasonality was not removed: there are fewer than '.$minimum.' observations at each '
                .'position in the cycle, so the comparison is with the median of the whole period '
                .'rather than with the same position in the cycle.';
    }
}
