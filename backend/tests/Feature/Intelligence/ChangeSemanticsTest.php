<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a change means, and whether it is good news.
 *
 * `Delta` is the one primitive every comparison in the product goes through: the dashboard's change
 * badges, the ranking panels, the product and customer detail pages, the Statistics Centre's
 * period-over-period columns and the AI's comparison answers. Three reviewers who did not talk to
 * each other each found something different wrong with it.
 *
 * The one that reached a reader: a metric that is **itself a percentage** — gross margin, return
 * rate, discount rate — had its movement reported as a percentage *of* that percentage. A margin
 * going from 40% to 50% came back as `percent: "25.00"` and was printed behind a bare `%`, while
 * the insights engine described the identical movement as *"10.0 points"*. One movement, two
 * numbers, both labelled the same way.
 *
 * The others were latent but real: the subtraction ran on raw decimals with the currency stripped
 * off, so two currencies would subtract where `GrowthCalculator` refuses; and the flag saying which
 * direction is good news was accepted by the constructor, never stored, and never asked for, so
 * both clients re-derived favourability from hard-coded lists of metric ids.
 */
final class ChangeSemanticsTest extends TestCase
{
    // ─── A percentage of a percentage ─────────────────────────────────────────────────────

    /**
     * Forty to fifty is ten points, not twenty-five per cent.
     *
     * Both statements are arithmetically true of the same pair. Only one of them can be printed
     * behind a `%` without misleading the reader, and the product already chose points — that is
     * what `MarginCompression` says in the insight text about the same movement.
     */
    #[Test]
    public function a_margin_moving_from_forty_to_fifty_has_moved_ten_points(): void
    {
        $delta = Delta::between(
            Metric::ok(BigDecimal::of('50')),
            Metric::ok(BigDecimal::of('40')),
            MetricRegistry::get('margin_percent'),
        );

        self::assertTrue($delta->points->isAvailable(), 'a percentage metric reports points');
        self::assertSame('10', (string) $delta->points->decimal());
        self::assertSame('up', $delta->direction);
    }

    /** And the relative figure is withheld, so no client can print it behind a bare per-cent sign. */
    #[Test]
    public function the_relative_change_of_a_percentage_metric_is_not_published(): void
    {
        $delta = Delta::between(
            Metric::ok(BigDecimal::of('50')),
            Metric::ok(BigDecimal::of('40')),
            MetricRegistry::get('margin_percent'),
        );

        self::assertFalse($delta->percent->isAvailable());
        self::assertSame(Unavailable::MEASURED_IN_POINTS, $delta->percent->reason);

        // What a reader actually sees, in both languages, and said once rather than twice: the
        // reason's own sentence is appended to by any detail passed beside it, and passing the
        // same statement as a detail printed it in duplicate.
        $payload = $delta->percent->jsonSerialize();

        self::assertSame(
            'This figure is a percentage, so its change is shown in percentage points.',
            $payload['detail'],
        );
        self::assertSame(
            'هذا الرقم نسبة مئوية، لذلك يُعرض تغيّره بنقاط مئوية.',
            $payload['detail_ar'],
        );
    }

    /**
     * A fall in points is still a fall.
     *
     * Direction has to survive the change of unit, because the arrow and the word beside it are how
     * the reader is told which way the figure went without relying on colour.
     */
    #[Test]
    public function a_margin_that_falls_reports_a_negative_points_movement(): void
    {
        $delta = Delta::between(
            Metric::ok(BigDecimal::of('31.5')),
            Metric::ok(BigDecimal::of('40')),
            MetricRegistry::get('margin_percent'),
        );

        self::assertSame('-8.5', (string) $delta->points->decimal());
        self::assertSame('down', $delta->direction);
    }

