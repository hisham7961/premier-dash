<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\WhatIf;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** Nobody is contacted and nothing is changed at a platform; every shop, account and amount here is invented. */
final class EveryQuestionStandsOnItsGroundTest extends TestCase
{
    use AdvertisingOfTheWorld;
    use RefreshDatabase;

    /** Marketing takes its margin from what each order left, and commerce its price from what each piece brought. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([
            P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_TECHNOLOGY, P::ENTERPRISE_VIEW_OPERATIONS,
            P::ENTERPRISE_SIMULATE, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW, P::INVENTORY_VIEW,
        ]);
        $this->everythingIsReadSince('2026-04-01');
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-10', ['spend' => '5000', 'orders' => 2, 'value' => '30000']);
        $this->sold($at['store'], '2026-05-01', '2026-05-10', 2, '10000', ['children' => ['order_lines' => [['key' => 'a', 'sku' => 'BOX', 'quantity' => 1, 'unit_price' => '10000', 'total' => '10000', 'cost' => '5500']]]]);
    }

    /** @param  array<string, mixed>  $with */
    private function ask(string $method, string $path = '', array $with = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->owner, 'sanctum')->json($method, '/api/v1/enterprise/views/what-if'.$path.(str_contains($path, '?') ? '&' : '?').'companies='.$this->ours->id, $with);
    }

    /** What the records do not tell is asked of whoever tries it, by its name, and is no nought. */
    #[Test]
    public function every_model_opens_and_says_what_it_does_not_know(): void
    {
        foreach (array_keys(ScenarioModels::all()) as $model) {
            $told = $this->ask('GET', "/models/{$model}?start=2026-05-01&end=2026-05-31")->assertOk()->json('data');
            $this->assertNotSame([], $told['levers'], $model);

            foreach ([...$told['levers'], ...array_merge(...array_map(static fn (array $one): array => array_map(static fn (array $now): array => ['now' => $now], array_values($one['values'])), $told['parts']))] as $lever) {
                if (($lever['now']['state'] ?? null) === 'not_known') {
                    $this->assertNull($lever['now']['value'], $model);
                }
            }

            $run = $this->ask('POST', "/models/{$model}/run", ['start' => '2026-05-01', 'end' => '2026-05-31', 'starts_on' => '2026-06-03']);

            // No way of delivery and no plan was ever told of this company, so somebody has to add one first.
            in_array($model, ['supply', 'saas'], true)
                ? $run->assertStatus(422)->assertJsonPath('details.0.field', 'scenario')
                : $this->assertContains('cases', array_column($run->assertOk()->json('data.blocks'), 'key'), $model);
        }
    }

    /** A question changes no price, budget, order, plan or figure: not one row of the whole database but the kept question itself. */
    #[Test]
    public function trying_and_keeping_writes_nowhere_else(): void
    {
        $run = $this->ask('POST', '/models/commerce/run', ['start' => '2026-05-01', 'end' => '2026-05-31', 'starts_on' => '2026-06-03'])->assertOk()->json('data');
        $wrote = [];
        DB::listen(static function (object $query) use (&$wrote): void {
            preg_match('/^\s*(?:insert into|update|delete from)\s+"?([a-z_]+)/i', $query->sql, $found) === 1 && $wrote[] = $found[1];
        });
        $body = ['start' => '2026-05-01', 'end' => '2026-05-31', 'starts_on' => '2026-06-03', 'whole' => ['reduction' => '15', 'demand' => '0']];

        foreach (['marketing_budget', 'commerce', 'treasury', 'operations', 'group'] as $model) {
            $this->ask('POST', "/models/{$model}/run", ['whole' => []] + $body)->assertOk();
        }

        $this->ask('POST', '/scenarios', [...$body, 'model' => 'commerce', 'ground' => $run['ground'], 'name' => 'Fifteen less'])->assertCreated();
        $this->assertSame(['what_if_scenarios'], array_values(array_diff(array_unique($wrote), ['audit_logs', 'cache', 'cache_locks', 'personal_access_tokens', 'users', 'enterprise_process_looks'])));
    }

    /** Marketing and commerce both speak of what the shop sells. The group counts it once, names it, and tells whose word it took. */
    #[Test]
    public function two_areas_that_speak_of_the_same_money_are_counted_once_in_the_group(): void
    {
        $days = ['start' => '2026-05-01', 'end' => '2026-05-28', 'starts_on' => '2026-06-03'];
        $kept = [];

        foreach (['marketing_budget' => ['whole' => ['margin' => '45', 'weeks' => '4']], 'commerce' => ['whole' => []]] as $model => $with) {
            $ground = $this->ask('POST', "/models/{$model}/run", [...$days, ...$with])->assertOk()->json('data.ground');
            $kept[$model] = $this->ask('POST', '/scenarios', [...$days, ...$with, 'model' => $model, 'ground' => $ground, 'name' => $model])->assertCreated()->json('data');
        }

        $told = $this->ask('POST', '/models/group/run', [...$days, 'from' => array_column($kept, 'id')])->assertOk()->json('data');
        $blocks = array_column($told['blocks'], null, 'key');
        $its = array_map(static fn (array $one): ?string => self::plain($one['values']['middle']), array_column($blocks['cases']['questions'], null, 'key'));
        // 200,000 were sold and 50,000 were spent. Added up from both areas it would be twice as much.
        $this->assertSame(['result' => '40000', 'sales' => '200000', 'spend' => '50000', 'orders' => '20'], array_intersect_key($its, ['result' => 1, 'sales' => 1, 'spend' => 1, 'orders' => 1]));
        $this->assertCount(3, $blocks['twice']['sentences']);
        $this->assertStringContainsString('which is not added', $blocks['twice']['sentences'][0]['said']['text']);

        // Of another number of days it does not fit, and that is told and not stretched.
        $other = [...$days, 'end' => '2026-05-31'];
        $ground = $this->ask('POST', '/models/commerce/run', $other)->json('data.ground');
        $long = $this->ask('POST', '/scenarios', [...$other, 'model' => 'commerce', 'ground' => $ground, 'name' => 'A longer one'])->assertCreated()->json('data.id');
        $this->assertStringContainsString('areas_left_out', json_encode($this->ask('POST', '/models/group/run', [...$days, 'from' => [$kept['marketing_budget']['id'], $long]])->assertOk()->json('data.blocks')));
    }
}
