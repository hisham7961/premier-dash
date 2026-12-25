<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketsWorld;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What stands in the warehouse beside a market: how long it lasts at home, and how much of it could go elsewhere. */
final class WhatTheWarehouseHoldsTest extends TestCase
{
    use MarketsWorld;
    use RefreshDatabase;
    use StrategyWorld;

    private const READS = [P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_VIEW_FINANCE, P::INVENTORY_VIEW, P::SALES_VIEW];

    private int $cream;

    private int $market;

    protected function setUp(): void
    {
        parent::setUp();
        // Noon in Kuwait on the 15th of a month of thirty days.
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheStrategy(self::READS);
        $mirror = $this->mirror('ours');
        $this->cream = $this->productCalled('ours', 'Rose cream');

        // 300 in each of the last two years' months, so ten a day in June and 300 in 31 days in July.
        for ($month = 1; $month <= 24; $month++) {
            $mirror->order('S'.$month, now()->startOfMonth()->subMonths($month)->addDays(9)->toDateString(), [['product' => 7001, 'ordered' => '300', 'moved' => '300']]);
        }

        // 50 promised to a customer and not delivered; 80 bought and not yet here.
        $mirror->order('S-open', '2027-06-10', [['product' => 7001, 'ordered' => '50', 'moved' => '0']]);
        $mirror->purchase('P-open', '2027-06-08', [['product' => 7001, 'ordered' => '80', 'moved' => '0']], ['partner' => $mirror->partner('Wholesaler')]);
        $this->shelf('ours', 7001, '500');

        // As reading them ties a line to the product it names.
        foreach (['sales_order_items', 'purchase_order_items'] as $lines) {
            DB::table($lines)->update(['product_id' => $this->cream]);
        }

        $this->itTakesTenDays();
        $this->weAre($this->ours, offers: [
            'offer:cream' => ['name' => 'Rose cream', 'kind' => 'product', 'product_ids' => [$this->cream]],
            'offer:soap' => ['name' => 'Olive soap', 'kind' => 'product'],
        ]);
        $this->place('OM', 'Oman');
        $this->market = $this->named('OM');
    }

    #[Test]
    public function the_shelf_the_way_and_the_days_stand_beside_how_much_could_go_elsewhere_with_what_that_supposes(): void
    {
        $its = $this->stock()['books'][0]['products'][0];

        $this->assertSame(['500', '50', '80'], [self::told($its['on_hand']), self::told($its['promised']), self::told($its['on_the_way'])]);
        // 450 are free. Sixteen days of June take 160, and the 290 left thirty of July, so the shelf is empty on the 31st.
        $this->assertSame(['estimated', '46', '2027-07-31'], [$its['lasts_days']['state'], (string) $its['lasts_days']['value'], $its['runs_out_on']]);
        // Home takes 100 in the ten days until new goods are here: 450 less 100, and with the 80 on the way.
        $this->assertSame(['range', '350', '430'], [$its['elsewhere']['state'], (string) $its['elsewhere']['low'], (string) $its['elsewhere']['high']]);
        $supposed = array_column($its['supposes'], 'text');
        $this->assertStringContainsString('Home takes 100', implode("\n", $supposed));
        $this->assertStringContainsString('about 10 days', implode("\n", $supposed));
        $this->assertStringContainsString('Only the higher figure counts the 80', implode("\n", $supposed));

        // An offer the profile ties to no product of the books is not one of which there is nothing.
        $soap = $this->say('GET', "markets/{$this->market}/stock?offers[]=offer:soap")->assertOk()->json('data.0');
        $this->assertSame([[], 'unavailable'], [$soap['books'], $soap['why']['state']]);
        $this->say('GET', "markets/{$this->market}/stock?offers[]=offer:nobody")->assertUnprocessable()->assertJsonPath('problems', ['offer_not_found']);
        $this->say('GET', 'markets/999999/stock?offers[]=offer:cream')->assertNotFound();
    }

