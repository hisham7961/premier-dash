<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * The answer: what was projected, by what, how wrong that was on history, and what it is not.
 *
 * Carries its own unavailable state rather than throwing, for the same reason a metric does:
 * *"insufficient-data states"* are a requirement, and a forecast that cannot be made has to
 * say what it would need rather than vanish or answer zero.
 */
final class Projection implements JsonSerializable
{
    /**
     * @param  list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>  $points
     * @param  list<array{method: string, accuracy: Accuracy}>  $considered
     * @param  list<string>  $excluded
     */
    private function __construct(
        public readonly bool $available,
        public readonly ?string $method,
        public readonly array $points,
        public readonly Accuracy $accuracy,
        public readonly ?int $season,
        public readonly array $considered = [],
        public readonly ?string $reason = null,
        public readonly ?string $reasonAr = null,
        public readonly ?int $needs = null,
        public readonly ?int $has = null,
        public readonly bool $intervalShown = true,
        /** Measured buckets the fit was moved off, earliest first. Empty on an unholed series. */
        public readonly array $excluded = [],
        public readonly ?string $excludedReason = null,
        public readonly ?string $excludedReasonAr = null,
        /**
         * For an intermittent projection: the two numbers it was built from.
         *
         * A flat rate of 13.5 a month is the answer and not the useful part of it. "About 45
         * units, roughly every three buckets" is the same projection said in the terms somebody
         * ordering stock actually works in, and no other method here has two numbers to give.
         *
         * @var array{size: string, interval: string, events: int, buckets: int}|null
         */
        public readonly ?array $decomposition = null,
        /**
         * Where a non-negative metric's fitted line crossed zero, and how many buckets were floored.
         *
         * A quantity cannot be negative, so a straight line fitted to a declining history is
         * floored at nought rather than extrapolated through it. The floor is a refusal to
         * extrapolate, not a measurement, and the reader is told which bucket it began at so the
         * flat tail is not read as a forecast of steady demand.
         *
         * @var array{from: string, buckets: int}|null
         */
        public readonly ?array $floored = null,
        /**
         * Why no band was drawn, where the reason is the method rather than an exact backtest.
         *
         * A sparse series is compared on the total over a window, so there is no per-bucket error
         * to draw a band from — and the three error figures beside the chart are errors in that
         * total. Stated where the band's own sentence would have gone, because a reader looking
         * at a ribbon that is not there is owed the same explanation as one looking at a ribbon
         * that is.
         *
         * @var array{en: string, ar: string}|null
         */
        public readonly ?array $intervalWithheld = null,
    ) {}

    /**
     * @param  list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>  $points
     * @param  list<array{method: string, accuracy: Accuracy}>  $considered
     * @param  list<string>  $excluded  Measured buckets left out of the fit, earliest first.
     * @param  array{en: string, ar: string}|null  $excludedBecause  Why they were left out.
     * @param  array{size: string, interval: string, events: int, buckets: int}|null  $decomposition
     * @param  array{en: string, ar: string}|null  $intervalWithheld  Why no band was drawn.
     */
    public static function made(
        string $method,
        array $points,
        Accuracy $accuracy,
        ?int $season,
        array $considered,
        bool $intervalShown,
        array $excluded = [],
        ?array $excludedBecause = null,
        ?array $decomposition = null,
        ?array $floored = null,
        ?array $intervalWithheld = null,
    ): self {
        return new self(
            true,
            $method,
            $points,
            $accuracy,
            $season,
            $considered,
            intervalShown: $intervalShown,
            excluded: $excluded,
            excludedReason: $excludedBecause['en'] ?? null,
            excludedReasonAr: $excludedBecause['ar'] ?? null,
            decomposition: $decomposition,
            floored: $floored,
            intervalWithheld: $intervalWithheld,
        );
    }

    /** The number of the method it was worked out by. */
    public function methodVersion(): ?string
    {
        return $this->method === null ? null : ForecastMethod::VERSIONS[$this->method];
    }

    /**
     * Floor a non-negative metric's points at nought, reporting where that began.
     *
     * Applied to `value` and to `lower`; `upper` is left alone, because the top of a band over a
     * falling series is a real possibility and clamping it would narrow the band on the side that
     * carries information.
     *
     * @param  list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>  $points
     * @return array{0: list<array{bucket: string, value: BigDecimal, lower: ?BigDecimal, upper: ?BigDecimal}>, 1: array{from: string, buckets: int}|null}
     */
    public static function floorAtZero(array $points): array
    {
        $zero = BigDecimal::zero();
        $from = null;
        $count = 0;

        foreach ($points as $index => $point) {
            $flooredValue = $point['value']->isNegative();
            $flooredLower = $point['lower'] !== null && $point['lower']->isNegative();

            if ($flooredValue) {
                $points[$index]['value'] = $zero;
                $from ??= $point['bucket'];
                $count++;
            }

            if ($flooredLower) {
                $points[$index]['lower'] = $zero;
            }
        }

        return [$points, $from === null ? null : ['from' => $from, 'buckets' => $count]];
    }

