<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Identity;

use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Identity\Joined;
use App\Models\FabricEntityLink;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** What a rule may link by itself, what it only asks, and that nothing equal joins two companies or two stores. */
final class WhichThingsAreOneTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->openTheEnterprise();
    }

    #[Test]
    public function an_order_an_article_and_a_customer_that_are_equal_in_two_companies_are_two_of_each(): void
    {
        foreach ([$this->ours, $this->ownBooks] as $company) {
            $store = $this->sources($company)['store'];
            $this->offers($store, 'p1', ['sku' => self::SAME_ARTICLE, 'barcode' => self::BAR_CODE]);
            $this->sells($store, self::SAME_ORDER, ['customer' => $this->customerOf($company, self::SAME_CUSTOMER)]);
        }

        foreach (['product', 'order', 'customer'] as $kind) {
            $this->look($this->ours, $kind);
            $this->look($this->ownBooks, $kind);
            [$ours, $own] = [array_values($this->hanging($this->ours, $kind)), array_values($this->hanging($this->ownBooks, $kind))];

            $this->assertCount(1, $ours, $kind);
            $this->assertCount(1, $own, $kind);
            $this->assertNotSame($ours, $own, $kind);
        }

        $this->assertSame(0, DB::table('fabric_entity_links')->where('state', 'proposed')->count(), 'and nobody is asked whether they are one');
        // The database holds it, whoever writes: a source of one company hangs on no thing of the other.
        $this->expectExceptionMessage('fabric_entity_links_of_its_source');
        DB::table('fabric_entity_links')->insert(['legal_entity_id' => $this->ownBooks->id, 'kind' => 'order', 'fabric_entity_id' => array_values($this->hanging($this->ownBooks, 'order'))[0], 'origin' => 'source:'.$this->sources($this->ours)['store']->id, 'connect_source_id' => $this->sources($this->ours)['store']->id,
            'key' => 'x', 'state' => 'linked', 'way' => 'number', 'rule' => 'first_told', 'sureness' => 'certain', 'mark' => str_repeat('0', 32)]);
    }

    #[Test]
    public function one_order_number_in_two_stores_of_a_company_is_two_orders_while_an_article_and_a_customer_are_one(): void
    {
        $of = $this->sources($this->ours);

        foreach (['store', 'storeTwo'] as $store) {
            $this->offers($of[$store], 'p-'.$store, ['sku' => self::SAME_ARTICLE, 'name' => 'Rose cream 50 ml']);
            $this->sells($of[$store], self::SAME_ORDER, ['customer' => $this->customerOf($this->ours, self::SAME_CUSTOMER)]);
        }

        array_map(fn (string $kind) => $this->look($this->ours, $kind), ['product', 'order', 'customer']);

        $this->assertNotSame($this->thingOf($this->ours, 'order', $of['store'], self::SAME_ORDER), $this->thingOf($this->ours, 'order', $of['storeTwo'], self::SAME_ORDER));
        $this->assertCount(0, $this->questions($this->ours));

        $this->assertSame($this->thingOf($this->ours, 'product', $of['store'], 'p:p-store'), $this->thingOf($this->ours, 'product', $of['storeTwo'], 'p:p-storeTwo'));
        $linked = $this->questions($this->ours, FabricEntityLink::LINKED)->firstWhere('key', 'p:p-storeTwo');
        $this->assertSame(['code', 'same_sku', 1, 'certain'], [$linked->way, $linked->rule, $linked->rule_version, $linked->sureness]);
        $this->assertEqualsCanonicalizing(['code' => 'same_sku', 'ours' => 'abc', 'theirs' => 'abc'], $linked->evidence[0]);

        $noor = $this->customerOf($this->ours, self::SAME_CUSTOMER);
        $this->assertNotNull($this->thingOf($this->ours, 'customer', $of['store'], $noor));
        $this->assertSame($this->thingOf($this->ours, 'customer', $of['store'], $noor), $this->thingOf($this->ours, 'customer', $of['storeTwo'], $noor));
        $this->assertNull(DB::table('fabric_entities')->where('kind', 'customer')->value('name'), 'a customer is a number');
    }

    #[Test]
    public function a_sku_that_stands_twice_on_one_side_is_only_asked_about(): void
    {
        $of = $this->sources($this->ours);
        $this->offers($of['store'], 'p1', ['sku' => 'ABC', 'name' => 'Rose cream']);
        $this->offers($of['store'], 'p2', ['sku' => 'abc ', 'name' => 'Lemon soap']);
        $this->offers($of['storeTwo'], 'q1', ['sku' => 'ABC', 'name' => 'Blue candle']);
        $came = $this->look($this->ours, 'product');

        $this->assertCount(3, array_unique($this->hanging($this->ours, 'product')));
        $this->assertSame(2, $came->proposed);

        foreach ($this->questions($this->ours) as $question) {
            $this->assertSame(['same_sku', 'likely', [['code' => 'stands_more_than_once']]], [$question->rule, $question->sureness, $question->against]);
        }

        $again = $this->look($this->ours, 'product');
        $this->assertSame([0, 0, 0, 0], [$again->linked, $again->joined, $again->proposed, $again->withdrawn], 'a second look changes nothing');
    }

    #[Test]
    public function a_bar_code_joins_only_where_its_check_digit_is_right_and_nothing_speaks_against_it(): void
    {
        $of = $this->sources($this->ours);
        $this->offers($of['store'], 'p1', ['barcode' => self::BAR_CODE, 'name' => 'Rose cream']);
        $this->offers($of['storeTwo'], 'q1', ['barcode' => '0'.self::BAR_CODE, 'name' => 'Night balm']);
        $this->offers($of['store'], 'p2', ['barcode' => '9501101530004', 'name' => 'Lemon soap']);
        $this->offers($of['storeTwo'], 'q2', ['barcode' => '9501101530004', 'name' => 'Blue candle']);
        // One SKU, two bar codes that both hold: somebody used it twice.
        $this->offers($of['store'], 'p3', ['sku' => 'SER-9', 'barcode' => '4006381333931', 'name' => 'Green tea']);
        $this->offers($of['storeTwo'], 'q3', ['sku' => 'SER-9', 'barcode' => '5012345678900', 'name' => 'Oak table']);
        $this->look($this->ours, 'product');
        $hangs = $this->hanging($this->ours, 'product');
        [$one, $two] = ['source:'.$of['store']->id.'|p:', 'source:'.$of['storeTwo']->id.'|p:'];

        $this->assertSame($hangs[$one.'p1'], $hangs[$two.'q1']);
        $this->assertNotSame($hangs[$one.'p2'], $hangs[$two.'q2']);
        $this->assertNotSame($hangs[$one.'p3'], $hangs[$two.'q3']);
        $this->assertSame([['same_sku', ['bar_code_differs']]], $this->questions($this->ours)->map(static fn (FabricEntityLink $one): array => [$one->rule, array_column($one->against, 'code')])->all());
    }

    #[Test]
    public function a_name_is_a_question_and_says_what_speaks_against_it(): void
    {
        $of = $this->sources($this->ours);
        $this->offers($of['store'], 'p1', ['name' => 'Rose night cream 50 ml', 'price' => '5']);
        $this->offers($of['storeTwo'], 'q1', ['name' => 'Rose Night-Cream 100 ml', 'price' => '9']);
        $this->look($this->ours, 'product');
        $question = $this->questions($this->ours)->sole();

        $this->assertSame(['rule', 'like_name', 'weak'], [$question->way, $question->rule, $question->sureness]);
        $this->assertSame(['size_differs', 'price_differs'], array_column($question->against, 'code'));
        $this->assertCount(2, array_unique($this->hanging($this->ours, 'product')));
    }

    #[Test]
    public function what_stands_in_odoo_is_found_by_its_code_and_two_articles_of_one_account_never_become_one(): void
    {
        $books = $this->mirror('ours');
        [$cream, $soap] = [$books->product('Rose cream'), $books->product('Lemon soap')];
        DB::table('products')->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->where('odoo_id', $cream)->update(['default_code' => 'ABC']);
        DB::table('products')->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->where('odoo_id', $soap)->update(['barcode' => self::BAR_CODE]);
        $of = $this->sources($this->ours);
        // One article of the store carries the SKU of the one and the bar code of the other.
        $this->offers($of['store'], 'p1', ['sku' => 'ABC', 'barcode' => self::BAR_CODE, 'name' => 'Something else']);
        $this->look($this->ours, 'product');
        $odoo = 'odoo:'.$this->books['ours']->odoo_connection_id;
        $hangs = $this->hanging($this->ours, 'product');

        $this->assertCount(2, $hangs, 'the article of the store and one of the two');
        $this->assertCount(1, array_filter(array_keys($hangs), static fn (string $key): bool => str_starts_with($key, $odoo)));
        $this->assertSame(['two_in_one_origin'], array_column($this->questions($this->ours)->sole()->against, 'code'));
    }

    #[Test]
    public function an_order_the_mirror_names_is_one_with_it_unless_two_stores_have_the_number_or_the_amounts_differ(): void
    {
        $of = $this->sources($this->ours);
        $books = $this->mirror('ours');
        $named = function (string $ref, string $total) use ($books): string {
            $order = $books->order('S'.$ref, '2026-03-02', []);
            DB::table('sales_orders')->where('id', $order->id)->update(['client_order_ref' => $ref, 'amount_total' => $total, 'currency_code' => 'KWD']);

            return (string) $order->odoo_id;
        };
        [$clear, $twice, $other] = [$named('#2001', '12.5'), $named('1001', '12.5'), $named('2002', '99')];
        array_map(fn (string $key) => $this->sells($of['store'], $key), ['2001', '1001', '2002']);
        $this->sells($of['storeTwo'], '1001');
        $this->look($this->ours, 'order');
        $odoo = 'odoo:'.$this->books['ours']->odoo_connection_id;

        $this->assertNotNull($this->thingOf($this->ours, 'order', $odoo, $clear));
        $this->assertSame($this->thingOf($this->ours, 'order', $of['store'], '2001'), $this->thingOf($this->ours, 'order', $odoo, $clear));
        $this->assertNull($this->thingOf($this->ours, 'order', $odoo, $twice));
        $this->assertNull($this->thingOf($this->ours, 'order', $odoo, $other));
        $this->assertEqualsCanonicalizing(['stands_more_than_once', 'stands_more_than_once', 'amount_differs'], array_merge(...$this->questions($this->ours)->map(static fn (FabricEntityLink $one): array => array_column($one->against, 'code'))->all()));
    }

    #[Test]
    public function a_customer_is_found_in_odoo_by_their_address_and_only_their_number_there_is_written(): void
    {
        $store = $this->sources($this->ours)['store'];
        $this->mirror('ours')->partner('Noor Invented', ['email' => 'Noor@Customer.example ', 'is_customer' => true]);
        $this->mirror('ours')->partner('Shared Desk', ['email' => 'desk@customer.example', 'is_customer' => true]);
        $this->mirror('ours')->partner('Shared Desk Two', ['email' => 'desk@customer.example', 'is_customer' => true]);
        $this->sells($store, '1', ['customer' => $this->customerOf($this->ours, self::SAME_CUSTOMER)]);
        $this->sells($store, '2', ['customer' => $this->customerOf($this->ours, 'desk@customer.example')]);
        $this->look($this->ours, 'customer');
        $noor = DB::table('partners')->where('name', 'Noor Invented')->first();

        $this->assertSame($this->thingOf($this->ours, 'customer', $store, $this->customerOf($this->ours, self::SAME_CUSTOMER)), $this->thingOf($this->ours, 'customer', 'odoo:'.$noor->odoo_connection_id, (string) $noor->odoo_id));
        $this->assertSame(['weak', 'weak'], $this->questions($this->ours)->pluck('sureness')->all());
        $this->assertSame(0, DB::table('fabric_entity_links')->whereRaw("(evidence::text || against::text || told::text || key ~* 'customer.example|noor')")->count());
    }

    #[Test]
    public function every_row_finds_its_thing_and_what_names_none_is_told_as_such(): void
    {
        $of = $this->sources($this->ours);
        $this->offers($of['store'], 'p1', ['sku' => 'ABC', 'name' => 'Rose cream']);
        $this->sells($of['store'], '1', ['total' => '30', 'came_campaign' => 'Spring'], [
            ['key' => 'a', 'product_key' => 'p1', 'quantity' => 1, 'total' => '10'],
            ['key' => 'b', 'sku' => 'ABC', 'quantity' => 1, 'total' => '12.500'],
            ['key' => 'c', 'name' => 'A gift card', 'quantity' => 1, 'total' => '7.500'],
        ]);
        $this->look($this->ours, 'product');
        $days = new Span(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31'));
        $told = Joined::covered([(int) $this->ours->id], 'product', 'order_lines', 'total', $days);

        $this->assertCount(1, array_unique($this->hanging($this->ours, 'product')), 'the SKU on the line stands for the article on offer');
        $this->assertSame([['company' => (int) $this->ours->id, 'currency' => 'KWD', 'amount' => '30.000000', 'without' => '7.500000', 'rows' => 3, 'rows_without' => 1]], $told);
        $this->assertSame([], Joined::covered([(int) $this->ownBooks->id], 'product', 'order_lines', 'total', $days));
    }

    #[Test]
    public function campaigns_projects_places_and_suppliers_have_their_things_too(): void
    {
        $of = $this->sources($this->ours);
        $this->takeIn($of['ads'], 'campaigns', [['key' => '778', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on'], ['key' => '779', 'level' => 'campaign', 'name' => 'Summer', 'state' => 'on']]);
        $this->sells($of['store'], '1', ['came_campaign' => '778']);
        $this->sells($of['store'], '2', ['came_campaign' => 'summer']);
        $this->takeIn($of['project'], 'cost_lines', [['key' => 'c1', 'on_day' => '2026-03-01', 'service' => 'database', 'project_key' => 'shop-app', 'amount' => '4', 'currency' => 'USD', 'category' => 'database', 'kind' => 'usage']]);
        $this->takeIn($of['carrier'], 'stock', [['key' => 's1', 'on_day' => '2026-03-01', 'place_key' => 'DXB', 'place_name' => 'Dubai store', 'sku' => 'ABC', 'on_hand' => 3]]);
        $this->takeIn($of['table'], 'supplies', [['key' => 'o1', 'ordered_on' => '2026-03-01', 'supplier_name' => 'Invented Glass', 'state' => 'ordered', 'currency' => 'KWD', 'total' => '90']]);
        $this->mirror('ours')->partner('INVENTED  glass', ['is_supplier' => true]);
        array_map(fn (string $kind) => $this->look($this->ours, $kind), ['campaign', 'project', 'place', 'supplier']);

        $this->assertSame($this->thingOf($this->ours, 'campaign', $of['ads'], 'c:778'), $this->thingOf($this->ours, 'campaign', $of['store'], 'u:778'), 'the store names its number');
        $this->assertNotSame($this->thingOf($this->ours, 'campaign', $of['ads'], 'c:779'), $this->thingOf($this->ours, 'campaign', $of['store'], 'u:summer'), 'a name is asked about');
        $this->assertNotNull($this->thingOf($this->ours, 'project', $of['project'], 'k:shop-app'));
        $this->assertNotNull($this->thingOf($this->ours, 'project', $of['project'], 'self'));
        $this->assertNotNull($this->thingOf($this->ours, 'place', $of['carrier'], 'DXB'));
        $asked = $this->questions($this->ours)->keyBy('rule');
        $this->assertEqualsCanonicalizing(['campaign_words', 'same_name'], $asked->keys()->all());
        $this->assertSame(['90.000000', 'KWD'], [$asked['same_name']->worth, $asked['same_name']->currency], 'what was ordered from them');
    }
}
