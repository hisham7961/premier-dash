<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\WhatIf;

use App\Domain\Access\Permissions as P;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Models\WhatIfScenario;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** A question about the business: the facts it begins with, what a person supposes, and what is kept of it. */
final class AQuestionIsTriedAndKeptTest extends TestCase
{
    use AdvertisingOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_SIMULATE, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW]);
        $this->everythingIsReadSince('2026-04-01');
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-10', ['spend' => '5000', 'orders' => 2, 'value' => '30000']);
        $this->sold($at['store'], '2026-05-01', '2026-05-10', 2, '10000', ['children' => ['order_lines' => [['key' => 'a', 'sku' => 'BOX', 'quantity' => 1, 'unit_price' => '10000', 'total' => '10000', 'cost' => '5500']]]]);
    }

    /** @param  array<string, mixed>  $with */
    private function ask(string $method, string $path = '', array $with = [], ?User $by = null, string $of = ''): TestResponse
    {
        return $this->actingAs($by ?? $this->owner, 'sanctum')->json($method, '/api/v1/enterprise/views/what-if'.$path.(str_contains($path, '?') ? '&' : '?').'companies='.($of === '' ? $this->ours->id : $of), $with);
    }

    /** @param  array<string, mixed>  $with  @return array<string, mixed> */
    private static function may(array $with = []): array
    {
        return ['start' => '2026-05-01', 'end' => '2026-05-31', 'starts_on' => '2026-06-03', ...$with];
    }

    /** @return array<string, string> the middle case by its lines */
    private static function middle(array $blocks, string $case = 'middle'): array
    {
        return array_map(static fn (array $one): ?string => self::plain($one['values'][$case]), array_column(array_column($blocks, null, 'key')['cases']['questions'], null, 'key'));
    }

    /** 50,000 at a return of four and a margin of 45 leaves 40,000: the example of the specification, out of the shop and the account. */
    #[Test]
    public function what_the_facts_tell_is_where_a_question_begins(): void
    {
        $told = $this->ask('GET', '/models/marketing_budget?start=2026-05-01&end=2026-05-31')->assertOk()->json('data');
        $now = array_column($told['levers'], 'now', 'key');

        $this->assertSame(['45', 'estimated', '2026-05-01'], [$now['margin']['value'], $now['margin']['state'], $now['margin']['from']]);
        $this->assertSame(['value' => '50000', 'state' => 'read'], array_intersect_key($told['parts'][0]['values']['spend'], ['value' => 1, 'state' => 1]));
        $this->assertSame(['4', 'KWD', 64], [$told['parts'][0]['values']['return']['value'], $told['currency'], strlen($told['ground'])]);

        $run = $this->ask('POST', '/models/marketing_budget/run', self::may())->assertOk()->json('data');
        $this->assertSame(['after_ads' => '40000', 'sales' => '200000', 'spend' => '50000', 'return_in_all' => '4', 'break_even_return' => '2.222'], array_intersect_key(self::middle($run['blocks']), ['after_ads' => 1, 'sales' => 1, 'spend' => 1, 'return_in_all' => 1, 'break_even_return' => 1]));
        $blocks = array_column($run['blocks'], null, 'key');
        $this->assertSame('estimated', $blocks['cases']['questions'][0]['values']['middle']['state'], 'no result of a scenario is told as a figure of the books');
        $this->assertSame(['nothing_learned'], array_map(static fn (array $one): string => substr($one['said']['key'], strlen('enterprise_whatif.advice.')), $blocks['advice']['sentences']), 'ten days teach nothing');
        $this->assertSame(['2026-06-03', '2026-06-30'], [$run['starts_on'], $run['ends_on']], 'four weeks from the day it begins');
        $this->assertLessThan((float) self::middle($run['blocks'])['after_ads'], (float) self::middle($run['blocks'], 'careful')['after_ads']);
    }

    #[Test]
    public function a_value_outside_its_bounds_is_refused_with_the_bounds_and_never_moved(): void
    {
        $told = $this->ask('POST', '/models/marketing_budget/run', self::may(['whole' => ['margin' => '101'], 'careful' => ['whole' => ['nothing' => '1']]]))->assertStatus(422)->json();
        $this->assertSame(['margin', 'careful.nothing'], array_column($told['details'], 'field'));
        $this->assertStringContainsString('between', $told['details'][0]['en']);
        $this->assertStringContainsString('100', $told['details'][0]['ar']);
        $this->ask('POST', '/models/nothing/run', self::may())->assertNotFound();
        $this->ask('POST', '/models/marketing_budget/run', ['start' => '2024-01-01', 'end' => '2026-01-01'])->assertStatus(422);
    }

    /** What was kept stays as it was when an order of those days is corrected at its shop, and comes out the same to the digit. */
    #[Test]
    public function one_that_is_kept_stays_as_it_was_after_its_figures_were_restated(): void
    {
        $run = $this->ask('POST', '/models/marketing_budget/run', self::may(['whole' => ['margin' => '40']]))->json('data');
        $keep = ['model' => 'marketing_budget', 'ground' => $run['ground'], 'name' => 'Less margin', 'whole' => ['margin' => '40'], 'shared' => true];
        $kept = $this->ask('POST', '/scenarios', self::may($keep))->assertCreated()->json('data');
        $this->assertSame([$run['digest'], $run['blocks']], [$kept['digest'], $kept['blocks']]);
        $this->ask('POST', '/scenarios', self::may($keep))->assertStatus(422)->assertJsonPath('details.0.code', 'name_taken');

        // The shop corrects one of its orders from 10,000 to 90,000.
        $at = $this->sources($this->ours)['store'];
        $this->sold($at, '2026-05-01', '2026-05-01', 1, '90000', ['children' => ['order_lines' => [['key' => 'a', 'sku' => 'BOX', 'quantity' => 1, 'unit_price' => '90000', 'total' => '90000', 'cost' => '5500']]]]);
        $this->travel(1)->hours();

        $after = $this->ask('GET', '/scenarios/'.$kept['id'])->assertOk()->json('data');
        $this->assertSame($kept['blocks'], $after['blocks']);
        $this->ask('POST', "/scenarios/{$kept['id']}/again")->assertOk()->assertJsonPath('data.said.key', 'enterprise_whatif.again.same');
        $this->ask('POST', '/scenarios', self::may([...$keep, 'name' => 'Another']))->assertStatus(409)->assertJsonPath('details.0.code', 'figures_moved');

        $new = $this->ask('POST', '/models/marketing_budget/run', self::may(['whole' => ['margin' => '40']]))->json('data');
        $this->assertNotSame($run['ground'], $new['ground']);
        $other = $this->ask('POST', '/scenarios', self::may([...$keep, 'name' => 'Another', 'ground' => $new['ground'], 'follows' => $kept['id']]))->assertCreated()->json('data');
        $this->assertSame(['id' => $kept['id'], 'name' => 'Less margin'], $other['follows']);
        $beside = $this->ask('GET', "/scenarios/compare?ids[]={$kept['id']}&ids[]={$other['id']}")->assertOk()->json('data.blocks.0');
        $this->assertSame(['Less margin', 'Another'], array_column($beside['things'], 'title'));
        $this->assertSame('s'.$other['id'], $beside['questions'][0]['better']);
    }

    #[Test]
    public function the_database_itself_lets_nobody_change_one_that_was_kept(): void
    {
        $id = $this->kept('Kept');
        $one = WhatIfScenario::query()->withoutGlobalScopes()->findOrFail($id);
        $one->update(['name' => 'Called otherwise', 'shared' => true]);

        foreach (['result' => ['cases' => []], 'model_version' => 99, 'companies' => [1, 2], 'digest' => str_repeat('0', 64), 'ends_on' => '2027-01-01'] as $column => $value) {
            try {
                WhatIfScenario::query()->withoutGlobalScopes()->getConnection()->transaction(static fn () => WhatIfScenario::query()->withoutGlobalScopes()->findOrFail($id)->update([$column => $value]));
                $this->fail("{$column} could be changed");
            } catch (QueryException $refused) {
                $this->assertStringContainsString('never changes', $refused->getMessage(), $column);
            }
        }
    }

    /** What it rests on is asked of whoever opens it: without the right to what is left of a sale it stays closed, and nothing of it is told. */
    #[Test]
    public function a_reader_without_the_right_to_a_part_of_the_ground_reads_only_that_it_is_there(): void
    {
        $id = $this->kept('With what is left', ['shared' => true]);
        $reader = $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_SIMULATE, P::SALES_VIEW], [$this->books['ours']->id]);

        $told = $this->ask('GET', '/scenarios/'.$id, by: $reader)->assertOk()->json('data');
        $this->assertSame([false, 'enterprise_whatif.closed'], [$told['is_open'], $told['closed']['key']]);
        $this->assertStringNotContainsString('50000', (string) json_encode($told));
        $this->assertArrayNotHasKey('blocks', $told);
        $this->ask('POST', "/scenarios/{$id}/again", by: $reader)->assertForbidden();
        $this->ask('GET', "/scenarios/compare?ids[]={$id}&ids[]={$id}", by: $reader)->assertStatus(422);

        // Their own question says which value is closed to them, and takes one they suppose.
        $now = array_column($this->ask('GET', '/models/marketing_budget?start=2026-05-01&end=2026-05-31', by: $reader)->assertOk()->json('data.levers'), 'now', 'key');
        $this->assertSame([null, 'withheld'], [$now['margin']['value'], $now['margin']['state']]);
        $run = $this->ask('POST', '/models/marketing_budget/run', self::may(['whole' => ['margin' => '30']]), $reader)->assertOk()->json('data.blocks');
        $this->assertSame('10000', self::middle($run)['after_ads']);
    }

    #[Test]
    public function it_is_there_only_for_who_reaches_every_company_in_it_and_never_in_the_older_list(): void
    {
        $id = $this->kept('Of ours', ['shared' => true]);
        $outside = $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_SIMULATE, P::SALES_VIEW, P::FINANCE_VIEW_PROFIT], [$this->books['theirs']->id]);

        $this->ask('GET', '/scenarios/'.$id, by: $outside, of: (string) $this->theirs->id)->assertNotFound();
        $this->assertSame([], $this->ask('GET', by: $outside, of: (string) $this->theirs->id)->assertOk()->json('data.scenarios'));
        $this->ask('GET', '/scenarios/'.$id, of: (string) $this->theirs->id)->assertNotFound();
        $this->assertSame(['Of ours'], array_column($this->ask('GET')->json('data.scenarios'), 'name'));
        $this->assertStringNotContainsString('Of ours', (string) $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/analytics/what-if/scenarios')->getContent());
        $this->actingAs($this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING], [$this->books['ours']->id]), 'sanctum')->getJson('/api/v1/enterprise/views/what-if?companies='.$this->ours->id)->assertForbidden();
    }

    #[Test]
    public function a_scenario_goes_before_the_board_once_and_then_stays(): void
    {
        $id = $this->kept('For the board');
        $told = $this->ask('POST', "/scenarios/{$id}/board")->assertOk()->json('data');
        $this->ask('POST', "/scenarios/{$id}/board")->assertOk();

        $this->assertCount(1, $told['decisions']);
        $this->assertTrue($told['shared'], 'whoever decides has to be able to open it');
        $this->assertSame(1, StrategyDecision::query()->withoutGlobalScopes()->where('id', $told['decisions'][0]['id'])->count());
        $this->ask('DELETE', "/scenarios/{$id}")->assertStatus(409)->assertJsonPath('details.0.code', 'a_decision_rests_on_it');
        $this->ask('DELETE', '/scenarios/'.$this->kept('Only tried'))->assertNoContent();
    }

    /** @param  array<string, mixed>  $with */
    private function kept(string $name, array $with = []): int
    {
        $ground = $this->ask('POST', '/models/marketing_budget/run', self::may())->assertOk()->json('data.ground');

        return (int) $this->ask('POST', '/scenarios', self::may(['model' => 'marketing_budget', 'ground' => $ground, 'name' => $name, ...$with]))->assertCreated()->json('data.id');
    }
}
