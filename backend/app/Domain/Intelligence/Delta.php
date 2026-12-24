<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * The change between one figure and another, with the cases that make percentages lie handled
 * explicitly rather than by rounding them away.
 *
 * - Both periods empty: no activity. Not "0% change", which implies something held steady.
 * - Nothing before, something now: new. A percentage against a base of zero is not a large
 *   number, it is an undefined one.
 * - A negative baseline: the absolute change is reported and the percentage withheld. Moving from
 *   a loss of 100 to a profit of 50 is not "150% growth" in any sense a reader would take from it.
 * - Two currencies: nothing. `Money` refuses to add francs to dinars and so does this.
 * - A figure that is itself a percentage: the change is in **points**, never a percentage of a
 *   percentage. See below, because that one reached a reader.
 *
 * ## Why there are two change channels, and only ever one of them filled
 *
 * A margin that goes from 40% to 50% has risen by ten points. It has also, arithmetically, risen
 * by twenty-five per cent — of itself. Both sentences are true and only the first is what anyone
 * means. This class used to publish the second one in a field called `percent`, which both clients
 * print behind a `%` sign, while the insight engine described the identical movement as *"10.0
 * points"* in prose on the same screen. One movement, two numbers, one of them wrong.
 *
 * The fix is not a client-side rule about which metrics are percentages — that rule is exactly
 * what had already drifted, and a tenth reviewer would have found it drifted again. The registry
 * is where a metric's unit is declared, so the registry decides here: a definition typed
 * `ValueType::PERCENT` gets `points` and no `percent`; everything else gets `percent` and no
 * `points`. **Exactly one of the two is available on any delta.** A client renders whichever one
 * it is handed and appends the matching unit, and cannot get the choice wrong because it is not
 * making the choice.
 *
 * `points` repeats what `absolute` already holds for those metrics, and that is deliberate.
 * `absolute` is the change in the metric's own unit, shown beside the figure; `percent`/`points`
 * is the badge channel, the one thing the change badge prints. Collapsing them would put the
 * choice back in the client.
 *
 * ## Whether the movement is good news
 *
 * `direction` says which way the figure went. It does not say whether that is welcome: discounts
 * rising and returns rising are both `up`, and both are bad news. The registry declares that too,
 * per metric, and `favourable` carries it in the payload so neither client has to keep its own
 * list of which metrics are inverted. The handset's list had two entries against the registry's
 * seven, which is how a rise in discounts came to be coloured green on a phone.
 *
 * ## No surer than the less sure of the two figures
 *
 * A change worked out from an estimate is an estimate, in every channel that carries a value, and it
 * says which of the two figures it owes that to. Where a figure may hold the cost of the sales beside
 * the sales, the way it moved can come from that alone, so the movement is no news of either kind.
 */
final class Delta implements JsonSerializable
{
    private function __construct(
        public readonly Metric $current,
        public readonly Metric $comparison,
        public readonly Metric $absolute,
        public readonly Metric $percent,
        public readonly Metric $points,
        public readonly string $direction,
        private readonly bool $higherIsBetter = true,
    ) {}

    /** Two figures that have no difference, because they are counted in units that do not convert into one another. */
    public static function notInOneUnit(Metric $current, Metric $comparison, string $units, string $unitsAr, ?MetricDefinition $definition = null): self
    {
        $withheld = Metric::unavailable(Unavailable::UNITS_DO_NOT_CONVERT, $units, detailAr: $unitsAr);

        return new self($current, $comparison, $withheld, $withheld, $withheld, 'unknown', $definition?->higherIsBetter ?? true);
    }