    #[Test]
    public function where_home_needs_all_of_it_nothing_can_go_and_that_is_a_figure(): void
    {
        DB::table('inventory_balances')->update(['quantity' => '120']);
        $its = $this->stock()['books'][0]['products'][0];
        // 70 are free and home takes 100 until new goods are here; the 80 on the way leave 50.
        $this->assertSame(['range', '0', '50'], [$its['elsewhere']['state'], (string) $its['elsewhere']['low'], (string) $its['elsewhere']['high']]);
    }

    #[Test]
    public function without_the_right_the_mirror_or_a_sale_it_is_not_known_and_never_nought(): void
    {
        // Nobody bought any for two years: the shelf is known, how long it lasts is not.
        DB::table('sales_order_items')->delete();
        $its = $this->stock()['books'][0]['products'][0];
        $this->assertSame(['500', 'unavailable', 'unavailable'], [self::told($its['on_hand']), $its['lasts_days']['state'], $its['elsewhere']['state']]);
        $this->assertNotSame('', (string) $its['elsewhere']['reason']);

        // The stock was never read.
        DB::table('sync_checkpoints')->where('step_key', 'quants')->delete();
        $its = $this->stock()['books'][0]['products'][0];
        $this->assertSame([['unavailable', 'never_synced'], ['unavailable', 'never_synced']], [[$its['on_hand']['state'], $its['on_hand']['reason']], [$its['elsewhere']['state'], $its['elsewhere']['reason']]]);

        // Who may not see the stock learns the reason, and no name and no figure of a product.
        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::SALES_VIEW], [$this->books['ours']->id]));
        $told = $this->stock();
        $this->assertSame([[], 'unavailable', 'not_permitted'], [$told['books'], $told['why']['state'], $told['why']['reason']]);

        // Who sees the stock and not the sales sees the shelf alone.
        $this->mirror('ours')->read('quants');
        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::INVENTORY_VIEW], [$this->books['ours']->id]));
        $its = $this->stock()['books'][0]['products'][0];
        $this->assertSame(['500', 'unavailable', 'unavailable'], [self::told($its['on_hand']), $its['lasts_days']['state'], $its['elsewhere']['state']]);
    }

    #[Test]
    public function what_rests_on_a_reading_that_is_not_of_late_names_its_day_and_is_no_plain_figure(): void
    {
        DB::table('sync_checkpoints')->where('step_key', '!=', 'quants')->update(['last_success_at' => '2027-02-15 09:00:00', 'consecutive_failures' => 50]);

        $book = $this->stock()['books'][0];
        $its = $book['products'][0];

        $this->assertSame(['inventory' => false, 'sales_lines' => true, 'purchase_lines' => true], array_column($book['sources'], 'is_old', 'source'));
        $this->assertSame('2027-02-15T09:00:00+00:00', array_column($book['sources'], 'read_at', 'source')['sales_lines']);
        $this->assertSame(['ok', 'estimated', 'estimated', 'estimated', 'range'], array_map(static fn (string $one): string => $its[$one]['state'], ['on_hand', 'promised', 'on_the_way', 'lasts_days', 'elsewhere']));
        $this->assertSame('The sales orders were last read on 15 February 2027.', $its['promised']['basis']);
        $this->assertStringEndsWith('The sales orders were last read on 15 February 2027.', $its['lasts_days']['basis']);
        $this->assertStringEndsWith('The sales orders were last read on 15 February 2027. The purchase orders were last read on 15 February 2027.', $its['elsewhere']['basis']);
    }

    #[Test]
    public function what_odoo_does_not_count_has_no_figure_on_hand_no_days_and_nothing_that_could_go(): void
    {
        DB::table('inventory_balances')->delete();

        foreach ([['service', false], ['consu', false]] as [$type, $isStorable]) {
            DB::table('products')->update(['product_type' => $type, 'is_storable' => $isStorable]);
            $its = $this->stock()['books'][0]['products'][0];
            $this->assertSame(['unavailable', 'unavailable', 'unavailable', null, '50'], [$its['on_hand']['state'], $its['lasts_days']['state'], $its['elsewhere']['state'], $its['runs_out_on'], self::told($its['promised'])]);
            $this->assertStringContainsString('does not count', $its['on_hand']['detail']);
        }

        // What is counted and has no line stands at nought.
        DB::table('products')->update(['is_storable' => true]);
        $this->assertSame('0', self::told($this->stock()['books'][0]['products'][0]['on_hand']));
    }

    #[Test]
    public function an_offer_says_how_many_of_its_products_were_looked_at_and_one_that_was_not_reached_says_so(): void
    {
        $many = array_map(function (int $one): int {
            $this->mirror('ours')->product('Kind '.$one, odooId: 8000 + $one);

            return (int) DB::table('products')->where('odoo_id', 8000 + $one)->value('id');
        }, range(1, 105));
        $this->weAre($this->ours, offers: [
            'offer:range' => ['name' => 'Range', 'kind' => 'product', 'product_ids' => $many],
            'offer:cream' => ['name' => 'Rose cream', 'kind' => 'product', 'product_ids' => [$this->cream]],
        ]);

        [$range, $cream] = $this->say('GET', "markets/{$this->market}/stock?offers[]=offer:range&offers[]=offer:cream")->assertOk()->json('data');

        $this->assertSame([100, 105, 100], [$range['looked_at'], $range['in_all'], count($range['books'][0]['products'])]);
        $this->assertSame([0, 1, []], [$cream['looked_at'], $cream['in_all'], $cream['books']]);
        $this->assertStringContainsString('at most 100', $cream['why']['detail']);
        $this->assertSame([1, 1], [$this->stock()['looked_at'], $this->stock()['in_all']]);
    }

    #[Test]
    public function a_product_of_one_account_is_told_for_that_account_alone(): void
    {
        $gulf = $this->productCalled('gulf', 'Rose cream');
        $riyadh = $this->productCalled('riyadh', 'Rose cream in Riyadh');
        $this->weAre($this->twoBooks, offers: ['offer:cream' => ['name' => 'Rose cream', 'kind' => 'product', 'product_ids' => [$gulf, $riyadh]]]);
        $market = $this->named('OM', company: $this->twoBooks);
        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::READS], [$this->books['gulf']->id, $this->books['riyadh']->id]));

        $books = $this->say('GET', "markets/{$market}/stock?offers[]=offer:cream", company: $this->twoBooks)->assertOk()->json('data.0.books');
        $this->assertSame([[$this->books['gulf']->id, [$gulf]], [$this->books['riyadh']->id, [$riyadh]]], array_map(static fn (array $one): array => [$one['company_id'], array_column($one['products'], 'product_id')], $books));
    }

    /** @return array<string, mixed> */
    private function stock(): array
    {
        return $this->say('GET', "markets/{$this->market}/stock?offers[]=offer:cream")->assertOk()->json('data.0');
    }

    private static function told(array $metric): string
    {
        return $metric['state'] === 'ok' ? (string) (float) $metric['value'] : $metric['state'];
    }

    private function productCalled(string $of, string $name): int
    {
        $this->mirror($of)->product($name, odooId: 7001);

        return (int) DB::table('products')->where('odoo_connection_id', $this->books[$of]->odoo_connection_id)->where('odoo_id', 7001)->value('id');
    }

    private function shelf(string $of, int $product, string $quantity): void
    {
        $this->mirror($of)->stock($quantity, null);
        DB::table('inventory_balances')->where('company_id', $this->books[$of]->id)->update(['product_odoo_id' => $product, 'product_id' => $this->cream]);
    }

    /** The wait somebody entered for this product. */
    private function itTakesTenDays(): void
    {
        DB::table('inventory_thresholds')->insert(['is_active' => true, 'priority' => 10, 'company_id' => $this->books['ours']->id, 'product_id' => $this->cream, 'lead_time_days' => 10, 'created_at' => now(), 'updated_at' => now()]);
    }
}