    public static function insufficient(string $reason, string $reasonAr, ?int $needs = null, ?int $has = null): self
    {
        return new self(false, null, [], Accuracy::none(), null, reason: $reason, reasonAr: $reasonAr, needs: $needs, has: $has);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        if (! $this->available) {
            return [
                'available' => false,
                'reason' => $this->reason,
                'reason_ar' => $this->reasonAr,
                'observations_needed' => $this->needs,
                'observations_available' => $this->has,
            ];
        }

        $label = ForecastMethod::label((string) $this->method);
        $methodology = ForecastMethod::methodology((string) $this->method, $this->season);

        return [
            'available' => true,
            'method' => $this->method,
            'method_label' => $label['en'],
            'method_label_ar' => $label['ar'],
            'method_version' => $this->methodVersion(),
            'methodology' => "{$methodology['en']} Version {$this->methodVersion()} of this method.",
            'methodology_ar' => "{$methodology['ar']} الإصدار {$this->methodVersion()} من هذه الطريقة.",
            'season' => $this->season,
            // Null on every continuous method, and not an empty object: there is no demand size
            // to report for a series that sells in every bucket, and a nought there would read
            // as one.
            'demand' => $this->decomposition === null ? null : [
                ...$this->decomposition,
                'basis' => 'The smoothed size of a demand and the smoothed number of buckets between one demand and the next. The projection is the first divided by the second, so these are the figures it was built from rather than a description of it.',
                'basis_ar' => 'الحجم المنعَّم للطلب الواحد والعدد المنعَّم للفترات بين طلب وآخر. والإسقاط هو الأول مقسوماً على الثاني، فهذان الرقمان هما ما بُني منه لا وصفاً له.',
            ],
            'accuracy' => $this->accuracy,
            // Said in both languages on every projection, because the brief's prohibition —
            // *"Do not present forecasts as guaranteed future outcomes"* — is not met by a
            // dashed line and a lighter colour.
            'caveat' => 'A projection extends the shape of measured history. It knows nothing of promotions, holidays, price changes, a lost customer or a won tender, and it is not a commitment.',
            'caveat_ar' => 'الإسقاط يمدّ شكل التاريخ المقاس. لا يعرف شيئاً عن العروض أو الأعياد أو تغيّر الأسعار أو فقدان عميل أو ترسية مناقصة، وليس التزاماً.',
            'interval_shown' => $this->intervalShown,
            // What the fit did not read, and why. A hole in the series moves the fit onto the
            // run of buckets that ends the history rather than cancelling the answer, and the
            // buckets that fall behind the hole are named here: a projection over eight of
            // thirteen measured months is a different claim from one over all thirteen, and
            // the reader is owed the difference in the same breath as the line.
            'buckets_excluded' => $this->excluded,
            'buckets_excluded_reason' => $this->excludedReason,
            'buckets_excluded_reason_ar' => $this->excludedReasonAr,
            // What the band is, stated as what was computed. The sentence here used to claim
            // that "roughly 95% of backtested buckets fell inside a band this wide", which is
            // a coverage figure, and nothing measures coverage anywhere; the band was 1.96
            // times an RMSE pooled across every step and then widened again by the square root
            // of the step, so it matched the measured error at no distance at all.
            'interval_basis' => $this->intervalShown
                ? 'Each band is 1.96 times the spread of the backtest errors measured at that same distance ahead. A bucket further out than the backtest reached carries no band. It is the spread of past errors, not a probability about the future.'
                // And where none is drawn for a reason the reader needs, the same key carries it:
                // the alternative was a generic "no band" line on each client beside error figures
                // measuring a quantity the band would not have matched anyway.
                : $this->intervalWithheld['en'] ?? null,
            'interval_basis_ar' => $this->intervalShown
                ? 'كل نطاق يساوي 1.96 ضعف تشتّت أخطاء الاختبار التاريخي المقاسة على المسافة نفسها. والفترة الأبعد مما بلغه الاختبار لا نطاق لها. وهو تشتّت الأخطاء السابقة لا احتمال عن المستقبل.'
                : $this->intervalWithheld['ar'] ?? null,
            'points' => array_map(static fn (array $point): array => [
                'bucket' => $point['bucket'],
                'value' => $point['value']->__toString(),
                'lower' => $point['lower']?->__toString(),
                'upper' => $point['upper']?->__toString(),
            ], $this->points),
            'considered' => array_map(static fn (array $entry): array => [
                'method' => $entry['method'],
                'label' => ForecastMethod::label($entry['method'])['en'],
                'label_ar' => ForecastMethod::label($entry['method'])['ar'],
                'accuracy' => $entry['accuracy'],
            ], $this->considered),
        ];
    }
}
