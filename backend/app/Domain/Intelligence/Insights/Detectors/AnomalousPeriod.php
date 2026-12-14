<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * A day that does not look like the other days.
 *
 * This is the one detector that is statistics rather than a comparison, and it reuses the
 * detector built in the Statistics Centre rather than growing a second one: a modified Z-score
 * on the median absolute deviation, which is what you use when a single enormous day would
 * drag a mean-and-standard-deviation test into saying nothing is unusual.
 *
 * It needs eight buckets before it will say anything — `AnomalyDetector::FLOOR` — and when it
 * has fewer it returns an `Unavailable` naming how many it has. An anomaly scan that quietly
 * returns nothing on a week of data is worse than no scan, because the screen then reads as
 * "nothing unusual happened".
 */
final class AnomalousPeriod implements Detector
{
    /**
     * The bucket, as a noun rather than as an adjective: the sentence counts buckets, so
     * "8 days with sales are needed" and not "8 daily".
     *
     * @var array<string, string>
     */
    private const GRAINS_AR = [
        Grain::HOUR => 'ساعة',
        Grain::DAY => 'يوم',
        Grain::WEEK => 'أسبوع',
        Grain::MONTH => 'شهر',
        Grain::QUARTER => 'ربع سنة',
        Grain::YEAR => 'سنة',
    ];

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly AnomalyDetector $detector,
        private readonly Reading $reading,
    ) {}

    public function key(): string
    {
        return 'anomalous_period';
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW;
    }

    public function detect(MetricContext $context, User $user): array|Unavailable
    {
        $grain = $context->range->granularity();

        $result = $this->engine->run(
            AnalyticsQuery::fromArray([
                'metrics' => ['revenue'],
                'grain' => $grain,
                'limit' => AnalyticsQuery::MAX_LIMIT,
            ], $user, $context->range),
            $context,
        );

        $byBucket = [];

        foreach ($result->rows as $row) {
            /** @var ResultRow $row */
            $value = $row->metrics['revenue'] ?? null;

            if ($row->bucket === null || ! $value instanceof Metric) {
                continue;
            }

            $amount = $this->reading->amount($value);

            // A bucket with no measurement is left out rather than entered as zero: a day the
            // sync never covered is not a day with no sales, and feeding it in as zero invents
            // an anomaly on the following day as well.
            if ($amount !== null) {
                $byBucket[$row->bucket] = $amount;
            }
        }

        // Counted on the buckets that have sales in them, not on the buckets in the range.
        // A period of ten empty days and one with an order has eleven measurements and one
        // piece of information: the median absolute deviation of mostly-zero data is zero, and
        // a deviation of zero makes every non-zero value look like an anomaly. The scan would
        // "find" the only day anything happened, which is not a finding.
        $withSales = count(array_filter(
            $byBucket,
            static fn (BigDecimal $value): bool => ! $value->isZero(),
        ));

        if ($withSales < AnomalyDetector::FLOOR) {
            return Unavailable::tooLittleHistory(
                AnomalyDetector::FLOOR,
                $withSales,
                $grain.' buckets with sales',
                self::GRAINS_AR[$grain].' فيه مبيعات',
            );
        }

        $anomalies = $this->detector->scan(Series::of($byBucket), $grain);

        if ($anomalies === []) {
            return [];
        }

        // The most extreme one. A list of eleven unusual days is a chart, not an insight.
        usort($anomalies, static fn (Anomaly $a, Anomaly $b): int => $b->score <=> $a->score);
        $worst = $anomalies[0];

        $high = $worst->direction === Anomaly::HIGH;
        $currency = $context->reportingCurrency;
        $observed = Figures::money($worst->observed, $currency);
        $expected = Figures::money($worst->expected, $currency);
        $observedInline = Figures::inline($observed);
        $expectedInline = Figures::inline($expected);

        $found = count($anomalies);
        $when = $this->label($worst->bucket, $grain, false);
        $whenAr = $this->label($worst->bucket, $grain, true);

        return [new Insight(
            kind: $this->key(),
            severity: $high ? Insight::NOTABLE : Insight::URGENT,
            title: [
                'en' => $high
                    ? 'Unusually high revenue on '.$when
                    : 'Unusually low revenue on '.$when,
                'ar' => $high
                    ? 'إيراد مرتفع بشكل غير معتاد في '.$whenAr
                    : 'إيراد منخفض بشكل غير معتاد في '.$whenAr,
            ],
            body: [
                'en' => $observedInline.' against a typical '.$expectedInline.' for this period. '
                    .$found.' such '.$this->noun($grain, $found).' '
                    .($found === 1 ? 'was' : 'were').' found.',
                'ar' => $observedInline.' مقابل المعتاد '.$expectedInline.' لهذه الفترة. عُثر على '
                    .$found.' حالة.',
            ],
            figures: [
                // The reader's label, not the storage key: a daily bucket is a date, and
                // "2026-12-11 00:00:00" on a card is a timestamp nobody asked for. The exact
                // key travels in the drilldown below, where it is what the query needs.
                'bucket' => $when,
                'observed' => $observed,
                'expected' => $expected,
                'score' => (string) $worst->score->toScale(2, RoundingMode::HalfUp),
                'found' => $found,
            ],
            where: [
                'route' => '/statistics',
                'query' => ['metric' => 'revenue', 'grain' => $grain, 'bucket' => $worst->bucket],
            ],
            method: [
                'en' => 'A modified Z-score on the median absolute deviation of revenue per '.$grain
                    .', flagged above '.AnomalyDetector::THRESHOLD.'. Needs at least '
                    .AnomalyDetector::FLOOR.' buckets; seasonality is removed first when two full '
                    .'cycles are available.',
                'ar' => 'درجة Z معدَّلة على الانحراف المطلق الوسيط للإيراد لكل '.$grain
                    .'، تُعلَّم فوق '.AnomalyDetector::THRESHOLD.'. تحتاج '.AnomalyDetector::FLOOR
                    .' فترات على الأقل، وتُزال الموسمية أولاً عند توفّر دورتين كاملتين.',
            ],
            direction: $high ? Insight::UP : Insight::DOWN,
            companyIds: $context->companyIds,
            weight: (float) $worst->score->__toString(),
        )];
    }

    /**
     * The bucket as a person reads it.
     *
     * The engine keys buckets by timestamp whatever the grain, which is right for arithmetic
     * and wrong on a card: a day is a date, a week is the week it starts, a month is a month.
     */
    private function label(string $bucket, string $grain, bool $arabic): string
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
    private function noun(string $grain, int $count): string
    {
        return $count === 1 ? $grain : $grain.'s';
    }
}
