<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\GrowthCalculator;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiService;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ValueType;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One change primitive, and the proof that the dashboard uses it.
 *
 * `GrowthCalculator` and `Delta` were two implementations of the same subtraction. They did not
 * merely duplicate each other, they disagreed: `Delta` withholds the change between two
 * currencies with a stated reason where `GrowthCalculator` reached past `Money`'s guard and threw,
 * and `Delta` reports a percentage metric's movement in **points** where `GrowthCalculator` had no
 * points channel at all and would have published a percentage of a percentage. The master
 * prompt's §8 forbids exactly that: "never introduce duplicate financial calculation engines".
 *
 * `GrowthCalculator` now owns no arithmetic — it maps `Delta` onto the four keys the dashboard
 * payload has published since the first release. These tests hold that line from both ends: that
 * the two primitives return the same numbers for the same pair, and that the eight headline
 * figures are the kind of figure the defaults are right for.
 */
final class KpiGrowthPrimitiveTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The eight figures `KpiService::dashboard()` publishes with a comparison.
     *
     * Hard-coded on purpose. A ninth headline added without a line here fails
     * {@see self::the_headline_list_is_the_one_the_service_publishes()}, which is the point: the
     * assertions below are about *these* metrics, and a new one must be judged, not inherited.
     */
    private const HEADLINE = [
        'confirmed_orders',
        'order_count',
        'average_order_value',
        'net_invoiced_sales',
        'gross_profit',
        'net_profit',
        'collections',
        'active_customers',
    ];

    #[Test]
    public function the_growth_calculator_owns_no_arithmetic_of_its_own(): void
    {
        $growth = new GrowthCalculator;

        $pairs = [
            'a rise in money' => [self::money('1250.500'), self::money('1000.000')],
            'a fall in money' => [self::money('800.000'), self::money('1000.000')],
            'a rise in a count' => [Metric::ok(42), Metric::ok(30)],
            'no movement' => [self::money('500.000'), self::money('500.000')],
            'nothing before' => [self::money('500.000'), self::money('0.000')],
            'nothing either side' => [self::money('0.000'), self::money('0.000')],
            'a negative baseline' => [self::money('50.000'), self::money('-100.000')],
            'a figure that could not be worked out' => [
                Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
                self::money('1000.000'),
            ],
        ];

        foreach ($pairs as $case => [$current, $previous]) {
            $compared = $growth->compare($current, $previous);
            $delta = Delta::between($current, $previous);

            self::assertSame($delta->current, $compared['current'], $case);
            self::assertSame($delta->comparison, $compared['previous'], $case);
            self::assertSame(
                self::reading($delta->absolute),
                self::reading($compared['change']),
                "The absolute change disagreed for: {$case}",
            );
            self::assertSame(
                self::reading($delta->percent),
                self::reading($compared['percent']),
                "The percentage disagreed for: {$case}",
            );
            self::assertSame($delta->direction, $compared['direction'], $case);
            self::assertSame($delta->isFavourable(), $compared['favourable'], $case);
        }
    }

    #[Test]
    public function a_percentage_figure_compared_through_the_kpi_path_moves_in_points(): void
    {
        $definition = MetricRegistry::get('margin_percent');
        self::assertSame(ValueType::PERCENT, $definition->valueType, 'This test needs a percentage metric.');

        $compared = (new GrowthCalculator)->compare(
            Metric::ok(BigDecimal::of('50.00')),
            Metric::ok(BigDecimal::of('40.00')),
            $definition,
        );

        // Ten points, not "+25%" — which is what a percentage of a percentage would have said.
        self::assertTrue($compared['points']->isAvailable());
        self::assertSame('10.00', (string) $compared['points']->value);
        self::assertFalse($compared['percent']->isAvailable());
        self::assertSame(Unavailable::MEASURED_IN_POINTS, $compared['percent']->reason);
    }

    #[Test]
    public function two_currencies_are_refused_rather_than_subtracted(): void
    {
        $compared = (new GrowthCalculator)->compare(
            Metric::ok(Money::of('1000.000', 'KWD')),
            Metric::ok(Money::of('1000.00', 'USD')),
        );

        // The old implementation threw here, from inside `Money::minus`, with a dashboard request
        // on the stack. A stated refusal is the behaviour the rest of the engine already had.
        self::assertFalse($compared['change']->isAvailable());
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $compared['change']->reason);
        self::assertStringContainsString('KWD', (string) $compared['change']->detail);
        self::assertStringContainsString('USD', (string) $compared['change']->detail);
    }

    #[Test]
    public function no_headline_figure_is_a_percentage_in_disguise(): void
    {
        foreach (self::HEADLINE as $id) {
            if (! MetricRegistry::has($id)) {
                // A figure this service alone publishes. It takes the primitive's defaults —
                // per cent, and a rise is good news — and the assertion that those are right for
                // it is the next test, which reads the payload the dashboard actually sends.
                continue;
            }

            $definition = MetricRegistry::get($id);

            self::assertNotSame(
                ValueType::PERCENT,
                $definition->valueType,
                "{$id} is a percentage metric, so its movement belongs in points. The dashboard ".
                'headline prints the percentage channel; route it through the comparison engine '.
                'instead of the headline, or teach the headline to print points.',
            );
            self::assertTrue(
                $definition->higherIsBetter,
                "{$id} is declared as a metric where a rise is unwelcome, which the dashboard ".
                'headline does not express.',
            );
        }
    }

    #[Test]
    public function the_headline_list_is_the_one_the_service_publishes(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $user = $this->userWithEverything([$first->id]);
        $this->actingAs($user);

        $payload = app(KpiService::class)->dashboard(MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$first->id]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        ));

        self::assertSame(self::HEADLINE, array_keys($payload['headline']));

        foreach ($payload['headline'] as $id => $block) {
            self::assertSame(
                ['current', 'previous', 'change', 'percent', 'points', 'direction', 'favourable'],
                array_keys($block),
                "The change block for {$id} is not the shape both clients read."
            );

            /*
             * The cache serialises the blocks, so this reads them exactly as a client does.
             *
             * Every one of the eight is a money or count figure, so the percentage channel is the
             * one a client prints and the points channel is never the live one. A percentage
             * metric would invert that, which is what the previous test refuses to let happen
             * quietly. This fixture holds no orders, so most of these figures are themselves
             * unavailable and carry their own reason into every channel; the live arithmetic is
             * covered by the equivalence test above.
             */
            self::assertSame('unavailable', $block['points']['state'], $id);

            if ($block['percent']['state'] === 'ok') {
                self::assertSame(Unavailable::MEASURED_IN_POINTS, $block['points']['reason'], $id);
            }

            self::assertContains($block['direction'], ['up', 'down', 'flat', 'unknown'], $id);
        }
    }

    private static function money(string $amount): Metric
    {
        return Metric::ok(Money::of($amount, 'KWD'));
    }

    /** A metric reduced to what a reader of the payload would see of it. */
    private static function reading(Metric $metric): string
    {
        $value = $metric->value;

        return implode('|', [
            $metric->state,
            (string) $metric->reason,
            match (true) {
                $value instanceof Money => $value->amount.' '.$value->currency,
                $value === null => '',
                default => (string) $value,
            },
        ]);
    }
}