    /** A money metric is unaffected: its movement is still a relative percentage. */
    #[Test]
    public function a_money_metric_still_reports_a_relative_percentage(): void
    {
        $delta = Delta::between(
            Metric::ok(Money::of('150.000', 'KWD')),
            Metric::ok(Money::of('100.000', 'KWD')),
            MetricRegistry::get('revenue'),
        );

        self::assertTrue($delta->percent->isAvailable());
        self::assertSame('50.00', (string) $delta->percent->decimal());
        self::assertFalse($delta->points->isAvailable());

        // It is missing because the figure is no percentage, and must not be said to be one.
        $payload = $delta->points->jsonSerialize();

        self::assertSame(Unavailable::MEASURED_IN_POINTS, $payload['reason']);
        self::assertSame('This figure is not a percentage, so its change is not measured in percentage points.', $payload['detail']);
        self::assertSame('هذا الرقم ليس نسبة مئوية، فلا يُقاس تغيّره بالنقاط المئوية.', $payload['detail_ar']);
    }

    /** A count metric too, so the change is confined to the one value type it is about. */
    #[Test]
    public function a_count_metric_still_reports_a_relative_percentage(): void
    {
        $delta = Delta::between(
            Metric::ok(12),
            Metric::ok(10),
            MetricRegistry::get('order_count'),
        );

        self::assertTrue($delta->percent->isAvailable());
        self::assertSame('20.00', (string) $delta->percent->decimal());
    }

    /**
     * Called with no definition at all, nothing changes.
     *
     * Several call sites compare figures that are not registry metrics — a target against its
     * achievement, a saved analysis against its own earlier run. They must keep working.
     */
    #[Test]
    public function without_a_definition_the_behaviour_is_unchanged(): void
    {
        $delta = Delta::between(Metric::ok(BigDecimal::of('50')), Metric::ok(BigDecimal::of('40')));

        self::assertTrue($delta->percent->isAvailable());
        self::assertSame('25.00', (string) $delta->percent->decimal());
    }

    // ─── Two currencies do not subtract ───────────────────────────────────────────────────

