<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Commerce;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Chances\FindsChances;
use App\Models\ConnectSource;
use App\Models\StrategyOpportunity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SellsAndCosts;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** The stores together, beside each other, the marketplaces, and one article over all of them. */
final class WhereAndWhatIsSoldTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use SellsAndCosts;
    use ThingsOfTheWorld {
        ThingsOfTheWorld::look as findThings;
    }

    private ConnectSource $market;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShops();
        $this->market = $this->giveSource($this->accountOf($this->ours, 'invented_market'), $this->ours, 'marketplace', 'market-1');
        $this->everythingIsReadSince('2026-01-01');
    }

    /** One sale of 120 in the shop with its own delivery, one of 200 on the marketplace that takes 30 of it. */
    private function twoWaysOfSelling(): void
    {
        $this->sold('s-1', '120', ['country' => 'KW'], [['cost' => '40', 'total' => '120']]);
        $this->feeOf('ch-1', 's-1', '120', '3');
        $this->sold('m-1', '200', ['country' => 'BH'], [['cost' => '110', 'total' => '200']], $this->market);
        $this->takeIn($this->market, 'payouts', [
            ['key' => 'po-1', 'state' => 'paid', 'made_on' => '2026-05-20', 'amount' => '170', 'currency' => 'KWD', 'children' => ['payout_items' => [
                ['key' => 'a', 'kind' => 'charge', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '200', 'currency' => 'KWD'], ['key' => 'b', 'kind' => 'commission', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '-24', 'currency' => 'KWD'],
                ['key' => 'c', 'kind' => 'fulfilment', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '-6', 'currency' => 'KWD'],
            ]]],
            ['key' => 'po-2', 'state' => 'on_the_way', 'expected_on' => '2026-05-30', 'made_on' => '2026-05-28', 'amount' => '55', 'currency' => 'KWD'],
        ]);
        $this->tied($this->ours, '2026-05-01', '2026-06-14');
    }

    #[Test]
    public function the_first_page_says_what_each_store_sold_and_what_is_left_of_it(): void
    {
        $this->twoWaysOfSelling();
        $told = $this->opens('commerce.selling');

        $this->assertSame('320.000', $this->tiles($told)['store_sales']);
        $this->assertSame('2', $this->tiles($told)['store_order_count']);
        $stores = $this->rows($told, 'stores');
        $this->assertSame(['120.000', '200.000'], [$stores['store-'.$this->of['store']->id]['sales'], $stores['store-'.$this->market->id]['sales']]);
        $this->assertSame(['BH' => '200.000', 'KW' => '120.000'], collect($this->block($told, 'countries')['bars'])->mapWithKeys(static fn (array $one): array => [$one['key'] => self::short($one['value'])])->sortKeys()->all());
    }

    /** Of 120: 40 for the goods and 3 for the payment. Of 200: 110 for the goods, 24 commission, 6 for sending it out. */
    #[Test]
    public function channels_stand_beside_each_other_on_one_basis_and_each_with_its_own_costs(): void
    {
        $this->twoWaysOfSelling();
        $told = $this->opens('commerce.channels');
        $asked = array_column($this->block($told, 'beside')['questions'], 'values', 'key');
        [$shop, $market] = [$this->of['store']->id, $this->market->id];

        $this->assertSame(['~77.000', '60.000'], [self::short($asked['left'][$shop]), self::short($asked['left'][$market])]);
        $this->assertSame(['~64.17', '30.00'], [self::short($asked['left_share'][$shop]), self::short($asked['left_share'][$market])]);
        // The marketplace sold more, 200 against 120. What the shop left is estimated, so that nobody is told that it left more.
        $better = array_column($this->block($told, 'beside')['questions'], 'better', 'key');
        $this->assertSame([(string) $market, null, null], [$better['store_sales'], $better['left'], $better['left_share']]);
        $costs = $this->rows($told, 'taken_by_costs');
        $this->assertSame(['33.33', '55.00', '12.00'], [$costs['store-'.$shop]['goods'], $costs['store-'.$market]['goods'], $costs['store-'.$market]['marketplace_fee']]);
        // What nobody told of the shop is named, and not taken for nought.
        $this->assertStringContainsString('Delivery', $costs['store-'.$shop]['unknown']);
    }

    #[Test]
    public function a_marketplace_says_what_it_took_and_what_it_still_owes_and_a_store_of_ones_own_is_none(): void
    {
        $this->twoWaysOfSelling();
        $told = $this->opens('commerce.marketplaces');
        $rows = $this->rows($told, 'marketplaces');

        $this->assertSame(['store-'.$this->market->id], array_keys($rows));
        $this->assertSame(['200.000', '100.00', '170.000', '55.000'], array_values(array_intersect_key($rows['store-'.$this->market->id], array_flip(['sales', 'named', 'paid', 'coming']))));
        $kinds = $this->rows($told, 'fee_kinds');
        $this->assertSame(['-24.000', '-6.000'], [$kinds['commission']['amount'], $kinds['fulfilment']['amount']]);
    }

    /** One article is SKU A-1 in the shop, B-7 in the second and MK-9 on the marketplace. A person said that they are one. */
    #[Test]
    public function one_article_with_three_numbers_in_three_stores_is_one_line(): void
    {
        foreach ([[$this->of['store'], 'A-1', '100'], [$this->of['storeTwo'], 'B-7', '60'], [$this->market, 'MK-9', '40']] as [$store, $sku, $amount]) {
            $this->offers($store, 'art', ['sku' => $sku, 'barcode' => self::BAR_CODE, 'name' => 'Rose soap']);
            $this->sold('o-'.$sku, $amount, lines: [['product_key' => 'art', 'sku' => $sku, 'barcode' => self::BAR_CODE, 'name' => 'Rose soap', 'total' => $amount, 'cost' => '10']], in: $store);
        }

        $this->findThings($this->ours, 'product');
        $rows = $this->rows($this->opens('commerce.products'), 'articles');

        $this->assertCount(1, $rows);
        $this->assertSame(['Rose soap', '200.000', '3', '170.000', '100.00'], array_values(array_intersect_key(current($rows), array_flip(['article', 'sales', 'pieces', 'profit', 'known']))));
    }

    #[Test]
    public function a_thousand_articles_without_a_cost_are_told_by_their_sales_and_none_has_a_profit(): void
    {
        $lines = static fn (int $from): array => array_map(static fn (int $n): array => ['product_key' => 'p'.$n, 'sku' => 'S-'.$n, 'name' => 'Article '.$n, 'total' => '1'], range($from, $from + 99));

        foreach (range(0, 9) as $at) {
            $this->sold('o-'.$at, '100', lines: $lines($at * 100 + 1));
        }

        $this->findThings($this->ours, 'product');
        $told = $this->opens('commerce.products');

        $this->assertSame(1000, $this->block($told, 'articles')['all']);
        $this->assertSame('1000.000', $this->tiles($told)['store_article_sales']);
        $this->assertSame('none: nobody_recorded_it', $this->tiles($told)['store_article_profit']);
        $this->assertSame('none: nobody_recorded_it', current($this->rows($told, 'articles'))['profit']);
    }

    #[Test]
    public function what_is_left_is_told_to_nobody_who_may_not_see_profit(): void
    {
        $this->twoWaysOfSelling();
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE], [$this->books['ours']->id]);

        foreach (['commerce.selling', 'commerce.channels', 'commerce.products', 'commerce.prices'] as $view) {
            $told = $this->opens($view, by: $reader);
            $words = json_encode($told, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('"left"', $words, $view);
            $this->assertStringNotContainsString('"profit"', $words, $view);
            $this->assertStringNotContainsString('"cost"', $words, $view);
        }

        $this->assertNull($this->block($this->opens('commerce.channels', by: $reader), 'taken_by_costs'));
    }

    #[Test]
    public function twenty_orders_of_an_article_that_one_store_lacks_become_one_opportunity_with_a_first_check(): void
    {
        $this->offers($this->of['store'], 'art', ['sku' => 'A-1', 'name' => 'Rose soap']);
        $this->offers($this->of['storeTwo'], 'other', ['sku' => 'Z-1', 'name' => 'Towel']);

        foreach (range(1, 20) as $n) {
            $this->sold('a-'.$n, '5', lines: [['product_key' => 'art', 'sku' => 'A-1', 'name' => 'Rose soap', 'total' => '5']]);
        }

        $this->sold('b-1', '5', lines: [['product_key' => 'other', 'sku' => 'Z-1', 'name' => 'Towel', 'total' => '5']], in: 'storeTwo');
        $this->findThings($this->ours, 'product');

        $ideas = $this->rows($this->opens('commerce.channels'), 'elsewhere');
        $this->assertSame(['Rose soap'], array_column($ideas, 'about'));
        $this->assertStringContainsString($this->of['storeTwo']->name, current($ideas)['where']);
        $this->assertNotSame('', current($ideas)['first']);

        // The search of the company for opportunities finds it by itself, and once however often it looks.
        foreach ([0, 1] as $day) {
            $this->travel($day)->days();

            foreach (app(Turns::class)->due($this->ours) as $one) {
                if ($one['part']->name() === FindsChances::NAME) {
                    $this->assertSame('done', app(Turns::class)->take((int) $this->ours->id, FindsChances::NAME, $one['slot'])?->came_to['state']);
                }
            }
        }

        $found = $this->unattended($this->ours, static fn () => StrategyOpportunity::query()->whateverItNeeds()->where('idea', 'sell_in_another_store')->get());
        $this->assertCount(1, $found);
        $this->assertSame((int) $this->ours->id, (int) $found[0]->legal_entity_id);
        $this->assertStringContainsString('Rose soap', $found[0]->titled['en']);
    }

    /** Most orders are of Kuwait. Twenty of Saudi Arabia came by themselves in a month, after one in the month before. */
    #[Test]
    public function a_country_that_begins_to_order_by_itself_is_told_and_the_usual_one_is_not(): void
    {
        $this->sold('before', '5', ['country' => 'SA', 'placed_at' => '2026-04-10T09:00:00Z']);

        foreach (range(1, 40) as $n) {
            $this->sold('o'.$n, '5', ['country' => $n <= 21 ? 'KW' : 'SA']);
        }

        $this->assertSame([], $this->rows($this->opens('commerce.channels'), 'elsewhere'), 'Nineteen are not twenty.');
        $this->sold('o41', '5', ['country' => 'SA']);
        // The clock of a test stands still, and an answer is kept until something came in after it.
        Cache::flush();
        $ideas = $this->rows($this->opens('commerce.channels'), 'elsewhere');

        $this->assertSame(['Saudi Arabia'], array_column($ideas, 'about'));
        $this->assertStringContainsString('20', current($ideas)['seen']);
    }
}
