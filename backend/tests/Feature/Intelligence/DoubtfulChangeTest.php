<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Analytics\Kpi\GrowthCalculator;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A change is as sure as the less sure of the two figures it was worked out from.
 *
 * The quantity on invoices reads three times the truth where the cost of a sale is counted beside the
 * sale. While such lines are being read again, one month is measured and the month beside it is not, and
 * the change between the two was published as a measurement: a fall of two thirds that nobody sold.
 */
final class DoubtfulChangeTest extends TestCase
{
    #[Test]
    public function a_change_from_an_estimate_is_an_estimate_and_says_which_period_it_owes_that_to(): void
    {
        $now = Metric::ok(BigDecimal::of('100'));
        $before = $this->units('120', unclassified: 3, classified: 37);

        $delta = Delta::between($now, $before, MetricRegistry::get('returned_qty'));

        foreach (['absolute' => '-20', 'percent' => '-16.67'] as $channel => $value) {
            $figure = $delta->{$channel};

            self::assertSame(Metric::ESTIMATED, $figure->state, $channel);
            self::assertSame($value, $figure->decimal(), 'the arithmetic stands, and nothing is corrected by a factor');
            self::assertStringStartsWith('The figure it is compared with is an estimate', (string) $figure->basis);
            self::assertStringContainsString('3 of the 40 invoice lines', (string) $figure->basis);
            self::assertStringStartsWith('الرقم المقارَن به تقديري', (string) $figure->basisAr);
            self::assertSame(3, $figure->meta[CommercialBasis::UNCLASSIFIED]);
        }

        // The channel that was never filled keeps its own reason and does not become a figure.
        self::assertSame(Unavailable::MEASURED_IN_POINTS, $delta->points->reason);
    }

    #[Test]
    public function the_way_a_doubtful_quantity_moved_is_no_news_of_either_kind(): void
    {
        $doubtful = $this->units('120', unclassified: 3, classified: 37);
        $sure = Metric::ok(BigDecimal::of('100'));
        $returned = MetricRegistry::get('returned_qty');

        self::assertNull(Delta::between($sure, $doubtful, $returned)->isFavourable());
        self::assertNull(Delta::between($doubtful, $sure, $returned)->isFavourable());

        // Between two measured months fewer returns are good news, as the registry says.
        self::assertTrue(Delta::between($sure, Metric::ok(BigDecimal::of('120')), $returned)->isFavourable());
    }

    #[Test]
    public function two_estimates_say_both_reasons_and_the_same_reason_once(): void
    {
        $three = $this->units('120', unclassified: 3, classified: 37);
        $one = $this->units('90', unclassified: 1, classified: 9);

        $apart = (string) Delta::between($three, $one)->percent->basis;
        self::assertStringContainsString('This period: 3 of the 40', $apart);
        self::assertStringContainsString('The other period: 1 of the 10', $apart);

        $alike = (string) Delta::between($three, $this->units('90', unclassified: 3, classified: 37))->percent->basis;
        self::assertSame(1, substr_count($alike, '3 of the 40'));
    }

    #[Test]
    public function a_change_from_a_withheld_quantity_is_withheld_in_the_words_of_that_quantity(): void
    {
        $withheld = $this->units('300', unclassified: 30, classified: 7);
        self::assertSame(Unavailable::LINES_NOT_CLASSIFIED, $withheld->reason, 'this test needs a withheld quantity');

        $delta = Delta::between(Metric::ok(BigDecimal::of('100')), $withheld);

        foreach (['absolute', 'percent', 'points'] as $channel) {
            self::assertFalse($delta->{$channel}->isAvailable(), $channel);
            self::assertSame(Unavailable::LINES_NOT_CLASSIFIED, $delta->{$channel}->reason);
            self::assertSame($withheld->detail, $delta->{$channel}->detail);
            self::assertSame($withheld->detailAr, $delta->{$channel}->detailAr);
        }

        self::assertSame('unknown', $delta->direction);
    }

    #[Test]
    public function a_basis_the_clients_name_stays_a_code_and_the_verdict_on_money_stands(): void
    {
        $about = Metric::estimated(Money::of('120.000', 'KWD'), 'current_standard_cost');
        $compared = (new GrowthCalculator)->compare($about, Metric::ok(Money::of('100.000', 'KWD')));

        self::assertSame(Metric::ESTIMATED, $compared['percent']->state);
        self::assertSame('current_standard_cost', $compared['percent']->basis);
        self::assertTrue($compared['favourable'], 'an amount that was approximated still went the way it went');
    }

    #[Test]
    public function two_measured_figures_still_give_a_measured_change(): void
    {
        $delta = Delta::between(Metric::ok(BigDecimal::of('110')), Metric::ok(BigDecimal::of('100')));

        self::assertSame(Metric::OK, $delta->percent->state);
        self::assertSame('10.00', $delta->percent->decimal());
        self::assertNull($delta->percent->basis);
    }

    private function units(string $sum, int $unclassified, int $classified): Metric
    {
        return CommercialBasis::decide(Metric::ok(BigDecimal::of($sum)), [
            CommercialBasis::UNCLASSIFIED => $unclassified,
            CommercialBasis::CLASSIFIED => $classified,
        ]);
    }
}
