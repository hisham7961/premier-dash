<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Commerce;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Intelligence\Commerce\Audit\Finding;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\EnterprisePriceRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SellsAndCosts;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** §7.1: what loses money or does not fit is found with its evidence, and what is only the tax or meant is told as that. */
final class TheAuditOfSellingTest extends TestCase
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
        $this->everythingIsReadSince('2026-01-01');
    }

    #[Test]
    public function an_article_sold_under_its_cost_is_found_after_three_orders_and_not_before(): void
    {
        foreach (['1', '2'] as $key) {
            $this->sold($key, '9', lines: [['cost' => '10', 'total' => '9']]);
        }

        $this->assertSame([], $this->rows($this->audit('below_cost'), 'findings'));
        $this->sold('3', '9', lines: [['cost' => '10', 'total' => '9']]);
        // One that was sold for more hides it in no average, and one given away or brought back is not judged.
        $this->sold('4', '90', lines: [['cost' => '10', 'total' => '90'], ['cost' => '10', 'total' => '0', 'is_gift' => true]]);
        $found = array_values($this->rows($this->audit('below_cost'), 'findings'));

        $this->assertCount(1, $found);
        $this->assertSame(['9.000', '10.000', '3.000', '3 orders'], [$found[0]['is'], $found[0]['against'], $found[0]['worth'], $found[0]['rests_on']]);
    }

    /** Three SKUs in three stores: 11.5 with tax inside, 10 beside it, and 10 in another currency. */
    #[Test]
    public function a_price_that_differs_by_the_tax_alone_is_no_mistake_and_one_number_in_two_currencies_is(): void
    {
        $this->threeStores(['price' => '11.5', 'is_tax_inside' => true], ['price' => '10', 'is_tax_inside' => false]);
        $told = $this->audit('prices_apart');

        $this->assertSame([], $this->rows($told, 'findings'));
        $explained = array_values($this->rows($told, 'explained'));
        $this->assertSame(['10.000', '11.500', 'The tax is inside one price and beside the other'], [$explained[0]['is'], $explained[0]['against'], $explained[0]['why']]);

        $this->mirror('ours')->rate('USD', '2026-06-01', '3');
        $this->offers($this->third(), 'c1', ['sku' => 'SAME', 'price' => '10', 'currency' => 'USD', 'is_tax_inside' => false, 'seen_at' => '2026-06-14T09:00:00Z']);
        $this->findThings($this->ours, 'product');
        $found = array_values($this->rows($this->audit('prices_apart'), 'findings'));
        $this->assertSame('The same number stands in two currencies', $found[0]['why']);
        $this->assertSame(['10.000', '10.00'], [$found[0]['is'], $found[0]['against']]);
    }

    #[Test]
    public function a_store_that_does_not_say_whether_tax_is_inside_is_compared_with_nothing(): void
    {
        $this->of['store']->forceFill(['is_tax_inside' => null])->save();
        $this->threeStores(['price' => '11.5', 'is_tax_inside' => null], ['price' => '10', 'is_tax_inside' => false]);
        $found = array_values($this->rows($this->audit('prices_apart'), 'findings'));

        $this->assertSame(['One store does not say whether tax is inside', '10.000', '11.500'], [$found[0]['why'], $found[0]['is'], $found[0]['against']]);
    }

    /** Somebody says why and a second person agrees: then it is told as meant, up to where it was said and to its last day. */
    #[Test]
    public function a_difference_that_two_people_said_is_meant_is_told_as_meant(): void
    {
        $this->threeStores(['price' => '12', 'is_tax_inside' => false], ['price' => '10', 'is_tax_inside' => false]);
        $this->assertSame('Stores ask different prices without tax, and nobody said why', array_values($this->rows($this->audit('prices_apart'), 'findings'))[0]['why']);
        $keeper = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_KEEP_TERMS, P::LEGAL_VIEW], [$this->books['ours']->id]);
        $at = "/api/v1/enterprise/companies/{$this->ours->id}/price-rules";
        $said = ['kind' => 'differs', 'store' => $this->of['store']->id, 'percent' => '25', 'reason' => 'channel', 'why' => 'This store sells with delivery inside.', 'until' => '2026-06-30'];

        $this->actingAs($this->insider)->postJson($at, $said)->assertForbidden();
        $this->actingAs($keeper)->postJson($at, ['kind' => 'floor'] + $said)->assertStatus(422);
        $id = $this->postJson($at, $said)->assertCreated()->assertJsonPath('data.state.value', 'proposed')->json('data.id');
        $this->postJson($at, $said)->assertStatus(409)->assertJsonPath('problems.0', 'a_change_is_already_waiting');
        $this->assertCount(1, $this->rows($this->audit('prices_apart'), 'findings'));

        $request = Approval::query()->findOrFail(EnterprisePriceRule::query()->withoutGlobalScopes()->findOrFail($id)->approval_id);
        $gate = app(ApprovalGate::class);
        $this->assertNull($this->inCompany($this->ours, $keeper, fn () => $gate->approve((int) $request->id, $keeper, $request->payload_digest)[0]));
        $this->assertNotNull($this->inCompany($this->ours, $this->owner, fn () => $gate->approve((int) $request->id, $this->owner, $request->payload_digest)[0]));

        $told = $this->audit('prices_apart');
        $this->assertSame([], $this->rows($told, 'findings'));
        $this->assertSame('Meant by the company because of the channel', array_values($this->rows($told, 'explained'))[0]['why']);

        $this->actingAs($keeper)->postJson("{$at}/{$id}/end")->assertOk()->assertJsonPath('data.state.value', 'ended');
        $this->assertCount(1, $this->rows($this->audit('prices_apart'), 'findings'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'enterprise.price_rule.approved']);
    }

    #[Test]
    public function a_fee_that_rose_is_told_to_finance_with_what_it_comes_to(): void
    {
        for ($at = 0; $at < 20; $at++) {
            $this->feeOf("a{$at}", "a{$at}", '100', '2', '2026-04-10');
            $this->feeOf("m{$at}", "m{$at}", '100', '2.5', '2026-05-10');
        }

        $found = array_values($this->rows($this->audit('fee_rose'), 'findings'));

        $this->assertSame(['2.50', '2.00', '10.000', 'Auditor and financial director'], [$found[0]['is'], $found[0]['against'], $found[0]['worth'], $found[0]['to']]);
    }

    #[Test]
    public function a_code_whose_orders_lose_is_found_and_one_that_leaves_something_is_not(): void
    {
        for ($at = 0; $at < 5; $at++) {
            $this->sold("l{$at}", '30', ['coupon' => 'half', 'reduction' => '30'], [['cost' => '40', 'total' => '60']]);
            $this->sold("g{$at}", '50', ['coupon' => 'little', 'reduction' => '10'], [['cost' => '40', 'total' => '60']]);
        }

        $found = array_values($this->rows($this->audit('offer_loses'), 'findings'));

        $this->assertCount(1, $found);
        $this->assertSame(['half', '~-50.000', '150.000'], [$found[0]['about'], $found[0]['is'], $found[0]['against']]);
    }

    #[Test]
    public function a_store_that_shows_more_than_all_places_hold_is_found(): void
    {
        $this->threeStores(['price' => '10', 'stock' => '9', 'seen_at' => '2026-06-14T09:00:00Z'], ['price' => '10', 'stock' => '4', 'seen_at' => '2026-06-14T09:00:00Z']);
        $this->takeIn($this->of['carrier'], 'stock', [['key' => 's', 'on_day' => '2026-06-14', 'place_key' => 'w', 'place_kind' => 'carrier', 'sku' => 'SAME', 'on_hand' => '5', 'free' => '5']]);
        $this->findThings($this->ours, 'product');
        $found = array_values($this->rows($this->audit('stock_apart'), 'findings'));

        $this->assertCount(1, $found);
        $this->assertSame(['9', '5'], [$found[0]['is'], $found[0]['against']]);
    }

    /** Two articles sell alike. Of one, six pieces of twenty came back. */
    #[Test]
    public function an_article_that_comes_back_twice_as_often_as_the_others_is_asked_about(): void
    {
        foreach (['p1' => 6, 'p2' => 1] as $article => $back) {
            $number = substr($article, 1);
            $this->sold($article, '200', lines: [['product_key' => $article, 'sku' => "SKU-{$number}", 'name' => "Article {$number}", 'quantity' => 40, 'cost' => '2', 'total' => '200', 'returned_quantity' => $back]]);
        }

        $this->findThings($this->ours, 'product');
        $this->assertSame([], $this->rows($this->audit('returns'), 'findings'), 'Six of forty is not twice of seven in eighty.');

        $this->sold('p3', '900', lines: [['product_key' => 'p3', 'sku' => 'SKU-3', 'name' => 'Article 3', 'quantity' => 180, 'cost' => '2', 'total' => '900']]);
        $this->findThings($this->ours, 'product');
        $found = array_values($this->rows($this->audit('returns'), 'findings'));
        $this->assertSame([['Article 1', 'It comes back at least twice as often as the others']], array_map(static fn (array $one): array => [$one['about'], $one['why']], $found));
    }

    /** One article brings nine of ten, at a margin of a tenth; the few others keep nine tenths. */
    #[Test]
    public function what_sells_most_and_leaves_little_is_named_and_what_has_no_cost_is_not(): void
    {
        $this->sold('1', '700', lines: [['product_key' => 'p1', 'sku' => 'SKU-1', 'name' => 'Article 1', 'quantity' => 70, 'cost' => '9.5', 'total' => '700']]);
        $this->sold('2', '300', lines: [['product_key' => 'p2', 'sku' => 'SKU-2', 'name' => 'Article 2', 'quantity' => 30, 'cost' => '1', 'total' => '300']]);
        $this->sold('3', '20', lines: [['product_key' => 'p3', 'sku' => 'SKU-3', 'name' => 'Article 3', 'quantity' => 20, 'total' => '20']]);
        $this->findThings($this->ours, 'product');
        $found = array_values($this->rows($this->audit('little_left'), 'findings'));

        $this->assertSame([['Article 1', 'It is among what sells most, and its margin is less than half of the usual one']], array_map(static fn (array $one): array => [$one['about'], $one['why']], $found));
    }

    /** Ten new customers for 100, each order leaves 4: every one of them cost more than their order left. */
    #[Test]
    public function advertising_that_costs_more_for_a_new_customer_than_an_order_leaves_is_asked_about(): void
    {
        foreach (range(1, 10) as $n) {
            $this->sold('o'.$n, '10', ['is_first_order' => true], [['cost' => '6', 'total' => '10']]);
        }

        $this->takeIn($this->of['ads'], 'campaigns', [['key' => 'c1', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on']]);
        $this->assertSame([], $this->rows($this->audit('dear_customers'), 'findings'), 'Nothing was told of advertising.');
        $this->takeIn($this->of['ads'], 'ad_days', [['key' => 'd1', 'on_day' => '2026-05-10', 'campaign_key' => 'c1', 'spend' => '100', 'currency' => 'KWD']]);
        $found = array_values($this->rows($this->audit('dear_customers'), 'findings'));

        $this->assertCount(1, $found);
        $this->assertSame('10.000', ltrim($found[0]['is'], '~'));
        $this->assertStringContainsString('pays only if they buy again', $found[0]['why']);
    }

    /** What does not agree between an order and its money is a case of `ties`. The audit names it by its kind and counts nothing a second time. */
    #[Test]
    public function orders_whose_money_does_not_agree_stand_in_the_audit_by_their_kind(): void
    {
        $this->charged($this->of['gateway'], 'ch-1', '100', '2026-05-10');
        $this->paidOut($this->of['gateway'], 'po-1', '90', '2026-05-12', [['charge', 'ch-1', '100', '3']]);
        $this->allWasRead();
        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $this->reconciled($this->ours, '2026-05-01', '2026-06-14');
        $this->assertNotSame([], $this->cases($this->ours));
        $kinds = array_unique(array_map(static fn (string $one): string => explode(' ', $one)[0], $this->cases($this->ours)));

        $this->assertCount(count($kinds), $this->rows($this->opens('commerce.audit', ['state' => 'records_apart']), 'findings'), implode(', ', $this->cases($this->ours)));
        $this->assertSame([], $this->rows($this->opens('commerce.audit', ['state' => 'records_apart'], of: $this->theirs, by: $this->owner), 'findings'));
    }

    #[Test]
    public function what_it_could_not_look_at_is_said_and_nobody_is_told_what_is_not_theirs(): void
    {
        $this->sold('1', '9', lines: [['cost' => '10', 'total' => '9']]);
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE], [$this->books['ours']->id]);
        $looked = $this->rows($this->opens('commerce.audit', by: $reader), 'looked');

        $this->assertSame('You may not see what this rests on.', $looked['below_cost']['why']);
        $this->assertSame('No article is known in two stores.', $looked['prices_apart']['why']);
        $this->assertSame('none: data_not_available', $looked['prices_apart']['found']);
    }

    #[Test]
    public function the_example_of_nothing_wrong_is_not_a_finding(): void
    {
        $this->assertSame([], array_diff(Finding::VERDICTS, ['wrong', 'asked', 'unknown', 'tax', 'meant']));
        $this->threeStores(['price' => '10', 'is_tax_inside' => false], ['price' => '10.4', 'is_tax_inside' => false]);
        $told = $this->audit('prices_apart');

        $this->assertSame([], $this->rows($told, 'findings'));
        $this->assertNull($this->block($told, 'explained'));
    }

    /** @return array<string, mixed> */
    private function audit(string $kind): array
    {
        $this->app->forgetScopedInstances();

        return $this->opens('commerce.audit', ['state' => $kind]);
    }

    /**
     * One article in two stores, whose orders are taxed with 15 of a hundred.
     *
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     */
    private function threeStores(array $one, array $other): void
    {
        $this->sold('t1', '115', ['tax' => '15'], [['sku' => 'OTHER', 'product_key' => 'zz', 'total' => '115', 'tax' => '15']]);
        $this->sold('t2', '115', ['tax' => '15'], [['sku' => 'OTHER', 'product_key' => 'zz', 'total' => '115', 'tax' => '15']], 'storeTwo');
        $this->offers($this->of['store'], 'a1', ['sku' => 'SAME', 'seen_at' => '2026-06-01T09:00:00Z', ...$one]);
        $this->offers($this->of['storeTwo'], 'b1', ['sku' => 'SAME', 'seen_at' => '2026-06-01T09:00:00Z', ...$other]);
        $this->findThings($this->ours, 'product');
    }

    private function third(): ConnectSource
    {
        return $this->giveSource($this->accountOf($this->ours, 'invented_market'), $this->ours, 'marketplace', 'market-1');
    }
}
