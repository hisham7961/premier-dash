<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Commerce;

use App\Domain\Fabric\Intake\Persons;
use App\Models\LegalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SellsAndCosts;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** What an article is offered for, what came back, who buys again, what is bought together, and what the catalogue lacks. */
final class PricesAndWhoComesBackTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use SellsAndCosts;
    use ThingsOfTheWorld {
        ThingsOfTheWorld::look as findThings;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShops();
        $this->everythingIsReadSince('2024-01-01');
    }

    private function named(LegalEntity $company, string $somebody): string
    {
        return $this->unattended($company, fn (): string => app(Persons::class)->digest((int) $company->id, 'customer', $somebody.'@example.test'));
    }

    /** A cost of 40 and a fee of 20 of a hundred: 50 without tax is the price at which nothing is left. At 40 a fifth goes to the fee and nothing pays for it. */
    #[Test]
    public function a_price_is_told_beside_its_cost_its_fees_and_the_price_at_which_nothing_is_left(): void
    {
        $this->offers($this->of['store'], 'art', ['price' => '100', 'was_price' => '120', 'is_tax_inside' => false]);
        $this->offers($this->of['storeTwo'], 'art', ['price' => '40', 'is_tax_inside' => false]);
        $this->sold('1', '100', lines: [['product_key' => 'art', 'sku' => null, 'name' => 'Article art', 'cost' => '40', 'total' => '100']]);
        $this->feeOf('ch-1', '1', '100', '20');
        $this->findThings($this->ours, 'product');
        $this->tied($this->ours, '2026-05-01', '2026-06-14');

        $told = $this->opens('commerce.prices');
        $row = collect($this->rows($told, 'price_list'))->firstWhere('store', $this->of['store']->name);

        $this->assertSame(['100.000', '40.000', '20.00', '50.000', '40.00'], [$row['price'], $row['cost'], $row['fees'], $row['even'], $row['margin']]);
        // The second store told no fee, and none is taken for nought.
        $second = collect($this->rows($told, 'price_list'))->firstWhere('store', $this->of['storeTwo']->name);
        $this->assertStringStartsWith('none', $second['margin']);
        $this->assertSame('1', $this->tiles($told)['reduced']);
    }

    #[Test]
    public function a_code_says_what_it_gave_away_once_and_a_bundle_that_nobody_can_measure_says_so(): void
    {
        $this->sold('1', '80', ['coupon' => 'SPRING', 'goods' => '100', 'reduction' => '20'], [['cost' => '50', 'unit_price' => '100', 'reduction' => '20', 'total' => '80']]);
        $this->sold('2', '100', ['goods' => '100', 'reduction' => '0'], [['cost' => '50', 'total' => '100']]);
        $this->takeIn($this->of['store'], 'promotions', [
            ['key' => 'p1', 'code' => 'spring', 'name' => 'Spring', 'kind' => 'percent', 'value' => '20', 'starts_at' => '2026-05-01T00:00:00Z', 'ends_at' => '2026-05-31T00:00:00Z', 'is_platform_paid' => false],
            ['key' => 'p2', 'name' => 'Three for two', 'kind' => 'bundle', 'starts_at' => '2026-04-01T00:00:00Z'], ['key' => 'p3', 'name' => 'Of last year', 'kind' => 'gift', 'starts_at' => '2025-04-01T00:00:00Z', 'ends_at' => '2025-05-01T00:00:00Z'],
        ]);

        $told = $this->opens('commerce.prices');
        $this->assertSame('20.000', $this->tiles($told)['store_reductions']);
        $code = current($this->rows($told, 'offers'));
        $this->assertSame(['spring', '1', '80.000', '20.000', '~30.000'], [$code['code'], $code['orders'], $code['sales'], $code['given'], $code['left']]);
        $offers = array_column($this->rows($told, 'promotions'), null, 'offer');
        $this->assertSame(['Spring', 'Three for two'], collect($offers)->keys()->sort()->values()->all());
        $this->assertSame(['20.00', 'The company', '1'], [$offers['Spring']['worth'], $offers['Spring']['pays'], $offers['Spring']['orders']]);
        $this->assertSame(['Not told', 'none: no_source_tells_it'], [$offers['Three for two']['pays'], $offers['Three for two']['orders']]);
    }

    #[Test]
    public function what_came_back_is_told_by_its_reason_its_stage_and_whether_it_can_be_sold_again(): void
    {
        $this->sold('1', '50', lines: [['quantity' => 2, 'total' => '50', 'returned_quantity' => 1]]);
        $this->sold('2', '30', lines: [['total' => '30']]);
        $this->sold('3', '30', ['state' => 'cancelled', 'cancel_reason' => 'out_of_stock'], [['total' => '30']]);
        $back = static fn (string $key, string $order, array $as): array => ['key' => $key, 'order_key' => $order, 'kind' => 'return', 'currency' => 'KWD', 'made_at' => '2026-05-20T09:00:00Z', ...$as];
        $this->takeIn($this->of['store'], 'returns', [$back('r1', '1', ['stage' => 'refunded', 'reason' => 'too_small', 'amount' => '25', 'is_restocked' => true]), $back('r2', '2', ['stage' => 'asked', 'amount' => '30', 'is_restocked' => false]), $back('r3', '2', ['stage' => 'asked', 'reason' => 'too_small', 'amount' => '30'])]);

        $told = $this->opens('commerce.returns');
        $reasons = $this->rows($told, 'reasons');
        $this->assertSame(['number' => '2', 'share' => '66.67', 'shelf' => '1', 'gone' => '0'], array_intersect_key($reasons['reason-too_small'], array_flip(['number', 'share', 'shelf', 'gone'])));
        $this->assertSame(['1', '1'], [$reasons['reason-none']['number'], $reasons['reason-none']['gone']]);
        $this->assertSame(['why-out_of_stock'], array_column($this->block($told, 'cancelled')['bars'], 'key'));
        $this->assertSame(['asked' => '2', 'refunded' => '1'], collect($this->block($told, 'stages')['parts'])->mapWithKeys(static fn (array $one): array => [$one['key'] => self::short($one['value'])])->sortKeys()->all());
    }

    /** Ten began in January 2025: four of them ordered again in February, and two in April. Each first order was 10 and each later one 5. */
    private function tenWhoBeganInJanuary(): void
    {
        foreach (range(1, 10) as $n) {
            $who = $this->named($this->ours, 'person'.$n);
            $this->sold('j'.$n, '10', ['customer' => $who, 'placed_at' => '2025-06-10T09:00:00Z', 'is_first_order' => true]);
            $n <= 4 && $this->sold('f'.$n, '5', ['customer' => $who, 'placed_at' => '2025-07-12T09:00:00Z', 'is_first_order' => false]);
            $n <= 2 && $this->sold('a'.$n, '5', ['customer' => $who, 'placed_at' => '2025-10-15T09:00:00Z', 'is_first_order' => false]);
        }
    }

    #[Test]
    public function those_who_began_in_one_month_are_followed_from_month_to_month(): void
    {
        $this->tenWhoBeganInJanuary();
        $row = $this->block($this->opens('commerce.customers'), 'cohorts')['rows'][0];

        $this->assertSame(['2025-06-01', 10], [$row['began'], $row['number']]);
        $this->assertSame(['40.00', '0.00', '0.00', '20.00'], array_map(self::short(...), array_slice($row['values'], 0, 4)));
    }

    /** Ten bought once in April, and no store says whether it was their first time. */
    #[Test]
    public function whoever_no_store_calls_new_was_first_seen_then_and_may_have_bought_before(): void
    {
        foreach (range(1, 10) as $n) {
            $this->sold('a'.$n, '10', ['customer' => $this->named($this->ours, 'person'.$n), 'placed_at' => '2026-04-10T09:00:00Z']);
        }

        $told = $this->block($this->opens('commerce.customers'), 'cohorts');
        $this->assertSame(['2026-04-01', 10, '~0.00'], [$told['rows'][0]['began'], $told['rows'][0]['number'], self::short($told['rows'][0]['values'][0])]);
        $this->assertSame('Of 10 of 10 customers no store says whether they had bought before.', $told['rows'][0]['values'][0]['basis']);
        $this->assertStringStartsWith('Of those first seen in a month', self::short($told['says']));
        $this->assertSame('~0.00', $this->tiles($this->opens('commerce.customers', ['start' => '2026-04-01', 'end' => '2026-04-30']))['again']);
    }

    #[Test]
    public function a_customer_whose_store_says_it_was_not_the_first_order_came_back(): void
    {
        foreach (range(1, 4) as $n) {
            $this->sold('a'.$n, '10', ['customer' => $this->named($this->ours, 'person'.$n), 'is_first_order' => $n > 3]);
        }

        $this->assertSame(['4', '1', '75.00'], array_values(array_intersect_key($this->tiles($this->opens('commerce.customers')), array_flip(['store_customers', 'store_new_customers', 'again']))));
    }

    /** After 3 months 10 × 10 + 4 × 5 = 120, so 12 for each. After 6 months 130, so 13. A year has not passed yet. */
    #[Test]
    public function what_a_customer_comes_to_is_told_over_a_time_everybody_in_it_had(): void
    {
        $this->tenWhoBeganInJanuary();
        $rows = $this->rows($this->opens('commerce.customers'), 'worth');

        $this->assertSame(['each' => '12.000', 'orders' => '1.4', 'again' => '40.00', 'customers' => '10'], array_diff_key($rows['after-3'], ['after' => 1]));
        $this->assertSame(['13.000', '1.6', '40.00'], [$rows['after-6']['each'], $rows['after-6']['orders'], $rows['after-6']['again']]);
        $this->assertSame(['none: insufficient_history', '0'], [$rows['after-12']['each'], $rows['after-12']['customers']]);
    }

    #[Test]
    public function one_person_in_two_companies_is_two_customers_and_nothing_of_the_other_is_told(): void
    {
        $theirs = $this->sources($this->theirs);
        $this->sold('1', '10', ['customer' => $this->named($this->ours, 'layla')]);
        $this->sold('1', '90', ['customer' => $this->named($this->theirs, 'layla')], in: $theirs['store']);
        $this->sold('2', '90', ['customer' => $this->named($this->theirs, 'layla')], in: $theirs['store']);

        $told = $this->opens('commerce.customers');
        $this->assertSame(['1', '~0.00'], [$this->tiles($told)['store_customers'], $this->tiles($told)['again']]);
        // The store never says who is new, so nobody is called that, and whether she had bought before is not known.
        $this->assertSame('none: nobody_recorded_it', $this->tiles($told)['store_new_customers']);
        $this->assertStringNotContainsString('layla', json_encode($told, JSON_THROW_ON_ERROR));
        $this->assertNotSame($this->named($this->ours, 'layla'), $this->named($this->theirs, 'layla'));
        // Two companies of one owner beside each other: still two, and neither came back.
        $this->sold('9', '20', ['customer' => $this->named($this->ownBooks, 'layla')], in: $this->sources($this->ownBooks)['store']);
        $both = $this->opens('commerce.customers', ['companies' => $this->ours->id.','.$this->ownBooks->id, 'currency' => 'KWD'], $this->owner);
        $this->assertSame(['2', '~0.00'], [$this->tiles($both)['store_customers'], $this->tiles($both)['again']]);
    }

    /**
     * Of 20 orders 6 have soap and towel, 2 soap alone, 12 something else. Both in 30 of a hundred, all 6 with a towel have
     * soap too, and by chance it would have been 8 × 6 / 20 = 2.4 orders: 2.5 times as many.
     */
    #[Test]
    public function what_is_bought_together_is_told_with_how_often_and_nothing_is_advised_from_few(): void
    {
        $line = static fn (string $key): array => ['product_key' => $key, 'sku' => $key, 'name' => 'Article '.$key, 'total' => '5'];

        foreach (['soap', 'towel', 'lamp', 'cup'] as $one) {
            $this->offers($this->of['store'], $one, ['sku' => $one]);
        }

        foreach (range(1, 19) as $n) {
            $this->sold('o'.$n, '10', lines: match (true) {
                $n <= 6 => [$line('soap'), $line('towel'), [...$line('cup'), 'is_gift' => true, 'total' => '0']], $n <= 8 => [$line('soap')], default => [$line('lamp')],
            });
        }

        $this->findThings($this->ours, 'product');
        $few = $this->rows($this->opens('commerce.products'), 'together');
        $this->assertCount(1, $few);
        $this->assertSame('Too little to say', current($few)['verdict']);

        $this->sold('o20', '5', lines: [$line('lamp')]);
        $pair = current($this->rows($this->opens('commerce.products'), 'together'));
        $this->assertSame(['6', '30.00', '100.00', '2.5', 'Worth a look'], [$pair['both'], $pair['support'], $pair['confidence'], $pair['lift'], $pair['verdict']]);
    }

    #[Test]
    public function an_article_lacks_only_what_its_store_speaks_of(): void
    {
        $one = static fn (string $key, array $as): array => ['key' => $key, 'product_key' => $key, 'name' => 'Article '.$key, 'state' => 'live', 'currency' => 'KWD', ...$as];
        $this->takeIn($this->of['store'], 'listings', [
            $one('a', ['sku' => 'A', 'price' => '5', 'has_picture' => true, 'stock' => 4, 'weight_grams' => 100, 'barcode' => self::BAR_CODE]), $one('b', ['sku' => 'B', 'price' => '0', 'has_picture' => false, 'stock' => 0]), $one('c', ['sku' => 'B', 'price' => '7', 'has_picture' => true, 'stock' => 3, 'state' => 'hidden']),
        ]);
        $this->takeIn($this->of['storeTwo'], 'listings', [$one('a', ['sku' => 'A', 'price' => '5', 'weight_grams' => 900, 'barcode' => self::BAR_CODE])]);
        $this->findThings($this->ours, 'product');

        $told = $this->opens('commerce.catalogue');
        $gaps = collect($this->block($told, 'gaps')['bars'])->mapWithKeys(static fn (array $one): array => [$one['key'] => self::short($one['value'])])->all();
        $this->assertSame(['sku_twice' => '2', 'unlike' => '2', 'no_price' => '1', 'empty' => '1', 'hidden' => '1', 'no_picture' => '1'], array_intersect_key($gaps, array_flip(['sku_twice', 'unlike', 'no_price', 'empty', 'hidden', 'no_picture'])));
        // Neither store ever says whether an article is described, so none is without words.
        $this->assertArrayNotHasKey('no_words', $gaps);
        $only = $this->opens('commerce.catalogue', ['state' => 'no_price']);
        $this->assertSame(1, $this->block($only, 'gap_articles')['all']);
    }
}