    /**
     * `GrowthCalculator` refuses this pair outright. `Delta` subtracted them and labelled the
     * answer with whichever currency happened to be on the left.
     *
     * Not reachable through either call site today — both resolve one reporting currency first —
     * which is why it is a latent defect rather than a wrong figure on a screen. It is guarded
     * because the next caller will not know that.
     */
    #[Test]
    public function two_currencies_do_not_subtract(): void
    {
        $delta = Delta::between(
            Metric::ok(Money::of('100.000', 'SAR')),
            Metric::ok(Money::of('40.00', 'USD')),
        );

        self::assertFalse($delta->absolute->isAvailable());
        self::assertFalse($delta->percent->isAvailable());
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $delta->absolute->reason);
        self::assertSame('unknown', $delta->direction);
    }

    /** One currency on both sides subtracts exactly as before. */
    #[Test]
    public function one_currency_on_both_sides_subtracts(): void
    {
        $delta = Delta::between(
            Metric::ok(Money::of('100.000', 'KWD')),
            Metric::ok(Money::of('40.000', 'KWD')),
        );

        self::assertTrue($delta->absolute->isAvailable());
        self::assertSame('KWD', $delta->absolute->money()?->currency);
        self::assertSame('60.000', (string) $delta->absolute->decimal());
    }

    // ─── Which way is good news ───────────────────────────────────────────────────────────

    /**
     * The registry knows, and now says so in the payload.
     *
     * Seven metrics are declared `higherIsBetter: false`. Both clients used to decide for
     * themselves — the web correctly from the payload's `higher_is_better`, the handset from a
     * hard-coded pair of metric ids — so a rise in discounts was coloured as good news on a phone.
     */
    #[Test]
    public function a_rise_in_a_lower_is_better_metric_is_not_good_news(): void
    {
        $delta = Delta::between(
            Metric::ok(Money::of('500.000', 'KWD')),
            Metric::ok(Money::of('100.000', 'KWD')),
            MetricRegistry::get('discount_amount'),
        );

        self::assertSame('up', $delta->direction);
        self::assertFalse($delta->jsonSerialize()['favourable']);
    }

    #[Test]
    public function a_rise_in_a_higher_is_better_metric_is_good_news(): void
    {
        $delta = Delta::between(
            Metric::ok(Money::of('500.000', 'KWD')),
            Metric::ok(Money::of('100.000', 'KWD')),
            MetricRegistry::get('revenue'),
        );

        self::assertTrue($delta->jsonSerialize()['favourable']);
    }

    /**
     * A figure that held steady is neither good news nor bad.
     *
     * The payload said `true` — a verdict on a movement that did not happen. Both clients read a
     * null as "not stated" and draw the badge neutral, which is what a flat figure is.
     */
    #[Test]
    public function a_movement_that_did_not_happen_carries_no_verdict(): void
    {
        $flat = Delta::between(
            Metric::ok(Money::of('100.000', 'KWD')),
            Metric::ok(Money::of('100.000', 'KWD')),
            MetricRegistry::get('revenue'),
        );

        self::assertSame('flat', $flat->direction);
        self::assertNull($flat->jsonSerialize()['favourable']);

        $unknown = Delta::between(
            Metric::unavailable(Unavailable::NEVER_SYNCED),
            Metric::ok(Money::of('100.000', 'KWD')),
            MetricRegistry::get('revenue'),
        );

        self::assertSame('unknown', $unknown->direction);
        self::assertNull($unknown->jsonSerialize()['favourable']);
    }

    /** A fall in a lower-is-better metric is the good news. */
    #[Test]
    public function a_fall_in_a_lower_is_better_metric_is_good_news(): void
    {
        $delta = Delta::between(
            Metric::ok(Money::of('100.000', 'KWD')),
            Metric::ok(Money::of('500.000', 'KWD')),
            MetricRegistry::get('discount_amount'),
        );

        self::assertSame('down', $delta->direction);
        self::assertTrue($delta->jsonSerialize()['favourable']);
    }

    /**
     * Every metric the registry calls lower-is-better reports as much.
     *
     * The guard against the handset's hard-coded pair: whatever the registry declares, the payload
     * carries, so a client reading the payload cannot fall behind the registry again.
     */
    #[Test]
    public function every_lower_is_better_metric_says_so_in_its_payload(): void
    {
        $inverted = [];

        foreach (MetricRegistry::all() as $definition) {
            if ($definition->higherIsBetter === false) {
                $inverted[] = $definition->id;
            }
        }

        self::assertGreaterThanOrEqual(7, count($inverted), 'the registry still declares these');

        foreach ($inverted as $id) {
            $delta = Delta::between(Metric::ok(12), Metric::ok(10), MetricRegistry::get($id));

            self::assertFalse(
                $delta->jsonSerialize()['favourable'],
                "a rise in {$id} should not read as good news",
            );
        }
    }

    // ─── Three primitives, one answer about a negative baseline ───────────────────────────

    /**
     * `Delta` withholds a percentage over a negative baseline; so does `GrowthCalculator`.
     * `Reading::change()` divided by its absolute value and returned a number.
     *
     * Moving from a loss of 100 to a profit of 50 is not "150% growth" in any sense a reader would
     * take from it, and an insight sentence built on that figure says something untrue in prose,
     * which is harder to notice than a wrong badge.
     */
    #[Test]
    public function a_negative_baseline_has_no_percentage_in_any_of_the_three(): void
    {
        $reading = $this->app->make(Reading::class);

        self::assertNull($reading->change(BigDecimal::of('50'), BigDecimal::of('-100')));

        $delta = Delta::between(Metric::ok(BigDecimal::of('50')), Metric::ok(BigDecimal::of('-100')));

        self::assertFalse($delta->percent->isAvailable());
    }

    /** A zero baseline, which all three already refused, still has none. */
    #[Test]
    public function a_zero_baseline_still_has_no_percentage(): void
    {
        $reading = $this->app->make(Reading::class);

        self::assertNull($reading->change(BigDecimal::of('50'), BigDecimal::zero()));
    }

    /** An ordinary positive baseline is untouched. */
    #[Test]
    public function an_ordinary_baseline_still_reports_its_change(): void
    {
        $reading = $this->app->make(Reading::class);
        $change = $reading->change(BigDecimal::of('150'), BigDecimal::of('100'));

        self::assertNotNull($change);
        self::assertSame('50', (string) $change->toScale(0));
    }
}
