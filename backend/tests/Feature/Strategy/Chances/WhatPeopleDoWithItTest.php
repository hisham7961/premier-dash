<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Chances;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Insights\Watch\BoughtTogether;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Chances\ChanceDesk;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Profile\Section;
use App\Models\StrategyOpportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ChancesInACompany;
use Tests\TestCase;

/** What is said of an opportunity, who holds it, how it is ranked, and how two that are the same become one. */
final class WhatPeopleDoWithItTest extends TestCase
{
    use ChancesInACompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->theLawIs();
    }

    public function test_every_side_is_told_as_known_or_with_the_reason_why_nobody_knows_it(): void
    {
        $one = $this->begun();
        $says = array_column($one['says'], null, 'field');
        self::assertSame(ChanceDesk::FIELDS, array_keys($says));
        self::assertSame('nobody_said', $says['demand']['state']);
        self::assertNotNull($says['demand']['why']);

        $path = $this->chancesAt('/'.$one['id'].'/says/');
        $send = fn (string $field, array $body) => $this->callAs($this->insider, 'PUT', $path.$field, ['revision' => $one['revision'], ...$body]);
        $send('demand', ['state' => 'unknown'])->assertUnprocessable()->assertJsonValidationErrors('text');
        $send('demand', ['state' => 'known', 'level' => 'huge', 'basis' => 'assumed'])->assertUnprocessable()->assertJsonValidationErrors('level');
        $send('demand', ['state' => 'known', 'level' => 'high', 'basis' => 'verified'])->assertUnprocessable()->assertJsonPath('problems', ['basis_needs_evidence']);
        $send('value', ['state' => 'known', 'low' => '30', 'high' => '20', 'currency' => 'KWD', 'basis' => 'assumed'])->assertUnprocessable()->assertJsonPath('problems', ['low_above_high']);
        $send('wealth', ['state' => 'known', 'basis' => 'assumed'])->assertNotFound();
        $told = $send('demand', ['state' => 'unknown', 'text' => 'Nobody asked there yet.'])->assertOk()->json('data');
        self::assertSame(['unknown', 'Nobody asked there yet.'], [array_column($told['says'], null, 'field')['demand']['state'], array_column($told['says'], null, 'field')['demand']['text']]);
        $send('demand', ['state' => 'unknown', 'text' => 'Again.'])->assertStatus(409)->assertJsonPath('problems', ['somebody_was_faster']);
    }

    public function test_an_opportunity_names_the_profile_it_was_weighed_by_and_a_newer_one_has_it_weighed_again(): void
    {
        $one = $this->toPlan($this->begun());
        $by = fn (): ?int => $this->unattended($this->ours, static fn (): ?int => StrategyOpportunity::query()->whateverItNeeds()->findOrFail($one['id'])->profile_version_id);
        $first = $by();
        self::assertNotNull($first);

        $newer = $this->profiled([...self::usualProfile(), Section::GOALS => [self::says('goal:shops', ['name' => 'Fewer shops', 'name_ar' => 'متاجر أقل'])]]);
        $this->unattended($this->ours, fn () => app(Changes::class)->tell($this->ours, new Change(Change::PROFILE, now()->toImmutable(), 'strategy_profile_versions', (int) $newer->id, [Section::GOALS])));
        self::assertSame((int) $newer->id, $by());
        self::assertNotSame($first, $by());
    }

    public function test_what_was_said_of_money_is_kept_from_whoever_may_not_see_it_and_so_is_whether_anything_was_said(): void
    {
        $one = $this->begun();
        $reader = $this->another([P::STRATEGY_PREPARE]);
        $before = $this->callAs($reader, 'GET', $this->chancesAt('/'.$one['id']))->assertOk()->json('data');
        $one = $this->act($one, 'PUT', '/says/value', ['state' => 'known', 'low' => '77123', 'currency' => 'KWD', 'basis' => 'assumed']);
        $after = $this->callAs($reader, 'GET', $this->chancesAt('/'.$one['id']))->assertOk();
        self::assertStringNotContainsString('77123', $after->getContent());
        self::assertSame(array_column($before['says'], null, 'field')['value'], array_column($after->json('data.says'), null, 'field')['value']);
        self::assertSame($before['score']['coverage'] ?? null, $after->json('data.score.coverage'));
        $this->callAs($reader, 'PUT', $this->chancesAt('/'.$one['id'].'/says/value'), ['revision' => $one['revision'], 'state' => 'known', 'low' => '1', 'currency' => 'KWD', 'basis' => 'assumed'])->assertUnprocessable()->assertJsonPath('problems', ['money_not_yours']);
    }

    public function test_the_highest_priority_comes_first_and_the_board_and_the_filters_agree_with_the_list(): void
    {
        $weak = $this->toPlan($this->begun(['title' => 'A kiosk', 'country' => 'BH']));
        foreach (['demand' => ['level' => 'low'], 'competition' => ['level' => 'high'], 'capability' => ['level' => 'none']] as $field => $its) {
            $weak = $this->act($weak, 'PUT', '/says/'.$field, ['state' => 'known', 'basis' => 'assumed', ...$its]);
        }
        $strong = $this->toPlan($this->begun());
        $unknown = $this->begun(['title' => 'A thought', 'type' => 'service']);
        self::assertSame(['strategy_chances.blockers.no_capability'], array_column($weak['blockers'], 'key'), 'A blocker stands beside the score.');
        self::assertNotNull($weak['score']['value']);

        $list = $this->callAs($this->insider, 'GET', $this->chancesAt())->assertOk();
        self::assertSame([$strong['id'], $weak['id'], $unknown['id']], array_column($list->json('data'), 'id'));
        self::assertSame([3, false], [$list->json('meta.total'), $list->json('meta.withheld')]);
        $ids = fn (string $query): array => array_column($this->callAs($this->insider, 'GET', $this->chancesAt('?'.$query))->assertOk()->json('data'), 'id');
        self::assertSame([$unknown['id']], $ids('type=service'));
        self::assertSame([$weak['id']], $ids('country=BH'));
        self::assertSame([$strong['id']], $ids('words=SHOP'));
        self::assertSame([$weak['id']], $ids('per_page=1&page=2'));
        self::assertCount(3, $ids('sort=due'));
        $this->callAs($this->insider, 'GET', $this->chancesAt('?stage=nowhere'))->assertUnprocessable();

        $board = array_column(array_map(static fn (array $one): array => [$one['stage']['value'], $one['total'], array_column($one['rows'], 'id')], $this->callAs($this->insider, 'GET', $this->chancesAt('/board'))->assertOk()->json('data')), null, 0);
        self::assertSame(['simulate', 2, [$strong['id'], $weak['id']]], $board['simulate']);
        self::assertSame(['discover', 1, [$unknown['id']]], $board['discover']);
    }

    public function test_what_it_brings_and_what_it_costs_are_set_against_each_other_only_over_the_same_time(): void
    {
        $one = $this->begun();
        $parts = function (array $value, array $cost) use (&$one): array {
            foreach (['value' => $value, 'cost' => $cost] as $field => $its) {
                $one = $this->act($one, 'PUT', '/says/'.$field, ['state' => 'known', 'basis' => 'assumed', 'currency' => 'KWD', ...$its]);
            }

            return array_map(static fn (array $part): ?string => $part['value'] ?? ($part['missing']['key'] ?? null), array_intersect_key(array_column($one['score']['parts'], null, 'key'), ['profitability' => 1, 'finance' => 1]));
        };
        $two = 'strategy_chances.missing.two_periods';
        self::assertSame(['profitability' => $two, 'finance' => $two], $parts(['low' => '3000', 'over_months' => 36], ['low' => '1500', 'over_months' => 1]));
        self::assertSame(['profitability' => $two, 'finance' => $two], $parts(['low' => '3000', 'over_months' => null], ['low' => '1500', 'over_months' => 1]));
        // Twice the money over the same year, and 1500 of a budget of 9000.
        self::assertSame(['profitability' => '100', 'finance' => '100'], $parts(['low' => '3000', 'over_months' => 12], ['low' => '1500', 'over_months' => 12]));
        // What one month alone takes is above the budget, whatever the others take.
        self::assertSame(['profitability' => $two, 'finance' => '0'], $parts(['low' => '30000', 'over_months' => 36], ['low' => '9001', 'over_months' => 1]));
    }

    public function test_two_that_are_the_same_become_one_and_a_task_goes_to_somebody_of_the_company(): void
    {
        [$one, $other] = [$this->begun(), $this->begun(['title' => 'Open in Kuwait'])];
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/join'), ['revision' => $one['revision'], 'into' => $one['id'], 'because' => 'The same.'])->assertUnprocessable();
        $joined = $this->act($one, 'POST', '/join', ['into' => $other['id'], 'because' => 'The same shop.']);
        self::assertSame([$other['id'], []], [$joined['joined_to'], $joined['next']]);
        $this->callAs($this->insider, 'GET', $this->chancesAt())->assertJsonPath('meta.total', 1);

        $stranger = $this->userWith([P::STRATEGY_VIEW], [$this->books['theirs']->id]);
        $task = ['title' => 'Ask three landlords', 'on' => '2026-07-20'];
        $path = $this->chancesAt('/'.$other['id'].'/tasks');
        $this->callAs($this->insider, 'POST', $path, [...$task, 'for' => $stranger->id])->assertUnprocessable()->assertJsonPath('problems', ['person_not_here']);
        $told = $this->callAs($this->insider, 'POST', $path, [...$task, 'for' => $this->insider->id])->assertOk()->json('data');
        self::assertCount(1, $told['tasks']);
        $this->callAs($this->another([]), 'POST', $path, $task)->assertForbidden();
        $this->callAs($this->insider, 'PATCH', $this->chancesAt('/'.$other['id']), ['revision' => $told['revision'], 'owner_id' => $stranger->id])->assertUnprocessable()->assertJsonPath('problems', ['person_not_here']);
    }

    public function test_the_choices_name_everything_the_forms_ask_for(): void
    {
        $choices = $this->callAs($this->insider, 'GET', $this->chancesAt('/choices'))->assertOk()->json('data');
        self::assertCount(10, $choices['types']);
        self::assertContains($this->insider->id, array_column($choices['people'], 'id'));
        self::assertDoesNotMatchRegularExpression('/"text(_ar)?":"strategy_/', json_encode($choices, JSON_THROW_ON_ERROR), 'Each has its words.');
        $papers = $this->callAs($this->insider, 'GET', $this->chancesAt('/papers/choices'))->assertOk()->json('data');
        self::assertContains('net_invoiced_sales', $papers['metrics']);
        self::assertSame($papers['metrics'], array_column($papers['metric_names'], 'value'));
        self::assertNotContains('', array_map(static fn (array $one): string => trim($one['name'].$one['name_ar']), $papers['metric_names']));
        $this->callAs($this->insider, 'GET', $this->chancesAt('/papers'))->assertOk()->assertJsonPath('meta.total', 0);
        foreach (['/papers', '/lessons'] as $list) {
            $this->callAs($this->insider, 'GET', $this->chancesAt($list.'?per_page=7'))->assertOk()->assertJsonPath('meta.per_page', 7);
            $this->callAs($this->insider, 'GET', $this->chancesAt($list.'?per_page=101'))->assertUnprocessable();
        }
    }

    public function test_a_list_says_by_what_it_may_be_narrowed_to_whoever_only_reads(): void
    {
        $reader = $this->another([]);

        foreach (['', '/board'] as $list) {
            $meta = $this->callAs($reader, 'GET', $this->chancesAt($list))->assertOk()->json('meta');
            self::assertSame(['market', 'product'], array_slice(array_column($meta['types'], 'value'), 0, 2));
            self::assertSame(StrategyOpportunity::STAGES, array_column($meta['stages'], 'value'));
            self::assertDoesNotMatchRegularExpression('/"text(_ar)?":"strategy_/', json_encode($meta, JSON_THROW_ON_ERROR));
        }
    }

    public function test_evidence_is_found_by_its_words_in_the_company_it_belongs_to_and_can_stand_behind_a_judgement(): void
    {
        $one = $this->begun();
        $one = $this->act($one, 'POST', '/evidence', ['text' => 'Eleven of twenty customers asked for delivery to Kuwait.', 'role' => 'supports']);
        $found = fn (string $words, ?User $by = null) => $this->callAs($by ?? $this->insider, 'GET', $this->chancesAt('/evidence?words='.urlencode($words)));
        $rows = $found('eleven of twenty')->assertOk()->json('data');
        self::assertCount(1, $rows);
        $found('nobody wrote this')->assertOk()->assertJsonCount(0, 'data');
        $found('100%')->assertOk()->assertJsonCount(0, 'data');
        $found('eleven', $this->another([]))->assertForbidden();
        self::assertNotSame(200, $this->callAs($this->insider, 'GET', $this->chancesAt('/evidence?words=eleven', $this->theirs))->status(), 'A company that is not theirs.');

        $told = $this->act($one, 'PUT', '/says/demand', ['state' => 'known', 'level' => 'high', 'basis' => 'observed', 'evidence_ids' => [$rows[0]['id']]]);
        self::assertSame('high', array_column($told['says'], null, 'field')['demand']['level']['value']);
    }

    public function test_two_products_that_everybody_buys_are_not_a_pair(): void
    {
        self::assertSame('bought_together', app(BoughtTogether::class)->key());
        $books = $this->mirror('ours');
        [$bag, $soap] = [$books->product('Paper bag'), $books->product('Soap')];

        for ($day = 1; $day <= 28; $day++) {
            $books->order('B/'.$day, sprintf('2026-06-%02d', $day), [['product' => $bag], ['product' => $soap]]);
        }

        $this->linesKnowTheirProducts();
        $books->readEverything();
        $this->findChances();
        self::assertSame('nothing', $this->answers()['bought_together'], 'They stand in every order, so standing together says nothing.');
    }
}
