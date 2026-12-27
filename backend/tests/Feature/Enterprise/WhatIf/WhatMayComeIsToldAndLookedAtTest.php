<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\WhatIf;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\WhatIf\Coming\WhatCame;
use App\Domain\Intelligence\Grain;
use App\Domain\Strategy\Board\Calibrations;
use App\Models\EnterpriseForecast;
use App\Models\StrategyCalibration;
use App\Models\User;
use App\Models\WhatIfScenario;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** Nobody is contacted and nothing is changed at a platform; every shop, account and amount here is invented. */
final class WhatMayComeIsToldAndLookedAtTest extends TestCase
{
    use AdvertisingOfTheWorld;
    use RefreshDatabase;

    private CarbonImmutable $begins;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-01 09:00', 'Asia/Kuwait'));
        $this->begins = Grain::bucketStart('week', BusinessTime::today());
        $this->travelTo($this->begins->setTime(9, 0));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_TECHNOLOGY, P::ENTERPRISE_SIMULATE, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW]);
        $this->everythingIsReadSince('2025-12-01');
    }

    /** @return array<string, mixed> with the blocks by their names */
    private function answerOf(string $key, array $question = [], ?User $by = null): array
    {
        $told = $this->actingAs($by ?? $this->owner, 'sanctum')->getJson('/api/v1/enterprise/views/'.$key.'?'.http_build_query(['companies' => (string) $this->ours->id, 'currency' => 'KWD', ...$question]))->assertOk()->json('data');

        return ['blocks' => array_column($told['blocks'], null, 'key')] + $told;
    }

    /** One order a day, and every week each is worth ten more: a line anybody can see. */
    private function weeks(int $many, ?\Closure $worth = null): void
    {
        $shop = $this->sources($this->ours)['store'];

        for ($week = $many; $week > 0; $week--) {
            $first = $this->begins->subWeeks($week);
            $this->sold($shop, $first->toDateString(), $first->addDays(6)->toDateString(), 1, (string) ($worth === null ? 100 + 10 * ($many - $week) + ($week % 2 === 0 ? 4 : -4) : $worth($many - $week)));
        }
    }

    #[Test]
    public function a_line_is_seen_ahead_and_told_with_its_range_and_its_miss(): void
    {
        $this->weeks(20);
        $page = $this->answerOf('commerce.ahead');
        $value = array_column($page['blocks']['at_a_glance']['tiles'], null, 'key')['order_value']['value'];
        $this->assertSame('range', $value['state']);
        // The twentieth week each order was worth 290 or thereabouts, so the next one is worth some 300.
        $this->assertTrue((float) $value['low'] < 300 && (float) $value['high'] > 300 && (float) $value['low'] > 270 && (float) $value['high'] < 330);
        $sure = array_column($page['blocks']['how_sure']['rows'], 'cells', 'key');
        $this->assertSame('coming.told.offered', substr($sure['order_value']['state']['said']['key'] ?? $sure['order_value']['state']['key'], strlen('enterprise_whatif.')));
        // One order every day of every week: no method can do better than saying "seven again".
        $this->assertStringContainsString('no_better', json_encode($sure['orders']['state']));
        $this->assertArrayHasKey('course_order_value', $page['blocks']);
    }

    #[Test]
    public function too_short_a_history_says_how_much_it_takes(): void
    {
        $this->weeks(5);
        $page = $this->answerOf('commerce.ahead');
        $value = array_column($page['blocks']['at_a_glance']['tiles'], null, 'key')['order_value']['value'];
        $this->assertSame('unavailable', $value['state']);
        $this->assertStringContainsString('"insufficient_history"', json_encode($value));
        $this->assertStringContainsString('12 are needed', json_encode($value));
    }

    #[Test]
    public function a_process_is_seen_ahead_by_what_its_cases_took_month_by_month(): void
    {
        $step = static fn (string $case, string $what, CarbonImmutable $at, bool $isEnd): array => ['key' => $case.$what, 'seen_at' => $at->utc()->toIso8601ZuluString(), 'process' => 'returns', 'case_key' => $case, 'activity' => $what, 'at' => $at->utc()->toIso8601ZuluString(), 'is_end' => $isEnd];
        $first = BusinessTime::today()->startOfMonth()->subMonthsNoOverflow(13)->setTime(8, 0);
        // What the log begins with is not known whole, and every month after it a return takes four hours longer.
        $rows = [$step('r0', 'asked', $first->subMonth(), false), $step('r0', 'back', $first->subMonth()->addHour(), true)];

        for ($month = 0; $month < 13; $month++) {
            $asked = $first->addMonthsNoOverflow($month)->addDays(4);
            array_push($rows, $step('r'.($month + 1), 'asked', $asked, false), $step('r'.($month + 1), 'back', $asked->addHours(40 + 4 * $month), true));
        }

        $this->takeIn($this->sources($this->ours)['store'], 'case_events', $rows);
        $page = $this->answerOf('excellence.ahead');
        $tile = $page['blocks']['at_a_glance']['tiles'][0];
        $this->assertSame('estimated', $tile['value']['state'], json_encode($tile));
        // Thirteen months from 40 to 88 hours: the next in line is 92.
        $this->assertEqualsWithDelta(92, (float) $tile['value']['value'], 3);
        $this->assertCount(1, $page['blocks']['at_a_glance']['tiles'], 'A process nobody works by takes no place.');
    }

    #[Test]
    public function what_services_will_cost_is_seen_by_the_month_and_how_long_a_parcel_takes_by_the_week(): void
    {
        $this->everythingIsReadSince('2025-04-01');
        $sources = $this->sources($this->ours);
        $first = BusinessTime::today()->startOfMonth();
        // Each month the services cost ten more, from 100 to 230, and the month that goes on is in no line.
        $this->takeIn($sources['project'], 'cost_lines', array_map(static fn (int $back): array => [
            'key' => "c{$back}", 'seen_at' => $first->subMonthsNoOverflow($back)->addDays(10)->utc()->toIso8601ZuluString(), 'on_day' => $first->subMonthsNoOverflow($back)->addDays(9)->toDateString(),
            'service' => 'Invented hosting', 'category' => 'compute', 'kind' => 'usage', 'amount' => (string) (240 - 10 * $back), 'currency' => 'KWD',
        ], range(1, 14)));
        $cost = array_column($this->answerOf('technology.ahead')['blocks']['at_a_glance']['tiles'], null, 'key')['service_cost']['value'];
        $this->assertContains($cost['state'], ['estimated', 'range'], json_encode($cost));
        $this->assertEqualsWithDelta(240, (float) ($cost['value'] ?? ((float) $cost['low'] + (float) $cost['high']) / 2), 5);

        // Each week a parcel is on its way six hours longer.
        $this->takeIn($sources['carrier'], 'parcels', array_map(function (int $back): array {
            $made = $this->begins->subWeeks($back)->addDay()->setTime(8, 0);
            $come = $made->addHours(24 + 6 * (16 - $back));

            return ['key' => "p{$back}", 'seen_at' => $come->utc()->toIso8601ZuluString(), 'direction' => 'out', 'state' => 'delivered', 'made_at' => $made->utc()->toIso8601ZuluString(), 'delivered_at' => $come->utc()->toIso8601ZuluString()];
        }, range(2, 16)));
        $days = array_column($this->answerOf('supply.ahead')['blocks']['at_a_glance']['tiles'], null, 'key')['parcel_days']['value'];
        $this->assertContains($days['state'], ['estimated', 'range'], json_encode($days));
        // From one day to four and a half: the two weeks after the last one that came go on from there.
        $this->assertEqualsWithDelta(5, (float) ($days['value'] ?? ((float) $days['low'] + (float) $days['high']) / 2), 0.5);
    }

    #[Test]
    public function the_tower_sets_areas_beside_each_other_and_leaves_out_what_a_reader_may_not_see(): void
    {
        $this->weeks(20);
        $this->assertSame(['store_sales', 'orders'], array_values(array_intersect(array_column($this->answerOf('tower.ahead')['blocks']['at_a_glance']['tiles'], 'key'), ['store_sales', 'orders'])));
        $clerk = $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW], [$this->books['ours']->id]);
        $page = $this->answerOf('tower.ahead', [], $clerk);
        $this->assertSame(['orders'], array_column($page['blocks']['at_a_glance']['tiles'], 'key'));
        $this->assertStringNotContainsString('marketing', json_encode($page['blocks']['ways']['leads']));
    }

    /** The word is said on the first day of a week, stands whatever comes later, and beside it is put what came. */
    #[Test]
    public function the_first_word_of_a_week_stands_and_what_came_is_put_beside_it(): void
    {
        $this->weeks(20);
        app(WhatCame::class)->look($this->ours);
        $one = EnterpriseForecast::query()->withoutGlobalScopes()->where('figure', 'order_value')->sole();
        $this->assertSame([$this->begins->toDateString(), 286.0, null], [$one->starts_on->toDateString(), round((float) $one->simple), $one->came]);
        $this->assertEqualsWithDelta(300, (float) $one->value, 3);
        app(WhatCame::class)->look($this->ours);
        $this->assertSame(1, EnterpriseForecast::query()->withoutGlobalScopes()->where('figure', 'order_value')->count());

        try {
            DB::transaction(static fn () => $one->update(['value' => '310']));
            $this->fail('A forecast could be written over.');
        } catch (QueryException $refused) {
            $this->assertStringContainsString('never written over', $refused->getMessage());
        }

        $one->refresh();
        $shop = $this->sources($this->ours)['store'];
        $this->sold($shop, $this->begins->toDateString(), $this->begins->addDays(6)->toDateString(), 1, '900', ['number_ends' => 'z']);
        // In the middle of a week nothing new is said, and what came waits until its last orders were told.
        $this->travelTo($this->begins->addDays(8)->setTime(9, 0));
        app(WhatCame::class)->look($this->ours);
        $this->assertNull($one->refresh()->came);
        $this->travelTo($this->begins->addDays(10)->setTime(9, 0));
        app(WhatCame::class)->look($this->ours);
        $this->assertSame('900.000000', $one->refresh()->came);
        $this->assertFalse($one->wasInside());
        $this->assertSame(1, EnterpriseForecast::query()->withoutGlobalScopes()->where('figure', 'order_value')->count());

        $came = $this->answerOf('commerce.ahead')['blocks']['came']['rows'];
        $this->assertStringContainsString('inside.above', json_encode(array_column($came, 'cells')));
    }

    /** One that missed again and again is put to a person, by the rule that holds for recommendations, and nobody else decides it. */
    #[Test]
    public function one_that_misses_often_is_put_to_a_person_before_it_is_told_as_less_sure(): void
    {
        $this->weeks(20);

        foreach (range(1, 6) as $back) {
            $first = $this->begins->subWeeks($back + 1);
            EnterpriseForecast::query()->create([
                'legal_entity_id' => $this->ours->id, 'figure' => 'order_value', 'grain' => 'week', 'currency' => 'KWD', 'starts_on' => $first->toDateString(), 'ends_on' => $first->addDays(6)->toDateString(), 'made_at' => $first->setTime(5, 0)->utc(),
                'method' => 'linear_trend', 'version' => 'v', 'value' => '10', 'lower' => '9', 'upper' => '11', 'simple' => '10',
            ]);
        }

        app(WhatCame::class)->look($this->ours);
        $one = StrategyCalibration::query()->withoutGlobalScopes()->where('kind', 'forecast:order_value')->sole();
        $this->assertSame([StrategyCalibration::SUGGESTED, 6, 0], [$one->state, $one->counts['wrong'], $one->counts['useful']]);
        $this->assertFalse(app(Calibrations::class)->isLessSure((int) $this->ours->id, 'forecast:order_value'));
        $this->assertSame([], $this->inCompany($this->ours, $this->owner, fn (): array => app(Calibrations::class)->decide($one, true, 'It missed six weeks.', $this->owner)));
        $this->assertStringContainsString('coming.less_sure', json_encode($this->answerOf('commerce.ahead')['blocks']['to_know']));
    }

    #[Test]
    public function what_came_of_a_kept_scenario_is_put_beside_its_three_cases_and_changes_none(): void
    {
        $at = $this->sources($this->ours);
        $this->weeks(6, static fn (): int => 1000);
        $this->advertised($at['ads'], 'c-1', $this->begins->subWeeks(4)->toDateString(), $this->begins->subDay()->toDateString(), ['spend' => '100', 'orders' => 1, 'value' => '1000']);
        $days = ['start' => $this->begins->subWeeks(4)->toDateString(), 'end' => $this->begins->subDay()->toDateString(), 'starts_on' => $this->begins->toDateString()];
        $url = '/api/v1/enterprise/views/what-if';
        $only = '?companies='.$this->ours->id;
        $run = $this->actingAs($this->owner, 'sanctum')->postJson($url.'/models/marketing_budget/run'.$only, [...$days, 'whole' => ['margin' => '40']])->assertOk()->json('data');
        $kept = $this->postJson($url.'/scenarios'.$only, [...$days, 'whole' => ['margin' => '40'], 'model' => 'marketing_budget', 'ground' => $run['ground'], 'name' => 'As it was'])->assertCreated()->json('data');
        $this->assertStringContainsString('came.waits', json_encode($kept['came']));

        $this->travelTo($this->begins->addDays(31)->setTime(9, 0));
        $this->sold($at['store'], $this->begins->toDateString(), $this->begins->addDays(27)->toDateString(), 1, '2000', ['number_ends' => 'z']);
        $this->advertised($at['ads'], 'c-1', $this->begins->toDateString(), $this->begins->addDays(27)->toDateString(), ['spend' => '100', 'orders' => 1, 'value' => '2000']);
        app(WhatCame::class)->look($this->ours);

        $after = $this->actingAs($this->owner, 'sanctum')->getJson($url.'/scenarios/'.$kept['id'].$only)->assertOk()->json('data');
        $this->assertSame($kept['blocks'], $after['blocks']);
        $sales = array_column($after['came'][0]['rows'], 'cells', 'key')['sales'];
        // 28 orders of 2,000 came; 28 of 1,000 were supposed.
        $this->assertSame(['56000', '28000'], [self::plain($sales['came']), self::plain($sales['middle'])]);
        $this->assertNotNull(WhatIfScenario::query()->withoutGlobalScopes()->findOrFail($kept['id'])->came_at);
    }

    #[Test]
    public function the_advice_about_accounts_says_what_was_learned_and_leads_to_the_question(): void
    {
        $at = $this->sources($this->ours);
        $this->weeks(6);
        $this->advertised($at['ads'], 'c-1', $this->begins->subWeeks(4)->toDateString(), $this->begins->subDay()->toDateString(), ['spend' => '100', 'orders' => 1, 'value' => '1000']);
        $page = $this->answerOf('marketing.scaling', ['start' => $this->begins->subWeeks(4)->toDateString(), 'end' => $this->begins->subDay()->toDateString()]);
        $this->assertStringContainsString('scaling.states.no_better_than_no_effect', json_encode($page['blocks']['learned']['rows']));
        $this->assertStringStartsWith('/what-if?model=marketing_budget', $page['blocks']['ways']['leads'][0]['link']);
    }
}
