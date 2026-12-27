<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Commerce\BreakEvenPrice;
use App\Domain\Intelligence\Commerce\SellingFee;
use App\Domain\Intelligence\Economics\Contribution;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Money\Money;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The price at which a sale leaves nothing, under the fees of the contract it is sold by. */
final class BreakEvenPriceTest extends TestCase
{
    /** 120 sold, 40 the goods, 12 sending, 15 advertising and 15 % commission: 35 are left, and it breaks even at 67 / 0.85. */
    #[Test]
    public function the_example_of_the_specification(): void
    {
        $part = static fn (string $key, string $amount): Part => Part::known($key, $key, $key, Money::of($amount, 'SAR'));
        $left = Contribution::of(Metric::ok(Money::of('120', 'SAR')), [$part('goods', '40'), $part('fee', '18'), $part('delivery', '12'), $part('advertising', '15')]);

        $this->assertSame('35', (string) $left->amount->money()?->amount->strippedOfTrailingZeros());
        $this->assertStringStartsWith('29.1666', (string) $left->share->decimal());
        $price = BreakEvenPrice::of('67', [SellingFee::percent('commission', '15')]);
        $this->assertSame('78.8235', (string) $price?->withoutTax->toScale(4, RoundingMode::Down));
        $this->assertSame('78.83', (string) $price?->rounded(false, 2));
    }

    #[Test]
    public function the_tax_changes_the_price_only_where_the_fee_is_taken_of_it_too(): void
    {
        $ofAll = BreakEvenPrice::of('67', [SellingFee::percent('commission', '15')], '15');
        $ofNet = BreakEvenPrice::of('67', [SellingFee::percent('commission', '15', ofPriceWithTax: false)], '15');

        // 67 / (1 - 0.15 x 1.15), and 67 / 0.85 with the tax put on it.
        $this->assertSame(['80.9667', '93.1117'], [(string) $ofAll?->withoutTax->toScale(4, RoundingMode::Down), (string) $ofAll?->withTax->toScale(4, RoundingMode::Down)]);
        $this->assertSame(['78.8235', '90.6470'], [(string) $ofNet?->withoutTax->toScale(4, RoundingMode::Down), (string) $ofNet?->withTax->toScale(4, RoundingMode::Down)]);
    }

    #[Test]
    public function an_amount_for_each_sale_is_a_cost_like_the_others(): void
    {
        $this->assertSame('80.0000', (string) BreakEvenPrice::of('67', [SellingFee::percent('commission', '15'), SellingFee::fixed('listing', '1')])?->withoutTax->toScale(4));
        $this->assertSame('80.0000', (string) BreakEvenPrice::of('67', [SellingFee::percent('payment', '15', beside: '1')])?->withoutTax->toScale(4));
    }

    #[Test]
    public function two_providers_with_unlike_contracts_have_two_prices_for_the_same_goods(): void
    {
        $one = BreakEvenPrice::of('40', [SellingFee::percent('commission', '15')]);
        // Ten of a hundred up to 45 and five above, of the whole price: at 45 the fee falls, and 45 is enough where 44.44 already was.
        $other = BreakEvenPrice::of('40', [SellingFee::stepped('commission', [['from' => 0, 'percent' => 10], ['from' => 45, 'percent' => 5]])]);

        $this->assertSame(['47.0588', '44.4444'], [(string) $one?->withoutTax->toScale(4, RoundingMode::Down), (string) $other?->withoutTax->toScale(4, RoundingMode::Down)]);
    }

    #[Test]
    public function where_the_fee_falls_at_a_step_the_step_itself_can_be_the_price(): void
    {
        $fee = SellingFee::stepped('commission', [['from' => 0, 'percent' => 30], ['from' => 50, 'percent' => 10]]);

        // With 30 % it would take 57.14, which is above the step; from 50 on 10 % is taken and 45 are kept, more than 40.
        $this->assertSame('50.00', (string) BreakEvenPrice::of('40', [$fee])?->withoutTax->toScale(2));
    }

    #[Test]
    public function a_step_that_counts_for_what_lies_above_it_takes_the_lower_parts_as_before(): void
    {
        $fee = SellingFee::stepped('commission', [['from' => 0, 'percent' => 10], ['from' => 100, 'percent' => 20]], eachPart: true);

        // 10 of the first hundred and a fifth of the rest: 150 - 10 - 10 = 130.
        $this->assertSame('150.00', (string) BreakEvenPrice::of('130', [$fee])?->withoutTax->toScale(2));
    }

    #[Test]
    public function there_is_no_price_where_the_fees_take_all_of_it(): void
    {
        $this->assertNull(BreakEvenPrice::of('10', [SellingFee::percent('one', '60'), SellingFee::percent('other', '40')]));
        $this->assertNull(BreakEvenPrice::of('10', [SellingFee::percent('one', '95')], '10'));
    }

    #[Test]
    public function what_makes_no_sense_is_turned_away(): void
    {
        foreach ([static fn () => SellingFee::percent('x', '-1'), static fn () => SellingFee::stepped('x', [['from' => 5, 'percent' => 1]]), static fn () => BreakEvenPrice::of('-1', [])] as $odd) {
            try {
                $odd();
                $this->fail('It was taken.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
