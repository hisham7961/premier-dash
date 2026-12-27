<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Supply;

use App\Domain\Access\Permissions as P;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GoodsOfTheWorld;
use Tests\TestCase;

/** How bills are shared out and suppliers judged, what a store holds, and what a difference of the stock was. */
final class WhatACompanySaysOfItsSupplyTest extends TestCase
{
    use GoodsOfTheWorld;
    use RefreshDatabase;

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_KEEP_TERMS, P::ENTERPRISE_RECONCILE, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING]);
        $this->of = $this->sources($this->ours);
    }

    #[Test]
    public function another_way_to_share_out_a_bill_counts_once_a_second_person_said_yes(): void
    {
        // Nobody says on the bill how it is shared out: that is told, and no article bears a guess.
        $this->shipped($this->of['table'], costs: [['key' => 'f', 'kind' => 'freight', 'amount' => '68.880', 'currency' => 'KWD', 'is_in_stock_value' => false]]);
        $before = $this->landed('LIGHT');
        $made = $this->says(['kind' => 'dividing', 'bill' => 'freight', 'by' => 'value', 'why' => 'The forwarder bills by value.'])->assertCreated()->assertJsonPath('data.state.value', 'proposed')->json('data');
        $this->assertSame($before, $this->landed('LIGHT'), 'A proposal changes nothing.');
        $this->says(['kind' => 'dividing', 'bill' => 'freight', 'by' => 'quantity', 'why' => 'Something else again.'])->assertConflict()->assertJsonPath('problems.0', 'a_change_is_already_waiting');

        $this->answers($this->insider)->assertForbidden();
        $this->answers($this->owner)->assertOk();
        // 68.880 over goods of 1,000 and 1,000: 34.440 each, over 1,000 and 500 pieces.
        $this->assertSame(['1.034', '2.069'], [$this->landed('LIGHT'), $this->landed('HEAVY')]);

        $held = $this->desk()['data'][0];
        $this->assertSame([$made['id'], 'holds', 'freight', 'value', $this->owner->name], [$held['id'], $held['state']['value'], $held['bill']['value'], $held['by']['value'], $held['decided_by']]);
        $this->actingAs($this->insider)->postJson($this->at("supply-rules/{$made['id']}/end"))->assertOk()->assertJsonPath('data.state.value', 'ended');
        $this->assertSame($before, $this->landed('LIGHT'));
        $this->postJson($this->at("supply-rules/{$made['id']}/end"))->assertConflict();
        $this->assertSame(['enterprise.supply_rule.approved', 'enterprise.supply_rule.ended'], DB::table('audit_logs')->where('action', 'like', 'enterprise.supply_rule.%')->orderBy('id')->pluck('action')->all());
    }

    #[Test]
    public function shares_are_approved_for_one_consignment_and_name_each_article_of_it(): void
    {
        $this->shipped($this->of['table']);
        $one = $this->actingAs($this->insider)->getJson($this->at('supply-rules/consignments?search=sea'))->assertOk()->json('data.0');
        $this->assertSame('SEA-1', $one['title']);
        ['LIGHT' => $light, 'HEAVY' => $heavy] = array_column($one['articles'], 'value', 'title');
        $said = ['kind' => 'dividing', 'bill' => 'freight', 'by' => 'share', 'why' => 'Agreed with the forwarder.'];

        $this->says($said)->assertUnprocessable()->assertJsonPath('problems.0', 'shares_are_of_one_consignment');
        $this->says([...$said, 'consignment' => $one['value'], 'shares' => [$light => 100]])->assertUnprocessable()->assertJsonPath('problems.0', 'shares_miss_an_article');
        $this->says([...$said, 'consignment' => $one['value'], 'shares' => [$light => 60, $heavy => 30]])->assertUnprocessable()->assertJsonPath('problems.0', 'parts_are_not_a_hundred');
        $this->says([...$said, 'consignment' => '1/OTHER', 'shares' => [$light => 100]])->assertUnprocessable()->assertJsonPath('problems.0', 'no_such_consignment');
        $this->says([...$said, 'consignment' => $one['value'], 'shares' => [$light => 25, $heavy => 75]])->assertCreated();
        $this->answers($this->owner)->assertOk();
        // 17.220 over 1,000 and 51.660 over 500.
        $this->assertSame(['1.017', '2.103'], [$this->landed('LIGHT'), $this->landed('HEAVY')]);
    }

    #[Test]
    public function other_weights_of_the_score_are_the_companys_and_no_other_ones(): void
    {
        $this->says(['kind' => 'score', 'weights' => ['quality' => 10, 'price' => 40, 'fulfilment' => 20, 'reliability' => 20], 'why' => 'Prices matter most.'])->assertUnprocessable()->assertJsonPath('problems.0', 'parts_are_not_a_hundred');
        $this->says(['kind' => 'score', 'weights' => ['quality' => 0, 'price' => 60, 'fulfilment' => 20, 'reliability' => 20], 'why' => 'Prices matter most.'])->assertCreated();
        $this->answers($this->owner, 'refusal')->assertOk();
        $this->assertSame('refused', $this->desk()['data'][0]['state']['value']);
        $this->assertSame([], $this->actingAs($this->stranger)->getJson("/api/v1/enterprise/companies/{$this->theirs->id}/supply-rules")->assertOk()->json('data'));
        $this->getJson($this->at('supply-rules'))->assertNotFound();
    }

    #[Test]
    public function what_a_store_holds_is_said_at_once_and_makes_a_proposal_possible(): void
    {
        foreach (['2026-04-20' => [200, 210], '2026-05-31' => [35, 201]] as $day => [$main, $east]) {
            $this->counted($this->of['table'], $day, 'ABC', $main, ['place_key' => 'main', 'place_name' => 'Main']);
            $this->counted($this->of['table'], $day, 'ABC', $east, ['place_key' => 'east', 'place_name' => 'East']);
        }

        $stores = array_column($this->desk()['meta']['stores'], 'value', 'title');
        $say = fn (string $store, array $as): TestResponse => $this->says(['kind' => 'store', 'store' => $stores[$store] ?? $store, 'why' => 'Measured by hand.', ...$as]);
        $say('nowhere', ['pieces' => 10])->assertUnprocessable()->assertJsonPath('problems.0', 'no_such_store');
        $say('Main', ['least_days' => 40, 'most_days' => 10])->assertUnprocessable()->assertJsonPath('problems.0', 'least_is_more_than_most');
        $say('Main', ['pieces' => '100', 'cost_a_month' => '70', 'least_days' => 14, 'most_days' => 60, 'days_to_reach' => 1])->assertCreated()->assertJsonPath('data.state.value', 'holds');
        $say('East', ['least_days' => 14, 'most_days' => 60])->assertCreated();

        $row = self::cells($this->page('stores')['blocks']['stores'], 'Main');
        // 35 pieces where 100 fit, and a month of 70 over the 35 that lie there.
        $this->assertSame(['35.0', '70.000', '2.000'], [$row['full']['value'], $row['a_month']['value'], $row['a_piece']['value']]);
        $say('Main', ['pieces' => '70'])->assertCreated()->assertJsonPath('data.version', 2);
        $this->assertSame('50.0', self::cells($this->page('stores')['blocks']['stores'], 'Main')['full']['value']);
        $this->assertSame(['holds', 'holds', 'ended'], array_column(array_column($this->desk()['data'], 'state'), 'value'));
    }

    #[Test]
    public function a_difference_between_the_count_and_the_books_is_looked_at_and_asked_about_again_once_it_changed(): void
    {
        $this->inTheBooks('120', '2.500');
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 100);
        $this->linked();
        $one = $this->differences()['data'][0];
        $this->assertSame(['100', '120', '-20', null], [$one['counted'], $one['in_books'], $one['more'], $one['look']]);

        $look = ['article' => $one['article'], 'counted' => '100', 'in_books' => '120', 'found' => 'booked_late', 'note' => 'A delivery was booked a day later.'];
        $this->postJson($this->at('stock-differences/looks'), [...$look, 'counted' => '99'])->assertConflict()->assertJsonPath('problems.0', 'counted_again');
        $this->postJson($this->at('stock-differences/looks'), $look)->assertCreated()->assertJsonPath('data.found.value', 'booked_late');
        $this->postJson($this->at('stock-differences/looks'), $look)->assertConflict()->assertJsonPath('problems.0', 'looked_already');
        $this->assertSame($this->insider->name, $this->differences()['data'][0]['look']['by']);

        $this->counted($this->of['table'], '2026-06-01', 'ABC', 90);
        $this->assertSame(['90', null], [$this->differences()['data'][0]['counted'], $this->differences()['data'][0]['look']]);
        $this->assertSame('120.000000', (string) DB::table('inventory_balances')->value('quantity'), 'Nobody corrected the books.');
    }

    #[Test]
    public function a_count_in_cartons_is_compared_with_the_books_by_the_pieces_a_carton_holds(): void
    {
        $this->inTheBooks('120', '2.500');
        DB::table('units_of_measure')->insert([...$this->ofTheAccount(), 'odoo_id' => 15, 'name' => 'Carton', 'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units', 'factor' => '0.083333333333', 'factor_inv' => '12']);
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 10, ['unit' => 'carton']);
        $this->linked();

        $this->assertSame([[], 1], [$this->differences()['data'], $this->differences()['meta']['compared']]);
        $told = $this->page('stores')['blocks'];
        $tiles = array_column($told['glance']['tiles'], null, 'key');
        $this->assertSame(['120', '300.000'], [$tiles['on_hand']['value']['value'], $tiles['value']['value']['value']]);
        $this->assertSame(['Of 1 linked articles counted in the own stores and in the books none differs.'], self::sentencesOf($told['differences']));
    }

    #[Test]
    public function an_order_and_a_stock_told_by_the_books_and_by_a_file_count_once(): void
    {
        $this->inTheBooks('120', '2.500');
        $books = $this->mirror('ours');
        $books->purchase('P-7', '2026-05-02', [['product' => 900001, 'ordered' => '1', 'moved' => '1', 'subtotal' => '12.000']], ['partner' => $books->partner('Invented mill')]);
        $dozen = DB::table('units_of_measure')->insertGetId([...$this->ofTheAccount(), 'odoo_id' => 14, 'name' => 'Dozens', 'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units', 'factor' => '0.083333333333', 'factor_inv' => '12']);
        DB::table('purchase_order_items')->update(['uom_id' => $dozen, 'product_id' => DB::table('inventory_balances')->value('product_id')]);
        $this->ordered($this->of['table'], 'P-7', '2026-05-02', '2026-05-12', [], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 1, 'received' => 0, 'unit_price' => '9.000']]);
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 100);
        $this->linked();

        // A dozen for 12.000 in the books is twelve pieces at 1.000; the 9.000 of the file is the same order told again.
        $this->assertSame('1.000', self::cells($this->page('buying')['blocks']['articles'], 'Invented article')['last_price']['value']);
        $this->assertSame('12.000', array_column($this->page('buying')['blocks']['glance']['tiles'], null, 'key')['worth']['value']['value']);
        $tiles = array_column($this->page('stores')['blocks']['glance']['tiles'], null, 'key');
        // The same goods lie there once: as they were counted, at the 2.500 a piece costs in the books.
        $this->assertSame(['100', '250.000'], [$tiles['on_hand']['value']['value'], $tiles['value']['value']['value']]);
        $this->assertCount(1, $this->page('stores')['blocks']['differences']['rows']);
    }

    #[Test]
    public function who_may_not_say_it_reads_it_and_the_books_need_their_own_right(): void
    {
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_SUPPLY], [$this->books['ours']->id]);
        $this->actingAs($reader)->getJson($this->at('supply-rules'))->assertOk()->assertJsonPath('meta.may_say', false);
        $this->postJson($this->at('supply-rules'), [])->assertForbidden();
        $this->getJson($this->at('stock-differences'))->assertForbidden();
        $this->postJson($this->at('stock-differences/looks'), [])->assertForbidden();
    }

    private function at(string $what): string
    {
        return "/api/v1/enterprise/companies/{$this->ours->id}/{$what}";
    }

    /** @param  array<string, mixed>  $what */
    private function says(array $what): TestResponse
    {
        return $this->actingAs($this->insider)->postJson($this->at('supply-rules'), $what);
    }

    private function answers(User $by, string $how = 'approval'): TestResponse
    {
        $waits = Approval::query()->withoutGlobalScopes()->where('status', 'pending')->sole();

        return $this->actingAs($by)->postJson("/api/v1/legal/approvals/{$waits->id}/{$how}", ['note' => 'As agreed.', 'seen_digest' => (string) $waits->payload_digest]);
    }

    /** @return array<string, mixed> */
    private function desk(): array
    {
        return $this->actingAs($this->insider)->getJson($this->at('supply-rules'))->assertOk()->json();
    }

    /** @return array<string, mixed> */
    private function differences(): array
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($this->insider)->getJson($this->at('stock-differences'))->assertOk()->json();
    }

    private function landed(string $article): ?string
    {
        return self::cells($this->page('landed')['blocks']['articles'], $article)['landed_each']['value'];
    }

    /** So many pieces of the article ABC in the books of ours, each at what the books say it costs. */
    private function inTheBooks(string $pieces, string $each): void
    {
        $books = $this->mirror('ours');
        $books->product('Invented article', odooId: 900001);
        DB::table('products')->where('odoo_id', 900001)->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->update(['default_code' => 'ABC', 'standard_price' => $each, 'currency_code' => 'KWD', 'uom_name' => 'Units']);
        $account = $this->books['ours']->odoo_connection_id;
        $unit = DB::table('units_of_measure')->insertGetId([...$this->ofTheAccount(), 'odoo_id' => 1, 'name' => 'Units', 'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units', 'factor' => '1', 'factor_inv' => '1']);
        DB::table('products')->where('odoo_connection_id', $account)->update(['uom_id' => $unit]);
        $place = DB::table('inventory_locations')->insertGetId([...$this->ofTheAccount(), 'odoo_id' => 8, 'name' => 'Stock', 'usage' => 'internal', 'company_id' => $this->books['ours']->id]);
        $books->stock($pieces, null);
        DB::table('inventory_balances')->update(['inventory_location_id' => $place, 'product_id' => DB::table('products')->where('odoo_id', 900001)->where('odoo_connection_id', $account)->value('id')]);
    }

    /** @return array<string, mixed> */
    private function ofTheAccount(): array
    {
        return ['odoo_connection_id' => $this->books['ours']->odoo_connection_id, 'created_at' => now(), 'updated_at' => now(), 'synced_at' => now()];
    }
}