    public static function between(Metric $current, Metric $comparison, ?MetricDefinition $definition = null): self
    {
        $higherIsBetter = $definition?->higherIsBetter ?? true;

        // A percentage's movement is in points. Decided here, from the registry, so that no screen
        // has to decide it again — and so that adding a percentage metric cannot reintroduce the
        // defect by forgetting to tell six clients about it.
        $inPoints = $definition?->valueType === ValueType::PERCENT;

        $withheld = static fn (string $reason, ?string $en = null, ?string $ar = null): array => array_fill(
            0, 3, Metric::unavailable($reason, $en, detailAr: $ar),
        );

        if (! $current->isAvailable() || ! $comparison->isAvailable()) {
            // In the words of the figure that is missing, so that the line of the change says as much as
            // the line of the figure.
            $missing = Metric::missingAs($current->isAvailable() ? $comparison : $current);

            return new self($current, $comparison, $missing, $missing, $missing, direction: 'unknown', higherIsBetter: $higherIsBetter);
        }

        /*
         * Two currencies do not subtract.
         *
         * `Money::assertSameCurrency` is the house rule and it is not negotiable per caller, but
         * this class reached past it: it took `->amount` off both sides, subtracted the bare
         * decimals, and relabelled the answer with whichever currency happened to be on the left.
         * Dinars minus dollars came back as dinars. `GrowthCalculator::compare()`, asked the same
         * question about the same pair, throws.
         *
         * Neither call site can reach it today — both resolve one reporting currency before they
         * get here — so this was a latent defect rather than a wrong figure on a screen. It is
         * guarded because the next caller will not know that, and because a silent wrong answer
         * is a worse failure mode than a stated refusal.
         */
        $currentMoney = $current->money();
        $comparisonMoney = $comparison->money();

        if ($currentMoney !== null && $comparisonMoney !== null && $currentMoney->currency !== $comparisonMoney->currency) {
            return new self(
                $current,
                $comparison,
                ...$withheld(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    "These two figures are in different currencies ({$currentMoney->currency} and {$comparisonMoney->currency}), so the change between them cannot be stated without converting one of them first.",
                    "عملة أحد الرقمين {$currentMoney->currency} وعملة الآخر {$comparisonMoney->currency}، فلا يُذكر التغيّر بينهما إلا بعد تحويل أحدهما.",
                ),
                direction: 'unknown',
                higherIsBetter: $higherIsBetter,
            );
        }

        $now = self::decimal($current);
        $before = self::decimal($comparison);

        if ($now === null || $before === null) {
            return new self($current, $comparison, ...$withheld(Unavailable::DATA_NOT_AVAILABLE), direction: 'unknown', higherIsBetter: $higherIsBetter);
        }

        $difference = $now->minus($before);
        $absolute = self::asSureAs(self::like($current, $difference), $current, $comparison);

        $direction = match (true) {
            $difference->isZero() => 'flat',
            $difference->isNegative() => 'down',
            default => 'up',
        };

        if ($inPoints) {
            /*
             * Subtraction needs no non-zero denominator, so the points channel survives the three
             * cases that defeat a percentage. A margin that was 0% and is now 40% has risen forty
             * points; calling that "no activity" because the baseline was zero would withhold a
             * real measurement. Points are a bare decimal, never dressed as money: a percentage
             * metric handed a `Money` value is a mistake upstream, and inventing a currency for
             * its movement would hide it.
             */
            return new self(
                $current,
                $comparison,
                $absolute,
                // No detail sentence: `Unavailable::describe()` already writes this reason out in
                // both languages, and it appends a detail to its own sentence — so passing one
                // here printed the same statement twice in a row.
                Metric::unavailable(Unavailable::MEASURED_IN_POINTS),
                self::asSureAs(Metric::ok($difference), $current, $comparison),
                $direction,
                $higherIsBetter,
            );
        }

        $unavailablePercent = match (true) {
            // The reason itself no longer claims there are two periods, because most of the
            // figures that carry it have one; the comparison wording belongs to the comparison.
            $now->isZero() && $before->isZero() => Metric::unavailable(
                Unavailable::NO_ACTIVITY,
                'There was no activity in either period.',
                detailAr: 'لا يوجد نشاط في أي من الفترتين.',
            ),
            $before->isZero() => Metric::unavailable(Unavailable::NEW_ACTIVITY),
            $before->isNegative() => Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'The earlier period is negative, so a percentage change would not mean what it appears to mean.',
                detailAr: 'رقم الفترة السابقة سالب، فلو حُسبت نسبة التغيّر لدلّت على غير ما يبدو منها.',
            ),
            default => null,
        };

        if ($unavailablePercent !== null) {
            return new self(
                $current,
                $comparison,
                $absolute,
                $unavailablePercent,
                self::notInPoints(),
                $direction,
                $higherIsBetter,
            );
        }

        $percent = $difference->multipliedBy(100)->dividedBy($before, 2, RoundingMode::HalfUp);

