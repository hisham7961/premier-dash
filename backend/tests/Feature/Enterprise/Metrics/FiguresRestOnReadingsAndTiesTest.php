<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Metrics;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Fabric\Identity\Keys;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** How far a figure is known is said by the readings, and what is one thing by the ties. Neither is guessed from the facts. */
final class FiguresRestOnReadingsAndTiesTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW, P::SALES_VIEW_CUSTOMERS]);
    }

    /** Read from its beginning and nothing sold in May: that is nought, and not "nobody tells it". */
    #[Test]
    public function a_shop_that_was_read_whole_and_sold_nothing_sold_nothing(): void
    {
        $store = $this->sources($this->ours)['store'];
        $this->assertSame('none: no_source_tells_it', $this->said('store_sales', $this->ours));

        $this->readings(new Covered((int) $store->id, 'orders', Covered::WHOLE, null, CarbonImmutable::now()));
        $this->assertSame('0.000', $this->said('store_sales', $this->ours));
    }

    /** From 3 May noon on, with 10 May lost: whole since the 11th. */
    #[Test]
    public function a_hole_in_the_readings_is_told_and_not_summed_over(): void
    {
        $store = $this->sources($this->ours)['store'];
        $this->sold($store, ['1' => ['placed_at' => '2026-05-04T10:00:00Z', 'total' => '4'], '2' => ['placed_at' => '2026-05-20T10:00:00Z', 'total' => '7']]);
        $from = CarbonImmutable::parse('2026-05-03 12:00', 'Asia/Kuwait');
        $hole = ['from' => CarbonImmutable::parse('2026-05-10 00:00', 'Asia/Kuwait'), 'to' => CarbonImmutable::parse('2026-05-11 00:00', 'Asia/Kuwait')];
        $this->readings(new Covered((int) $store->id, 'orders', Covered::HOLES, $from, CarbonImmutable::now(), [$hole]));

        $this->assertStringStartsWith('estimated ', $this->said('store_sales', $this->ours));
        $this->assertStringContainsString('from 11 May 2026 to ', (string) $this->figure('store_sales', $this->ours)->basisIn('en'));
        $this->assertSame('7.000', $this->said('store_sales', $this->ours, from: '2026-05-11'));
        $this->assertSame('none: before_coverage', $this->said('store_sales', $this->ours, from: '2026-05-01', to: '2026-05-10'));
    }

    /** The first reading broke off. What came in by then is no figure of the shop. */
    #[Test]
    public function half_of_a_first_reading_is_no_figure(): void
    {
        $store = $this->sources($this->ours)['store'];
        $this->sold($store, ['1' => []]);
        $this->readings(new Covered((int) $store->id, 'orders', Covered::NEVER));
        $this->assertSame('none: no_source_tells_it', $this->said('store_sales', $this->ours));
    }

    /** Two shops, each with an order 1001. They are two sales until somebody ties them, and then exactly one. */
    #[Test]
    public function orders_that_were_tied_are_one_sale(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $at = $this->sources($this->ours);
        $this->sold($at['store'], [self::SAME_ORDER => ['total' => '10'], '1002' => ['total' => '1']]);
        $this->sold($at['storeTwo'], [self::SAME_ORDER => ['total' => '10']]);
        $this->assertSame(['21.000', '3'], [$this->said('store_sales', $this->ours), $this->said('store_order_count', $this->ours)]);

        $thing = $this->tied('order', ['source:'.$at['store']->id => self::SAME_ORDER, 'source:'.$at['storeTwo']->id => self::SAME_ORDER]);
        $this->assertSame(['11.000', '2'], [$this->said('store_sales', $this->ours), $this->said('store_order_count', $this->ours)]);

        // A tie that ended, or was only asked about, holds nothing together.
        DB::table('fabric_entity_links')->where('fabric_entity_id', $thing)->where('connect_source_id', $at['storeTwo']->id)->update(['state' => 'proposed']);
        $this->assertSame('21.000', $this->said('store_sales', $this->ours));
    }

    /** The shop carries the order of the marketplace and names it, and a person tied the two besides: still one is left, that of the shop. */
    #[Test]
    public function an_order_that_is_named_and_tied_stays_once(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $at = $this->sources($this->ours);
        $this->sold($at['store'], ['M-7' => ['total' => '9']]);
        $this->sold($at['storeTwo'], ['55' => ['total' => '10', 'refs' => ['marketplace' => 'M-7']]]);
        $this->assertSame('10.000', $this->said('store_sales', $this->ours));
        $this->tied('order', ['source:'.$at['store']->id => 'M-7', 'source:'.$at['storeTwo']->id => '55']);
        $this->assertSame('10.000', $this->said('store_sales', $this->ours));
    }

    /** Both shops write ABC on something. Only the one that was tied to the article of the books is counted at it. */
    #[Test]
    public function what_was_sold_elsewhere_is_counted_at_the_article_it_was_tied_to(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $at = $this->sources($this->ours);
        $line = static fn (string $total): array => ['children' => ['order_lines' => [['key' => 'l', 'product_key' => 'p', 'sku' => self::SAME_ARTICLE, 'name' => 'Told by a shop', 'quantity' => '1', 'total' => $total]]]];
        $this->sold($at['store'], ['1' => $line('10')]);
        $this->sold($at['storeTwo'], ['1' => $line('5')]);

        $books = $this->mirror('ours');
        $odoo = $books->product('Rose cream');
        $article = DB::table('products')->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->where('odoo_id', $odoo)->value('id');
        $this->tied('product', ['source:'.$at['store']->id => $this->keyOf('product', 'order_lines', $at['store']), 'odoo:'.$this->books['ours']->odoo_connection_id => (string) $odoo]);

        $found = [];

        foreach ($this->told(['store_line_sales'], $this->ours, ['dimensions' => ['product']])->rows as $row) {
            $found[] = [$row->keys['product'], $row->labels['product'] ?? null, self::inShort($row->metrics['store_line_sales'])];
        }

        $this->assertEqualsCanonicalizing([[(string) $article, 'Rose cream', '10.000'], [null, null, '5.000']], array_map(static fn (array $one): array => [$one[0] === null ? null : (string) $one[0], $one[0] === null ? null : $one[1], $one[2]], $found));
        $this->assertSame('10.000', self::inShort($this->told(['store_line_sales'], $this->ours, ['filters' => ['product' => [(string) $article]]])->totals['store_line_sales']));
    }

    #[Test]
    public function a_customer_of_a_shop_is_one_of_the_books_only_by_a_tie(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $at = $this->sources($this->ours);
        $noor = 'e'.hash('sha256', 'noor');
        $this->sold($at['store'], ['1' => ['total' => '10', 'customer' => $noor], '2' => ['total' => '3', 'customer' => 'e'.hash('sha256', 'other')]]);
        $odoo = $this->mirror('ours')->partner('Noor Invented');
        $connection = $this->books['ours']->odoo_connection_id;
        $this->tied('customer', ['source:'.$at['store']->id => $this->keyOf('customer', 'orders', $at['store'], '1'), 'odoo:'.$connection => (string) $odoo]);

        $this->assertSame('10.000', self::inShort($this->told(['store_sales'], $this->ours, ['filters' => ['customer' => [$connection.':'.$odoo]]])->totals['store_sales']));
    }

    private function readings(Covered ...$said): void
    {
        $this->app->forgetScopedInstances();
        $this->app->instance(TellsHowFarASourceGoes::class, new readonly class($said) implements TellsHowFarASourceGoes
        {
            /** @param  list<Covered>  $said */
            public function __construct(private array $said) {}

            public function of(int $source, string $dataset): Covered
            {
                return array_find($this->said, static fn (Covered $one): bool => $one->source === $source && $one->dataset === $dataset) ?? new Covered($source, $dataset, Covered::NOT_READ);
            }

            public function among(array $companies, ?string $dataset = null): array
            {
                return array_values(array_filter($this->said, static fn (Covered $one): bool => $dataset === null || $one->dataset === $dataset));
            }
        });
    }

    /**
     * Written as a person's decision leaves it. How it is come to is the matter of the ties.
     *
     * @param  array<string, string>  $links  the key of each origin
     */
    private function tied(string $kind, array $links): int
    {
        $of = ['legal_entity_id' => $this->ours->id, 'kind' => $kind];
        $thing = (int) DB::table('fabric_entities')->insertGetId($of + ['created_at' => now(), 'updated_at' => now()]);

        foreach ($links as $origin => $key) {
            DB::table('fabric_entity_links')->insert(['fabric_entity_id' => $thing, 'origin' => $origin, 'connect_source_id' => str_starts_with($origin, 'source:') ? (int) substr($origin, 7) : null, 'key' => $key, 'state' => 'linked',
                'way' => 'person', 'rule' => 'by_hand', 'sureness' => 'certain', 'mark' => str_repeat('0', 32), 'why' => 'Invented', 'decided_by' => $this->owner->id, 'decided_at' => now()] + $of);
        }

        return $thing;
    }

    /** What a row of a source is called among the ties. */
    private function keyOf(string $kind, string $dataset, ConnectSource $source, ?string $key = null): string
    {
        return (string) DB::table('fabric_'.$dataset.' as f')->where('f.connect_source_id', $source->id)->when($key !== null, static fn ($some) => $some->where('f.key', $key))->selectRaw(Keys::sql($kind, $dataset, 'f').' as said')->value('said');
    }

    /** @param  array<string, array<string, mixed>>  $orders */
    private function sold(ConnectSource $store, array $orders): void
    {
        $rows = [];

        foreach ($orders as $key => $as) {
            $rows[] = $as + ['key' => (string) $key, 'number' => (string) $key, 'placed_at' => '2026-05-20T10:00:00Z', 'state' => 'completed', 'currency' => 'KWD', 'total' => '9'];
        }

        $this->takeIn($store, 'orders', $rows);
    }
}
