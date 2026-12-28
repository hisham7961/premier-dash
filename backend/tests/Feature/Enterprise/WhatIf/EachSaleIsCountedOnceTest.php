<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\WhatIf;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\WhatIf\Coming\WhatCame;
use App\Domain\Intelligence\Grain;
use App\Models\ConnectSource;
use App\Models\StrategyCalibration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** What is sold stands once in an answer, however many campaigns, weeks and areas speak of it, and what came is held only against what foretold it. */
final class EachSaleIsCountedOnceTest extends TestCase
{
    use AdvertisingOfTheWorld;
    use RefreshDatabase;

    /** Spends of a day, week by week, that go up and down without an order of their own. */
    private const array SPENDS = [40, 90, 20, 120, 60, 150, 30, 100, 70, 130, 50, 110, 25, 140, 80, 35, 95, 45, 125, 65];

    private CarbonImmutable $begins;

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-01 09:00', 'Asia/Kuwait'));
        $this->begins = Grain::bucketStart('week', BusinessTime::today());
        $this->travelTo($this->begins->setTime(9, 0));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_SIMULATE, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW]);
        $this->everythingIsReadSince($this->begins->subWeeks(20)->toDateString());
        $this->at = $this->sources($this->ours);
    }

    /** @param  array<string, mixed>  $body  @return array<string, mixed> */
    private function ask(string $path, array $body): array
    {
        return $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/enterprise/views/what-if'.$path.'?companies='.$this->ours->id, $body)->assertSuccessful()->json('data');
    }

    /** @param  array<string, mixed>  $body */
    private function keep(string $model, array $body, string $name): int
    {
        return (int) $this->ask('/scenarios', [...$body, 'model' => $model, 'ground' => $this->ask("/models/{$model}/run", $body)['ground'], 'name' => $name])['id'];
    }

    /** @return array<string, ?string> the middle case by its lines */
    private static function middle(array $told): array
    {
        return array_map(static fn (array $one): ?string => self::plain($one['values']['middle']), array_column(array_column($told['blocks'], null, 'key')['cases']['questions'], null, 'key'));
    }

    /** @param  array<string, mixed>  $with  @return array<string, mixed> of the four weeks before today, for as long from today on */
    private function fourWeeks(array $with = []): array
    {
        return ['start' => $this->begins->subWeeks(4)->toDateString(), 'end' => $this->begins->subDay()->toDateString(), 'starts_on' => $this->begins->toDateString(), 'whole' => ['margin' => '45'], ...$with];
    }

    /**
     * Twenty weeks: what each campaign spends in a day, and what the shop sells in one.
     *
     * @param  \Closure(int): list<int>  $spent  by the week, for each campaign
     * @param  \Closure(int): int  $sold
     */
    private function weeks(\Closure $spent, \Closure $sold): int
    {
        $all = 0;

        foreach (array_keys(self::SPENDS) as $at) {
            [$first, $last] = [$this->begins->subWeeks(20 - $at)->toDateString(), $this->begins->subWeeks(19 - $at)->subDay()->toDateString()];

            foreach ($spent($at) as $number => $spend) {
                $this->advertised($this->at['ads'], 'c-'.$number, $first, $last, ['spend' => (string) $spend]);
            }

            $this->sold($this->at['store'], $first, $last, 1, (string) $sold($at));
            $all += $at >= 16 ? 7 * $sold($at) : 0;
        }

        return $all;
    }

    #[Test]
    public function two_campaigns_that_go_up_and_down_together_share_what_was_sold(): void
    {
        $sold = $this->weeks(static fn (int $at): array => [1 => self::SPENDS[$at], 2 => self::SPENDS[$at]], static fn (int $at): int => 200 + 8 * self::SPENDS[$at]);
        $told = $this->ask('/models/marketing_budget/run', $this->fourWeeks(['of' => ['by' => 'campaign']]));

        // As much again as before brings what was sold, and not twice of it. A return has two places, so it is not to the fils.
        $this->assertEqualsWithDelta($sold, (float) self::middle($told)['sales'], 25);
        $said = json_encode($told['blocks']);
        $this->assertStringContainsString('limits.marketing_budget.return_is_assumed', $said);
        $this->assertStringContainsString('advice.nothing_learned', $said);
        $this->assertStringContainsString('ground.not_told_apart', $said);
    }

    #[Test]
    public function what_one_campaign_was_seen_to_bring_is_not_given_to_another_or_told_as_sold_without_it(): void
    {
        // The first brings 4 for each amount. The second spends the same every day, so nobody can say what it brings.
        $sold = $this->weeks(static fn (int $at): array => [1 => self::SPENDS[$at], 2 => 100], static fn (int $at): int => 600 + 4 * self::SPENDS[$at]);
        $body = $this->fourWeeks(['of' => ['by' => 'campaign']]);
        $told = $this->ask('/models/marketing_budget/run', $body);
        $parts = array_column(array_column($told['blocks'], null, 'key')['of_the_parts']['rows'], 'cells');
        $sales = array_map(static fn (array $one): float => (float) self::plain($one['sales']), $parts);
        rsort($sales);

        // 95, 45, 125 and 65 a day are 2,310 in these weeks and bring 9,240; the other 16,800 stay with the second.
        $this->assertEqualsWithDelta([16800, 9240], $sales, 5);
        $this->assertEqualsWithDelta($sold, array_sum($sales), 5);

        // And in the group it is all that was sold as well.
        $kept = $this->keep('marketing_budget', $body, 'As it is');
        $this->assertEqualsWithDelta($sold, (float) self::middle($this->ask('/models/group/run', [...$body, 'whole' => [], 'of' => [], 'from' => [$kept]]))['sales'], 5);
    }

    #[Test]
    public function what_is_sold_anyway_takes_stock_and_stands_in_the_group_over_its_own_days(): void
    {
        $this->weeks(static fn (int $at): array => [1 => self::SPENDS[$at]], static fn (int $at): int => 600 + 4 * self::SPENDS[$at]);
        $part = array_key_first(array_column($this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/enterprise/views/what-if/models/marketing_budget?'.http_build_query(['companies' => $this->ours->id, ...array_diff_key($this->fourWeeks(), ['whole' => 1])]))->assertOk()->json('data.parts'), null, 'key'));
        // 2,310 in four weeks and 4,620 in eight bring 9,240 and 18,480; 600 a day come anyway.
        $eight = $this->fourWeeks(['whole' => ['margin' => '45', 'weeks' => '8'], 'parts' => [['key' => $part, 'values' => ['spend' => '4620']]]]);
        $this->assertEqualsWithDelta(18480, (float) self::middle($this->ask('/models/marketing_budget/run', $eight))['sales'], 5);
        $group = $this->ask('/models/group/run', $this->fourWeeks(['whole' => [], 'from' => [$this->keep('marketing_budget', $eight, 'Eight weeks')]]));
        $this->assertEqualsWithDelta(18480 + 56 * 600, (float) self::middle($group)['sales'], 10);

        // A stock for 7,000 a week serves 4,200 without advertising and leaves room for 2,800 more: 700 of spend and not 1,200.
        $few = $this->ask('/models/marketing_budget/run', $this->fourWeeks(['whole' => ['margin' => '45', 'order_value' => '100', 'stock_orders' => '280'], 'parts' => [['key' => $part, 'values' => ['spend' => '4800']]]]));
        $row = array_column($few['blocks'], null, 'key')['advice']['rows'][0]['cells'];
        $this->assertEqualsWithDelta(700, (float) ($row['to']['value'] ?? $row['to']['high']), 60);
        $this->assertStringContainsString('limits.marketing_budget.more_than_stock', json_encode($few['blocks']));
    }

    #[Test]
    public function eight_weeks_out_of_four_are_sold_once_in_the_group(): void
    {
        $this->advertised($this->at['ads'], 'c-1', $this->begins->subDays(70)->toDateString(), $this->begins->subDay()->toDateString(), ['spend' => '100']);
        $this->sold($this->at['store'], $this->begins->subDays(70)->toDateString(), $this->begins->subDay()->toDateString(), 1, '1000');
        $part = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/enterprise/views/what-if/models/marketing_budget?companies='.$this->ours->id)->assertOk()->json('data.parts.0.key');

        foreach ([4 => 28000, 8 => 56000] as $weeks => $sales) {
            // One that a person adds was not there before, and takes nothing off what is sold.
            $body = $this->fourWeeks(['whole' => ['margin' => '45', 'weeks' => (string) $weeks], 'parts' => [['key' => $part, 'values' => ['spend' => (string) (700 * $weeks)]], ['key' => 'new', 'name' => 'A new one', 'values' => ['spend' => '100', 'return' => '3']]]]);
            $kept = $this->keep('marketing_budget', $body, "{$weeks} weeks");
            $this->assertEqualsWithDelta($sales + 300, (float) self::middle($this->ask('/models/group/run', $this->fourWeeks(['whole' => [], 'from' => [$kept]])))['sales'], 0.01);
        }
    }

    #[Test]
    public function the_figures_of_a_budget_are_those_of_whole_weeks(): void
    {
        $this->advertised($this->at['ads'], 'c-1', $this->begins->subDays(40)->toDateString(), $this->begins->subDay()->toDateString(), ['spend' => '100']);
        $this->sold($this->at['store'], $this->begins->subDays(40)->toDateString(), $this->begins->subDay()->toDateString(), 1, '1000');

        // Days that were asked for, and the weeks that are in them. Of three days it is the week that ends with them.
        foreach ([10 => ['700', '7000', 7], 30 => ['2800', '28000', 28], 3 => ['700', '7000', 7]] as $days => [$spend, $sales, $long]) {
            $told = $this->ask('/models/marketing_budget/run', $this->fourWeeks(['start' => $this->begins->subDays($days)->toDateString()]));
            $this->assertSame([$spend, $sales], [self::middle($told)['spend'], self::middle($told)['sales']], "{$days} days");
            $this->assertStringContainsString('ground.whole_weeks', json_encode($told['blocks']));
            $this->assertSame($long, (int) CarbonImmutable::parse($told['starts_on'])->diffInDays($told['ends_on']) + 1);
        }
    }

    /** A question that nobody acted on, and one whose days were known when it was kept, are told beside what came and count for no method. */
    #[Test]
    public function only_a_scenario_that_was_done_and_kept_before_its_days_counts_for_its_kind(): void
    {
        $line = static fn (string $price): array => ['children' => ['order_lines' => [['key' => 'a', 'sku' => 'BOX', 'quantity' => 1, 'unit_price' => $price, 'total' => $price, 'cost' => '500']]]];
        $this->sold($this->at['store'], $this->begins->subWeeks(4)->toDateString(), $this->begins->subDay()->toDateString(), 1, '1000', $line('1000'));
        $body = fn (array $whole): array => $this->fourWeeks(['whole' => $whole]);

        foreach (range(1, 5) as $one) {
            $this->keep('commerce', $body(['demand' => (string) (100 + $one)]), "Only more is sold {$one}");
        }

        $this->keep('commerce', $body(['reduction' => '50', 'demand' => '0']), 'Half the price, which nobody did');
        $done = $this->keep('commerce', $body(['reduction' => '20', 'demand' => '0']), 'A fifth off');
        $this->keep('commerce', $body(['reduction' => '20', 'demand' => '0']), 'The same under another name');
        $missed = $this->keep('commerce', $body(['reduction' => '20', 'demand' => '100']), 'A fifth off, and twice as many');

        // Then it is sold for 800, as many as before.
        $this->travelTo($this->begins->addDays(32)->setTime(9, 0));
        $this->sold($this->at['store'], $this->begins->toDateString(), $this->begins->addDays(27)->toDateString(), 1, '800', ['number_ends' => 'z', ...$line('800')]);
        $after = $this->keep('commerce', $body(['reduction' => '20', 'demand' => '0']), 'Kept when it was over');
        app(WhatCame::class)->look($this->ours);

        $counted = app(WhatCame::class)->of((int) $this->ours->id, 'whatif:commerce');
        $this->assertCount(1, $counted['inside']);
        $this->assertContains($counted['inside'][0], [$done, $done + 1]);
        $this->assertSame([$missed], $counted['outside']);
        $this->assertSame(0, StrategyCalibration::query()->withoutGlobalScopes()->where('kind', 'whatif:commerce')->count());
        $this->assertSame('came', $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/enterprise/views/what-if/scenarios/{$after}?companies=".$this->ours->id)->assertOk()->json('data.came.0.key'));
    }
}
