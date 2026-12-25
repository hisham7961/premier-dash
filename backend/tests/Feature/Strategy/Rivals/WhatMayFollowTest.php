<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Rivals;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Rivals\Outlooks;
use App\Domain\Strategy\Rivals\Responses;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Models\StrategyRivalResponse;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RivalsWorld;
use Tests\TestCase;

/** What the dated series of a competitor show, what that would come to for us, and what somebody does about it. */
final class WhatMayFollowTest extends TestCase
{
    use RefreshDatabase;
    use RivalsWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
    }

    #[Test]
    public function a_price_that_rises_month_after_month_is_a_change_an_assumption_and_a_forecast_and_each_says_which(): void
    {
        [$quay, $item] = $this->rose();
        $this->monthly($quay, $item, 14, static fn (int $month): string => bcadd('2.000', bcmul('0.050', (string) $month, 3), 3));
        $this->think();

        $told = collect($this->say('GET', 'rival-outlooks?rival='.$quay)->assertOk()->json('data'))->keyBy('kind.value');
        $this->assertSame(['forecast', 'hypothesis', 'observed_change'], $told->keys()->sort()->values()->all());
        $this->assertStringContainsString('13 times without lowering it: 32.5%', $told['observed_change']['said']['text']);
        // A day in a sentence reads as people write it, in both languages.
        $this->assertStringContainsString('since 10 April 2026', $told['observed_change']['said']['text']);
        $this->assertStringContainsString('10 أبريل 2026', $told['observed_change']['said']['text_ar']);
        $this->assertStringContainsString('in August 2027', $told['forecast']['said']['text']);
        $this->assertCount(3, $told['hypothesis']['instead']);
        $this->assertContains('strategy_rivals.ahead.no_intention', array_column($told['hypothesis']['limits'], 'key'));

        $forecast = $told['forecast'];
        $this->assertSame(['month', 14, 3], [$forecast['forecast']['grain'], $forecast['forecast']['sample'], count($forecast['forecast']['points'])]);
        $this->assertNotNull($forecast['forecast']['accuracy']['mape']);
        $this->assertSame('1', $forecast['forecast']['method_version']);
        $this->assertStringEndsWith(', version 1', $forecast['forecast']['method_label']['en']);
        $this->assertStringEndsWith('، الإصدار 1', $forecast['forecast']['method_label']['ar']);
        $this->assertSame(['2027-06-01', '2027-08-31'], [$forecast['expected_from'], $forecast['expected_to']]);
        $this->assertContains('strategy_rivals.ahead.rests_on', array_column($forecast['limits'], 'key'));

        // Said once, however often it is worked out.
        $this->think();
        $this->assertCount(3, $this->say('GET', 'rival-outlooks?rival='.$quay)->json('data'));
    }

    #[Test]
    public function what_was_expected_is_laid_beside_what_came(): void
    {
        [$quay, $item] = $this->rose();
        $this->monthly($quay, $item, 14, static fn (int $month): string => bcadd($month % 2 === 0 ? '2.000' : '2.015', bcmul('0.050', (string) $month, 3), 3));
        $this->think();
        $this->travelTo('2027-07-20 08:00:00');
        $this->asks($quay, $item, '2027-07-20', '2.760');
        $this->travelTo('2027-09-02 08:00:00');
        $this->think();

        $this->say('GET', 'rival-outlooks?state=settled')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.came_to.0.seen', null)->assertJsonPath('data.0.came_to.1.seen', '2.760')->assertJsonPath('data.0.came_to.1.is_inside', true);
    }

    #[Test]
    public function too_few_readings_are_something_to_watch_and_no_forecast(): void
    {
        [$quay, $item] = $this->rose();
        $this->monthly($quay, $item, 3, static fn (int $month): string => ['2.000', '2.100', '2.000'][$month]);
        $this->think();

        $told = $this->say('GET', 'rival-outlooks')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame(['to_watch', 'unknown', null], [$told['kind']['value'], $told['confidence']['level'], $told['forecast']]);
        $this->assertSame('strategy_rivals.ahead.too_short', $told['limits'][0]['key']);
        $this->say('POST', "rival-outlooks/{$told['id']}/watch", ['until' => '2027-07-15'])->assertCreated();
        $this->assertSame(1, Task::query()->withoutGlobalScopes()->where('kind', 'strategy.rival_watch')->count());
    }

    #[Test]
    public function one_campaign_is_no_pattern_and_three_at_even_distances_are_an_assumption_with_days(): void
    {
        [$quay, $item] = $this->rose();
        $offer = fn (string $on) => $this->asks($quay, $item, $on, '1.500', ['kind' => 'offer']);
        $offer('2027-01-10');
        $this->think();
        $this->say('GET', 'rival-outlooks')->assertJsonPath('data.0.said.key', 'strategy_rivals.ahead.one_campaign')->assertJsonPath('data.0.kind.value', 'to_watch');

        // Sixty and sixty-two days apart, and seen without an offer in between: the next between 11 and 13 July.
        array_map(fn (string $on) => $this->asks($quay, $item, $on, '2.000'), ['2027-02-10', '2027-02-24', '2027-04-10', '2027-04-24']);
        $offer('2027-03-11');
        $offer('2027-05-12');
        $this->think();
        $told = $this->say('GET', 'rival-outlooks')->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame(['hypothesis', '2027-07-11', '2027-07-13', 'low'], [$told['kind']['value'], $told['expected_from'], $told['expected_to'], $told['confidence']['level']]);
        $this->assertNotEmpty($told['instead']);

        $this->travelTo('2027-08-01 08:00:00');
        $this->think();
        $this->say('GET', 'rival-outlooks')->assertJsonPath('data.0.said.key', 'strategy_rivals.ahead.rhythm_broken');
    }

    #[Test]
    public function an_offer_that_stands_on_every_look_is_one_campaign_and_nothing_is_expected_of_it(): void
    {
        [$quay, $item] = $this->rose();

        foreach (['2027-02-10', '2027-03-12', '2027-04-11', '2027-05-11', '2027-06-10'] as $day) {
            $this->asks($quay, $item, $day, '2.000');
            $this->asks($quay, $item, $day, '1.500', ['kind' => 'offer']);
        }

        // Announced for July is not begun in June.
        $other = $this->shows($quay, '2027-06-10', ['name' => 'Lily soap 100 g']);
        $this->asks($quay, $other, '2027-06-10', '1.000', ['kind' => 'offer', 'valid_from' => '2027-07-20']);
        $this->think();

        $told = collect($this->say('GET', 'rival-outlooks')->assertOk()->json('data'))->firstWhere('subject', 'campaigns');
        $this->assertSame(['to_watch', 'strategy_rivals.ahead.one_campaign', '2027-02-10', null], [$told['kind']['value'], $told['said']['key'], $told['basis']['starts'][0], $told['expected_from']]);
        $this->assertSame(1, $told['basis']['campaigns']);
    }

    #[Test]
    public function campaigns_of_every_month_are_a_rhythm_and_only_a_month_that_stands_out_is_a_season(): void
    {
        [$quay, $item] = $this->rose();
        $campaign = function (string $on) use (&$quay, &$item): void {
            $this->asks($quay, $item, $on, '1.500', ['kind' => 'offer']);
            $this->asks($quay, $item, CarbonImmutable::parse($on)->addDays(12)->toDateString(), '2.000');
        };

        for ($month = 0; $month < 14; $month++) {
            $campaign(CarbonImmutable::parse('2026-05-01')->addMonths($month)->toDateString());
        }

        $this->think();
        $told = $this->say('GET', 'rival-outlooks')->assertOk()->json('data');
        $this->assertSame(['campaigns'], array_column($told, 'subject'));
        $this->assertStringContainsString('14 campaigns about 30 days apart', $told[0]['said']['text']);

        // Two Novembers beside a March: a month of its own.
        $dune = $this->named('Dune Care');
        [$quay, $item] = [$dune, $this->shows($dune, '2025-01-02', ['name' => 'Rose shampoo 250 ml'])];
        array_map($campaign, ['2025-11-20', '2026-03-05', '2026-11-22']);
        $this->think();
        $this->say('GET', 'rival-outlooks?rival='.$dune)->assertJsonPath('data.0.subject', 'season')->assertJsonPath('data.0.expected_from', '2027-11-01');
    }

    #[Test]
    public function a_run_names_the_day_of_its_last_move_and_is_not_expected_to_go_on_once_the_price_stands_still(): void
    {
        [$quay, $item] = $this->rose();
        $this->monthly($quay, $item, 14, static fn (int $month): string => ['2.000', '2.100', '2.200'][$month] ?? '2.300');
        $this->think();

        $told = collect($this->say('GET', 'rival-outlooks')->assertOk()->json('data'))->where('subject', 'price_run')->values();
        // From 10 April 2026 to 10 July 2026 it rose three times, and never since.
        $this->assertSame(['observed_change'], $told->pluck('kind.value')->all());
        $this->assertStringContainsString('3 times without lowering it: 15% since 10 April 2026. The last time was on 10 July 2026.', $told[0]['said']['text']);
        $this->assertStringContainsString('10 يوليو 2026', $told[0]['said']['text_ar']);
    }

    #[Test]
    public function a_forecast_is_settled_and_laid_beside_ours_by_the_prices_of_its_own_line(): void
    {
        [$quay, $item] = $this->rose();
        $this->monthly($quay, $item, 14, static fn (int $month): string => bcadd($month % 2 === 0 ? '2.000' : '2.015', bcmul('0.050', (string) $month, 3), 3));
        $this->asks($quay, $item, '2027-06-14', '2.700');
        $this->asks($quay, $item, '2027-06-14', '1.500', ['kind' => 'offer']);
        $this->think();

        // The list price is what is expected, so the list price is what stands before it: 2.700 beside 2.000, and not the offer.
        $forecast = collect($this->say('GET', 'rival-outlooks')->json('data'))->firstWhere('kind.value', 'forecast');
        $position = $this->say('GET', "rival-outlooks/{$forecast['id']}/effect")->assertOk()->json('data.position');
        $this->assertSame('35.0', $position['now']['percent']);
        $this->assertGreaterThan(35, (float) $position['after']['percent']);

        $this->travelTo('2027-07-20 08:00:00');
        $this->asks($quay, $item, '2027-07-20', '2.760');
        $this->asks($quay, $item, '2027-07-20', '9.000', ['place' => 'KW', 'tax' => 'excluded']);
        $this->travelTo('2027-09-02 08:00:00');
        $this->think();
        $this->say('GET', 'rival-outlooks?state=settled')->assertOk()->assertJsonPath('data.0.came_to.1.seen', '2.760')->assertJsonPath('data.0.came_to.1.is_inside', true);
    }

    #[Test]
    public function an_effect_says_where_we_stand_as_the_comparison_does_and_names_an_offer_as_one(): void
    {
        [$quay, $item] = $this->rose();
        $change = $this->lowered($quay, $item);
        $this->asks($quay, $item, '2027-06-14', '1.200', ['kind' => 'offer', 'valid_until' => '2027-06-20']);
        $effect = fn (): array => $this->say('GET', "rival-changes/{$change}/effect")->assertOk()->json('data');

        // 1.200 beside 2.000 while the offer holds, and the list price of 1.500 once it does not.
        $told = $effect();
        $this->assertSame('-40.0', $told['position']['now']['percent']);
        $this->assertContains('strategy_rivals.effect.beside_an_offer', array_column($told['limits'], 'key'));
        $this->travelTo('2027-06-22 08:00:00');
        $this->assertSame('-25.0', $effect()['position']['now']['percent']);

        $this->travelTo('2027-08-15 08:00:00');
        $this->assertSame([null, 'strategy_rivals.compare.not_seen_lately'], [$effect()['position']['now'], $effect()['position']['why_none']['key']]);
        $this->say('GET', 'rival-comparisons')->assertJsonPath('data.rows.0.cells.0.why.0.key', 'strategy_rivals.compare.not_seen_lately');
    }

    #[Test]
    public function an_effect_is_supposed_in_cases_and_shown_only_to_who_may_read_the_figures(): void
    {
        $soap = $this->sold('2027-06-01', '100', '200.000');
        [$quay, $item] = $this->rose([$soap]);
        $change = $this->lowered($quay, $item);

        $told = $this->actingAs($this->owner)->getJson($this->at("rival-changes/{$change}/effect"))->assertOk()->assertJsonPath('meta.withheld', false)->json('data');
        $this->assertSame('200.000', $told['accounts'][0]['now']['revenue']['value']);
        // A tenth and a quarter fewer sales at the same price.
        $this->assertSame(['200.000', '180.000', '150.000'], array_map(static fn (array $case): string => $case['revenue']['value'], $told['accounts'][0]['cases']));
        $this->assertContains('strategy_rivals.effect.supposed', array_column($told['limits'], 'key'));
        $keys = array_column($told['responses'], 'key');
        $this->assertSame(Responses::DO_NOTHING, $keys[0]);
        $this->assertGreaterThan(3, count($keys));

        foreach ($told['responses'] as $response) {
            $this->assertNotSame('', $response['downside']['text'].$response['success']['text']);
        }

        // Another case, as somebody supposes it: a tenth fewer at a price five percent lower are 171.
        $this->actingAs($this->owner)->getJson($this->at("rival-changes/{$change}/effect?suppose[0][volume]=-10&suppose[0][price]=-5"))->assertOk()
            ->assertJsonPath('data.accounts.0.cases.0.revenue.value', '171.000');

        $hidden = $this->say('GET', "rival-changes/{$change}/effect")->assertOk()->assertJsonPath('meta.withheld', true);
        $this->assertStringNotContainsString('200.000', $hidden->getContent());
        $this->assertStringNotContainsString('180.000', $hidden->getContent());
    }

    #[Test]
    public function an_answer_is_chosen_carried_out_and_looked_at_and_no_price_of_ours_moves(): void
    {
        $soap = $this->sold('2027-06-01', '100', '200.000');
        [$quay, $item] = $this->rose([$soap]);
        $change = $this->lowered($quay, $item);
        $choice = ['change' => $change, 'chosen' => 'differentiate', 'because' => 'Ours is made without sulphate', 'metric' => 'revenue', 'review_on' => '2027-07-15'];

        $this->say('POST', 'rival-responses', ['review_on' => '2027-06-15'] + $choice)->assertStatus(422)->assertJsonPath('details.0.code', 'review_is_not_ahead');
        $this->say('POST', 'rival-responses', ['chosen' => 'answer_reviews'] + $choice)->assertStatus(422)->assertJsonPath('details.0.code', 'not_an_answer_to_this');
        $answer = $this->actingAs($this->owner)->postJson($this->at('rival-responses'), $choice)->assertCreated()->assertJsonCount(1, 'data.tasks')->json('data');
        $this->say('POST', 'rival-responses', $choice)->assertStatus(422)->assertJsonPath('details.0.code', 'chosen_already');
        // The figures it rests on are the owner's to read, so the answer is not there for somebody who may not.
        $this->say('GET', "rival-responses/{$answer['id']}")->assertNotFound();
        $this->say('GET', 'rival-responses')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.withheld', true);

        $move = fn (array $with) => $this->actingAs($this->owner)->patchJson($this->at("rival-responses/{$answer['id']}"), $with);
        $move(['state' => 'looked_at', 'lesson' => 'Too early'])->assertStatus(422)->assertJsonPath('details.0.code', 'nobody_carried_it_out');
        $move(['state' => 'carried_out', 'on' => '2027-06-15', 'note' => 'New text on the page'])->assertOk()->assertJsonPath('data.state.value', 'carried_out');
        $this->travelTo('2027-07-15 08:00:00');
        $this->sold('2027-07-01', '110', '220.000');

        // Thirty days on each side: 200 before, 220 after, a tenth more, and nobody says why.
        $outcome = $move(['state' => 'looked_at', 'lesson' => 'Worth repeating'])->assertOk()->json('data.outcome');
        $this->assertSame([30, '200.000', '220.000', '10.0'], [$outcome['days'], $outcome['accounts'][0]['before']['value'], $outcome['accounts'][0]['after']['value'], $outcome['accounts'][0]['percent']['value']]);
        $this->assertSame('strategy_rivals.outcome.no_cause', $outcome['said']['key']);
        $move(['state' => 'dropped', 'lesson' => 'Over'])->assertStatus(422)->assertJsonPath('details.0.code', 'not_from_here');
        $this->assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyRivalResponse::query()->whateverItNeeds()->count()));
    }

    #[Test]
    public function a_price_that_never_moved_and_a_reading_in_doubt_say_no_more_than_they_can(): void
    {
        [$quay, $item] = $this->rose();
        $this->monthly($quay, $item, 6, static fn (): string => '2.000');
        $this->think();

        $this->say('GET', 'rival-outlooks')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(3, Outlooks::LEAST_CAMPAIGNS);
    }

    /**
     * @param  list<int>  $products
     * @return array{int, int}
     */
    private function rose(array $products = []): array
    {
        $this->weSell($this->ours, ['offer.shampoo' => ['name' => 'Rose shampoo 250 ml', 'gtin' => '6291041500213', 'product_ids' => $products, 'price' => ['amount' => '2.000', 'currency' => 'KWD', 'on' => '2027-06-10', 'place' => 'OM', 'tax' => 'included', 'shipping' => 'extra']]]);
        $quay = $this->named('Quay Goods');

        return [$quay, $this->shows($quay, '2026-01-02', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']])];
    }

    /** What one order brought in for the one product there is. @return int the product */
    private function sold(string $on, string $quantity, string $amount): int
    {
        $books = $this->mirror('ours');
        $known = DB::table('products')->where('name', 'Rose shampoo')->value('odoo_id') ?? $books->product('Rose shampoo');
        $order = $books->order('S'.$on, $on, [['ordered' => $quantity, 'subtotal' => $amount, 'product' => $known]]);
        $product = (int) DB::table('products')->where('name', 'Rose shampoo')->value('id');
        DB::table('sales_order_items')->where('sales_order_id', $order->id)->update(['product_id' => $product]);

        return $product;
    }

    private function lowered(int $rival, int $item): int
    {
        $this->asks($rival, $item, '2027-06-01', '2.000');
        $this->asks($rival, $item, '2027-06-14', '1.500');

        return $this->say('GET', 'rival-changes?dimension=price')->json('data.0.id');
    }

    /** One reading a month, the last in the month that is over.  @param  \Closure(int): string  $amount */
    private function monthly(int $rival, int $item, int $months, \Closure $amount): void
    {
        for ($month = 0; $month < $months; $month++) {
            $this->asks($rival, $item, CarbonImmutable::parse('2027-05-10')->subMonths($months - 1 - $month)->toDateString(), $amount($month));
        }
    }

    private function think(): void
    {
        $this->unattended($this->ours, fn () => app(RivalsAtWork::class)->think(app(CompanyKnowledge::class)->of($this->ours), now()->addMinutes(5)->toDateTimeImmutable()));
    }

    private function at(string $where): string
    {
        return '/api/v1/strategy/companies/'.$this->ours->id.'/'.$where;
    }
}
