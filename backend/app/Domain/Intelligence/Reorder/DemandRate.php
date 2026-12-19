<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Forecast\Projection;
use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * A forecast read as a rate per day, which is the only form a reorder can use.
 *
 * `ForecastEngine` answers in buckets: so much next month, so much the month after. A reorder asks
 * a different shape of question — how much will go in the nine days it takes this supplier to
 * deliver, and how long will what is on the shelf last — and nine days is not a bucket. So the
 * projection is spread across the days of each bucket it covers and the window is walked a day at
 * a time.
 *
 * ## Why the forecast rather than an average of the past
 *
 * V3 §34 names forecast demand as an input and §33 built the forecast. Averaging the history again
 * here would be a second engine answering the same question: the same series could give one rate on
 * the forecast screen and another in the reorder list, with nothing to say which a reader had. It
 * also discards everything §33 does about refusing — too short a history, too many holes, a single
 * demand event — and every one of those refusals matters more in a buying decision than in a chart.
 *
 * ## Days before, inside and after the projected buckets
 *
 * With a monthly grain and a part-finished month, the forecast begins at the start of next month,
 * because §33 trims the incomplete trailing bucket rather than reading it as a fall. So a window
 * that starts today begins before the first projected bucket, and those days take the first
 * bucket's rate. A window reaching past the last projected bucket takes the last bucket's rate and
 * `extendsBeyond()` says so, because a nine-month cover read off a three-month forecast is six
 * months of extrapolation and a reader is owed that.
 *
 * ## What the error figure is an error in
 *
 * `bucketError` is the forecast's own published RMSE, which is the measured spread of how wrong
 * this method was on this series — not a formula, and not an assumption about the distribution.
 * `errorSpan` says how many buckets it spans: one on an ordinary series, and the width of the
 * held-out window on a sparse one, where §33 compares methods on window totals. Scaling an error
 * over three months as though it were an error over one would understate a safety stock by the
 * square root of three, which is a plausible figure and a wrong one.
 */
final class DemandRate implements JsonSerializable
{
    /** Past this many days out, "when will it run out" stops being a useful answer. */
    public const HORIZON_DAYS = 3650;

    /**
     * @param  list<array{from: CarbonImmutable, to: CarbonImmutable, per_day: BigDecimal}>  $buckets
     */
    private function __construct(
        public readonly bool $available,
        public readonly array $buckets,
        public readonly ?string $method,
        public readonly ?BigDecimal $bucketError,
        public readonly int $errorSpan,
        public readonly int $bucketDays,
        public readonly ?string $reason = null,
        public readonly ?string $reasonAr = null,
    ) {}

    /**
     * Read a projection as a rate. Unavailable where the projection is, carrying its own reason.
     */
    public static function of(Projection $projection, string $grain): self
    {
        if (! $projection->available || $projection->points === []) {
            return self::unavailable(
                $projection->reason ?? 'No demand could be projected for this product, so there is '
                    .'nothing to size an order against.',
                $projection->reasonAr ?? 'تعذّر توقّع أي طلب على هذا المنتج، فلا يوجد ما يُقاس عليه حجم الطلب.',
            );
        }

        $buckets = [];

        foreach ($projection->points as $point) {
            // In the business timezone, as `Grain::bucketEnd()` reads it. Parsing the bucket in
            // one zone and its end in another makes a 31-day month 30 days long and understates
            // every rate read off it by a thirtieth — a figure that looks entirely reasonable.
            $from = CarbonImmutable::parse($point['bucket'], BusinessTime::zone());
            $to = Grain::bucketEnd($grain, $point['bucket']);
            $days = max(1, (int) $from->startOfDay()->diffInDays($to->startOfDay()) + 1);

            $buckets[] = [
                'from' => $from->startOfDay(),
                'to' => $to->startOfDay(),
                'per_day' => $point['value']->dividedBy($days, 8, RoundingMode::HalfUp),
            ];
        }

        return new self(
            available: true,
            buckets: $buckets,
            method: $projection->method,
            bucketError: $projection->accuracy->rmse,
            errorSpan: $projection->accuracy->spanBuckets,
            bucketDays: max(1, (int) $buckets[0]['from']->diffInDays($buckets[0]['to']) + 1),
        );
    }

    public static function unavailable(string $reason, string $reasonAr): self
    {
        return new self(false, [], null, null, 1, 0, $reason, $reasonAr);
    }

    /**
     * Demand across `$days` days beginning on `$from`, bucket rates applied day by day.
     */
    public function over(int $days, CarbonImmutable $from): BigDecimal
    {
        if (! $this->available || $days <= 0) {
            return BigDecimal::zero();
        }

        $total = BigDecimal::zero();
        $day = self::localDay($from);

        for ($i = 0; $i < $days; $i++) {
            $total = $total->plus($this->rateOn($day));
            $day = $day->addDay();
        }

        return $total;
    }