        return new self(
            $current,
            $comparison,
            $absolute,
            self::asSureAs(Metric::ok($percent), $current, $comparison),
            self::notInPoints(),
            $direction,
            $higherIsBetter,
        );
    }

    /**
     * The channel of points for a figure that is no percentage. Its reason's own sentence says that the
     * figure is one, so this says what holds here.
     */
    private static function notInPoints(): Metric
    {
        return Metric::missing(
            Unavailable::MEASURED_IN_POINTS,
            'This figure is not a percentage, so its change is not measured in percentage points.',
            'هذا الرقم ليس نسبة مئوية، فلا يُقاس تغيّره بالنقاط المئوية.',
        );
    }

    /**
     * Whether the movement is good news, which the interface needs in order to pick a colour.
     *
     * Reads the registry's own declaration, captured when the delta was built. It used to take the
     * flag as an argument and had no callers at all, while `between()` accepted the same flag and
     * dropped it on the floor — so the one piece of knowledge both clients needed was asked for
     * twice and published nowhere.
     *
     * Null where there is no movement to judge. A figure that held steady, or one whose change
     * could not be computed at all, is neither good news nor bad, and saying `true` about it —
     * which an earlier `default` arm did — states a verdict on something that did not happen.
     * Both clients read null as "not stated" and colour the badge neutral.
     *
     * Null too where a quantity may hold costs beside sales: it can have moved because its lines were
     * read again and not because anything was sold.
     */
    public function isFavourable(): ?bool
    {
        if (CommercialBasis::mayHoldCosts($this->current) || CommercialBasis::mayHoldCosts($this->comparison)) {
            return null;
        }

        return match ($this->direction) {
            'up' => $this->higherIsBetter,
            'down' => ! $this->higherIsBetter,
            default => null,
        };
    }

    /**
     * One channel of the change, no surer than the two figures it was worked out from.
     *
     * The sentence says which period the doubt comes from. The figures are printed apart from their
     * change on most screens, and "3 of the 40 lines behind this figure" is about neither of them
     * unless it says so.
     */
    private static function asSureAs(Metric $channel, Metric $current, Metric $comparison): Metric
    {
        $here = $current->isEstimated();
        $there = $comparison->isEstimated();

        if (! $here && ! $there) {
            return $channel;
        }

        foreach ([$current, $comparison] as $side) {
            // A code the clients have a sentence for, and no sentence of ours to write around it.
            if ($side->isEstimated() && ! str_contains((string) $side->basis, ' ')) {
                return $channel->asSureAs($current, $comparison);
            }
        }

        $same = $here && $there && $current->basis === $comparison->basis;
        [$en, $ar] = match (true) {
            $same => ['Both figures compared are estimates, so the change is one too. ', 'الرقمان المقارَنان تقديريان، فالتغيّر تقديري مثلهما. '],
            $here && $there => [
                'Both figures compared are estimates, so the change is one too. This period: ',
                'الرقمان المقارَنان تقديريان، فالتغيّر تقديري مثلهما. هذه الفترة: ',
            ],
            $here => ['The figure of this period is an estimate, so the change is one too. ', 'رقم هذه الفترة تقديري، فالتغيّر تقديري مثله. '],
            default => ['The figure it is compared with is an estimate, so the change is one too. ', 'الرقم المقارَن به تقديري، فالتغيّر تقديري مثله. '],
        };

        $said = $here ? $current : $comparison;
        $en .= $said->basis;
        $ar .= $said->basisAr ?? $said->basis;

        if ($here && $there && ! $same) {
            $en .= ' The other period: '.$comparison->basis;
            $ar .= ' الفترة الأخرى: '.($comparison->basisAr ?? $comparison->basis);
        }

        return $channel->doubted($en, $ar, CommercialBasis::countedBehind($current, $comparison));
    }

    private static function decimal(Metric $metric): ?BigDecimal
    {
        $value = $metric->value;

        return match (true) {
            $value instanceof Money => $value->amount,
            $value instanceof BigDecimal => $value,
            is_int($value) => BigDecimal::of($value),
            default => null,
        };
    }

    /** The difference, carried in the same shape as the figures it came from. */
    private static function like(Metric $current, BigDecimal $value): Metric
    {
        $money = $current->money();

        if ($money !== null) {
            return Metric::ok(Money::of($value->toScale(CurrencyPrecision::for($money->currency) + 3, RoundingMode::HalfUp), $money->currency));
        }

        if (is_int($current->value)) {
            return Metric::ok((int) (string) $value->toScale(0, RoundingMode::HalfUp));
        }

        return Metric::ok($value);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'current' => $this->current,
            'comparison' => $this->comparison,
            'absolute' => $this->absolute,
            'percent' => $this->percent,
            'points' => $this->points,
            'direction' => $this->direction,
            'favourable' => $this->isFavourable(),
        ];
    }
}