    /**
     * Does a window of this many days run past the last bucket the forecast actually projected?
     */
    public function extendsBeyond(int $days, CarbonImmutable $from): bool
    {
        if (! $this->available || $days <= 0) {
            return false;
        }

        return self::localDay($from)->addDays($days - 1)->greaterThan($this->lastBucket()['to']);
    }

    /**
     * How many days a quantity lasts at this rate, or null where it outlasts the horizon.
     *
     * Null is also the answer at a rate of nought, and that is not an evasion: a product with no
     * projected demand has no depletion date, and naming one — today, or never — would be a claim
     * about a shelf that nothing is moving off.
     */
    public function daysToConsume(BigDecimal $quantity, CarbonImmutable $from): ?int
    {
        if (! $this->available) {
            return null;
        }

        if ($quantity->isLessThanOrEqualTo(0)) {
            return 0;
        }

        $left = $quantity;
        $day = self::localDay($from);

        for ($i = 0; $i < self::HORIZON_DAYS; $i++) {
            $rate = $this->rateOn($day);

            if ($rate->isPositive()) {
                $left = $left->minus($rate);

                if ($left->isLessThanOrEqualTo(0)) {
                    return $i + 1;
                }
            }

            $day = $day->addDay();
        }

        return null;
    }

    /** The first projected bucket's rate, which is the figure a reader is shown. */
    public function perDay(): BigDecimal
    {
        return $this->available ? $this->buckets[0]['per_day'] : BigDecimal::zero();
    }

    /**
     * Is every projected bucket nought? A measured nought, not a missing figure.
     *
     * `isPositive()` was the wrong test: it reads a *negative* rate as quiet too, so a product
     * whose sales were falling — 100 down to 2 over the history — was reported as having no demand
     * rather than as a series nothing here can extrapolate. The projection is floored at nought for
     * a quantity now, so a genuine negative should not reach this; the test is exact anyway,
     * because "quiet" is a claim about a measurement and only a nought supports it.
     */
    public function isQuiet(): bool
    {
        if (! $this->available) {
            return false;
        }

        foreach ($this->buckets as $bucket) {
            if (! $bucket['per_day']->isZero()) {
                return false;
            }
        }

        return true;
    }

    /** A rate below nought, which is not a rate. Kept apart from quiet, which is a measured zero. */
    public function isNegative(): bool
    {
        return $this->available && $this->perDay()->isNegative();
    }

    /**
     * The measured spread of demand over a window of days, or null where none was published.
     *
     * `σ_window = σ_bucket × sqrt(days / (span × bucket days))` — the error scaled from the span it
     * was measured over to the span being asked about, on the usual assumption that the errors of
     * successive buckets are independent. That assumption is the weak part and is named in the
     * sentence a recommendation carries: demand that is wrong in one direction for a season is
     * wrong in the same direction the next bucket, and this scaling would understate it.
     */
    public function spreadOver(int $days): ?BigDecimal
    {
        if ($this->bucketError === null || $days <= 0) {
            return null;
        }

        $measuredDays = $this->errorSpan * max(1, $this->bucketDays);

        return $this->bucketError
            ->multipliedBy(
                BigDecimal::of($days)
                    ->dividedBy($measuredDays, 8, RoundingMode::HalfUp)
                    ->sqrt(8, RoundingMode::HalfUp),
            )
            ->toScale(6, RoundingMode::HalfUp);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        if (! $this->available) {
            return [
                'available' => false,
                'reason' => $this->reason,
                'reason_ar' => $this->reasonAr,
            ];
        }

        return [
            'available' => true,
            'method' => $this->method,
            'per_day' => (string) $this->perDay()->toScale(4, RoundingMode::HalfUp),
            'bucket_days' => $this->bucketDays,
            'buckets_projected' => count($this->buckets),
            'projected_to' => $this->lastBucket()['to']->toDateString(),
            'bucket_error' => $this->bucketError === null
                ? null
                : (string) $this->bucketError->toScale(4, RoundingMode::HalfUp),
            'error_span_buckets' => $this->errorSpan,
        ];
    }

    /** Every day in this class is a day in the business timezone, the zone the buckets are cut in. */
    private static function localDay(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone(BusinessTime::zone())->startOfDay();
    }

    /** The rate that applies to one day: the bucket it falls in, or the nearest end bucket. */
    private function rateOn(CarbonImmutable $day): BigDecimal
    {
        $first = $this->buckets[0];

        if ($day->lessThan($first['from'])) {
            return $first['per_day'];
        }

        foreach ($this->buckets as $bucket) {
            if ($day->lessThanOrEqualTo($bucket['to'])) {
                return $bucket['per_day'];
            }
        }

        return $this->lastBucket()['per_day'];
    }

    /**
     * @return array{from: CarbonImmutable, to: CarbonImmutable, per_day: BigDecimal}
     */
    private function lastBucket(): array
    {
        return $this->buckets[count($this->buckets) - 1];
    }
}
