<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Marketing;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Marketing\Watch\Questions;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\AuditLog;
use App\Models\EnterpriseCreativeTheme;
use App\Models\EnterpriseExperiment;
use App\Models\StrategyDecision;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** What people write down about advertising: what was tried, what a creative is about; and what a guardian may ask. */
final class WhatIsWrittenHereTest extends TestCase
{
    use AdvertisingOfTheWorld;
    use RefreshDatabase;

    private const PLAN = [
        'title' => 'Boxes without a discount', 'question' => 'Do people buy without the discount too?', 'expected' => 'At least two of a hundred buy', 'changed' => 'The advertisement names no discount', 'place' => 'Kuwait', 'language' => 'en',
        'starts_on' => '2026-05-10', 'ends_on' => '2026-05-20', 'control' => 'chance', 'control_how' => 'The platform drew a sixth of them', 'left_out_percent' => 17, 'measure' => 'bought',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_IMPROVE]);
    }

    #[Test]
    public function an_experiment_goes_from_its_question_to_the_board(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-05-08 09:00', 'Asia/Kuwait'));
        $id = $this->asks('POST', 'experiments', self::PLAN)->assertCreated()->json('data.id');
        $this->asks('PUT', "experiments/{$id}", ['title' => 'Boxes, no discount', 'lock_version' => 1] + self::PLAN)->assertOk()->assertJsonPath('data.lock_version', 2);
        $this->refused('begin', $id, ['lock_version' => 2], 'has_not_begun');
        $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
        $this->refused('begin', $id, ['lock_version' => 1], 'moved_meanwhile', 409);
        $this->asks('POST', "experiments/{$id}/begin", ['lock_version' => 2])->assertOk()->assertJsonPath('data.state', 'running');
        $this->asks('PUT', "experiments/{$id}", ['lock_version' => 3] + self::PLAN)->assertStatus(409);
        $this->refused('end', $id, ['lock_version' => 3, 'last_day' => '2026-05-01'], 'ends_before_it_starts');
        $this->refused('end', $id, ['lock_version' => 3, 'last_day' => '2026-06-20'], 'ends_in_the_future');
        $this->asks('POST', "experiments/{$id}/end", ['lock_version' => 3, 'last_day' => '2026-05-22'])->assertOk();
        $groups = [['key' => 'shown', 'name' => 'Saw it', 'people' => 10000, 'results' => 300], ['key' => 'left_out', 'name' => 'Did not', 'people' => 2000, 'results' => 40]];
        $this->refused('read', $id, ['lock_version' => 4, 'groups' => [$groups[0]], 'limits' => 'One country'], 'needs_its_groups');
        $told = $this->asks('POST', "experiments/{$id}/read", ['lock_version' => 4, 'groups' => $groups, 'limits' => 'One country, ten days', 'conclusion' => 'It works without', 'result' => 'observed'])->assertOk()->json('data');

        $this->assertSame(['read', 'randomised', 'more', '50.00', true], [$told['state'], $told['result'], $told['verdict'], $told['measured']['lift'], $told['measured']['draw_held']], 'what it is called is not the reader\'s to say');

        $asked = $this->asks('POST', "experiments/{$id}/board", ['lock_version' => 5])->assertOk()->json('data.decision');
        $again = $this->asks('POST', "experiments/{$id}/board", ['lock_version' => 6])->assertOk()->json('data.decision');
        $this->assertSame($asked['id'], $again['id']);
        $this->assertSame(1, StrategyDecision::query()->withoutGlobalScopes()->where('legal_entity_id', $this->ours->id)->count());
        $this->assertSame(['written', 'changed', 'begun', 'ended', 'read', 'asked', 'asked'], AuditLog::query()->where('action', 'like', 'enterprise.experiment.%')->orderBy('id')->pluck('action')->map(static fn (string $one): string => substr($one, 22))->all());

        $row = $this->page('experiments')['blocks']['experiments']['rows'][0];
        $this->assertSame('/enterprise/marketing/experiments/'.$id.'?entity='.$this->ours->id, $row['link']);
        $this->assertSame('enterprise_marketing.experiments.results.randomised', $row['cells']['result']['key']);
    }

    #[Test]
    public function without_a_drawn_control_nothing_is_called_an_experiment_by_chance(): void
    {
        foreach (['before' => $two = [['key' => 'shown', 'name' => 'After', 'people' => 10000, 'results' => 300], ['key' => 'left_out', 'name' => 'Before', 'people' => 10000, 'results' => 200]], 'none' => [$two[0]]] as $control => $groups) {
            $id = $this->asks('POST', 'experiments', ['control' => $control, 'control_how' => null, 'left_out_percent' => null] + self::PLAN)->assertCreated()->json('data.id');
            $this->asks('POST', "experiments/{$id}/begin", ['lock_version' => 1])->assertOk();
            $this->asks('POST', "experiments/{$id}/end", ['lock_version' => 2, 'last_day' => '2026-05-20'])->assertOk();
            $this->asks('POST', "experiments/{$id}/read", ['lock_version' => 3, 'groups' => $groups, 'limits' => 'A feast fell into it'])->assertOk()->assertJsonPath('data.result', 'observed')->assertJsonPath('data.verdict', $control === 'none' ? 'not_compared' : 'more');
        }

        $silent = $this->asks('POST', 'experiments', ['control_how' => null] + self::PLAN)->assertCreated()->json('data.id');
        $this->refused('begin', $silent, ['lock_version' => 1], 'say_how_by_chance');
    }

    /** The rule written on the second of June for days in May, and one that names no share: chance may have decided, and nobody can show it. */
    #[Test]
    public function chance_is_only_told_of_a_plan_that_stood_before_its_first_day_and_said_how_many(): void
    {
        $read = function (array $with, array $change = []): array {
            $id = $this->asks('POST', 'experiments', $with + self::PLAN)->assertCreated()->json('data.id');
            $seen = 1;

            if ($change !== []) {
                $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
                $this->asks('PUT', "experiments/{$id}", ['lock_version' => $seen++] + $change + $with + self::PLAN)->assertOk();
            }

            $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
            $this->asks('POST', "experiments/{$id}/begin", ['lock_version' => $seen++])->assertOk();
            $this->asks('POST', "experiments/{$id}/end", ['lock_version' => $seen++, 'last_day' => '2026-05-20'])->assertOk();
            $told = $this->asks('POST', "experiments/{$id}/read", ['lock_version' => $seen, 'limits' => 'One country', 'groups' => [['key' => 'shown', 'name' => 'Saw it', 'people' => 10000, 'results' => 300], ['key' => 'left_out', 'name' => 'Did not', 'people' => 2000, 'results' => 40]]])->assertOk()->json('data');

            return [$told['result'], $told['measured']['why_observed']];
        };

        $this->assertSame(['observed', 'written_late'], $read([]));

        foreach ([[[], [], ['randomised', null]], [['left_out_percent' => null], [], ['observed', 'no_share']], [[], ['expected' => 'What was seen'], ['observed', 'written_late']]] as [$with, $change, $is]) {
            // Still the first day by the clock of the business, and in London the day before it.
            $this->travelTo(CarbonImmutable::parse('2026-05-10 01:00', 'Asia/Kuwait'));
            $this->assertSame($is, $read($with, $change));
        }
    }

    #[Test]
    public function an_experiment_is_of_one_company_and_is_written_by_who_may(): void
    {
        $id = $this->asks('POST', 'experiments', self::PLAN)->assertCreated()->json('data.id');
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING], [$this->books['ours']->id]);

        $this->asks('GET', "experiments/{$id}", by: $reader)->assertOk();
        $this->asks('POST', 'experiments', self::PLAN, $reader)->assertForbidden();
        $this->asks('POST', "experiments/{$id}/begin", ['lock_version' => 1], $reader)->assertForbidden();
        $this->actingAs($this->stranger)->getJson("/api/v1/enterprise/companies/{$this->theirs->id}/experiments/{$id}")->assertNotFound();
        $this->actingAs($this->stranger)->getJson("/api/v1/enterprise/companies/{$this->theirs->id}/experiments")->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(1, EnterpriseExperiment::query()->withoutGlobalScopes()->count());
    }

    /** Of twenty days at 40, 20, 10 and 10 a day the first knows its format and its theme, the second only that it is one, and the last two name none. */
    #[Test]
    public function money_whose_creative_or_format_nobody_told_stands_apart_and_the_page_says_so(): void
    {
        $this->everythingIsReadSince('2026-04-01');
        $at = $this->sources($this->ours);

        foreach (['told' => 'gift-1', 'half' => 'gift-2', 'silent' => null, 'bare' => null] as $ad => $creative) {
            $this->campaign($at['ads'], $ad, "Advertisement {$ad}", '2026-04-20', ['level' => 'ad', 'campaign_key' => 'c-1', 'creative_key' => $creative]);
        }

        $this->takeIn($at['ads'], 'creatives', [['key' => 'gift-1', 'campaign_key' => 'c-1', 'ad_key' => 'told', 'format' => 'image'], ['key' => 'gift-2', 'campaign_key' => 'c-1', 'ad_key' => 'half']]);

        foreach (['told' => '40', 'half' => '20', 'silent' => '10', 'bare' => '10'] as $ad => $aDay) {
            $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-20', ['ad_key' => $ad, 'spend' => $aDay]);
        }

        $told = $this->page('creatives');
        $spent = static fn (array $told, string $block): array => array_column(array_map(static fn (array $one): array => [$one['cells']['what']['text'] ?? $one['cells']['what'], self::short($one['cells']['ad_spend'])], $told['blocks'][$block]['rows']), 1, 0);
        $this->assertSame(['Picture' => '800.000', 'Not told' => '400.000'], $spent($told, 'formats'));
        $this->assertContains('enterprise_marketing.creatives.some_untold', array_column($told['gaps'], 'key'), 'the other 400 are in no format and are said to be missing');

        $this->asks('PUT', 'creative-themes', ['source' => $at['ads']->id, 'creatives' => ['gift-1'], 'theme' => 'A gift'])->assertOk();
        $this->assertSame(['A gift' => '800.000', 'Nobody said a theme' => '400.000'], $spent($this->page('creatives'), 'themes'));
    }

    #[Test]
    public function a_theme_is_said_by_a_person_and_moves_the_page(): void
    {
        $this->everythingIsReadSince('2026-04-01');
        $at = $this->sources($this->ours);
        $this->campaign($at['ads'], 'a-1', 'Advertisement', '2026-04-20', ['level' => 'ad', 'campaign_key' => 'c-1', 'creative_key' => 'gift-1']);
        $this->takeIn($at['ads'], 'creatives', [['key' => 'gift-1', 'campaign_key' => 'c-1', 'ad_key' => 'a-1', 'format' => 'image', 'headline' => 'A box to give']]);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-20', ['ad_key' => 'a-1', 'orders' => 2, 'value' => '80']);
        $this->assertArrayNotHasKey('themes', $this->page('creatives')['blocks']);

        $this->asks('PUT', 'creative-themes', ['source' => $at['ads']->id, 'creatives' => ['gift-1'], 'theme' => '  A  gift '])->assertOk()->assertJsonPath('data.themes', ['A gift']);
        $this->asks('GET', 'creative-themes?search=box')->assertOk()->assertJsonPath('data.0.theme', 'A gift')->assertJsonPath('data.0.headline', 'A box to give');
        $this->asks('GET', 'creative-themes?without=1')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame('A gift', $this->page('creatives')['blocks']['themes']['rows'][0]['cells']['what'], 'a kept answer is made anew');

        // The same key at the account of another company is another creative.
        $theirs = $this->sources($this->theirs);
        $this->asks('PUT', 'creative-themes', ['source' => $theirs['ads']->id, 'creatives' => ['gift-1'], 'theme' => 'Taken'])->assertNotFound();
        $this->asks('PUT', 'creative-themes', ['source' => $at['ads']->id, 'creatives' => ['gift-1', 'nobody'], 'theme' => 'Taken'])->assertNotFound();
        $this->asks('PUT', 'creative-themes', ['source' => $at['ads']->id, 'creatives' => ['gift-1'], 'theme' => null])->assertOk();
        $this->assertSame(0, EnterpriseCreativeTheme::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_guardian_finds_what_the_pages_show(): void
    {
        $this->everythingIsReadSince('2026-04-01');
        $this->assertInstanceOf(Unavailable::class, $this->watch('ad_budget_was_moved'));
        $at = $this->sources($this->ours);
        $this->campaign($at['ads'], 'c-1', 'Spring boxes', '2026-04-10', ['budget_day' => '100']);
        $this->campaign($at['ads'], 'c-1', 'Spring boxes', '2026-05-12', ['budget_day' => '50']);
        $this->advertised($at['ads'], 'c-1', '2026-04-14', '2026-05-11', ['orders' => 10, 'value' => '400']);
        $this->advertised($at['ads'], 'c-1', '2026-05-12', '2026-05-31', ['spend' => '50', 'orders' => 4, 'value' => '160']);
        $this->sold($at['store'], '2026-05-01', '2026-05-31', 2, '40', ['is_first_order' => true]);

        [$one] = $this->watch('ad_budget_was_moved');
        $this->assertSame([Insight::URGENT, '-60.0', Insight::DOWN], [$one->severity, $one->figures['percent'], $one->direction]);
        $this->assertStringContainsString('Spring boxes', $one->body['en']);
        $this->assertNotSame('', $one->body['ar']);
        [$claims] = $this->watch('ad_claims_beyond_sales');
        $this->assertSame(['190', '62'], [$claims->figures['claimed'], $claims->figures['orders']]);
        $this->assertSame([], $this->watch('ad_spend_leaves_its_plan'), 'without a plan nothing leaves it');
        $this->assertSame([], $this->watch('ad_people_tire_of_it'));
        $this->assertInstanceOf(Unavailable::class, $this->watch('ad_new_customers_cost_more'), 'nothing was read before');
        $this->assertNull(Questions::detector('invented'));
    }

    private function watch(string $key): mixed
    {
        $days = DateRange::of('2026-05-01', '2026-05-31', 'custom');

        $this->actingAs($this->insider);

        return app(LegalEntityContext::class)->runOverThese($this->insider, [(int) $this->ours->id], fn (): mixed => Questions::detector($key)->detect(MetricContext::from(app(CompanyContext::class), $days, 'KWD'), $this->insider));
    }

    /** @param  array<string, mixed>  $with */
    private function asks(string $verb, string $where, array $with = [], mixed $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->insider)->json($verb, "/api/v1/enterprise/companies/{$this->ours->id}/{$where}", $with);
    }

    /** @param  array<string, mixed>  $with */
    private function refused(string $step, int $id, array $with, string $why, int $status = 422): void
    {
        $told = $this->asks('POST', "experiments/{$id}/{$step}", $with)->assertStatus($status);
        $this->assertStringContainsString((string) trans('enterprise_marketing.problems.'.$why, locale: 'en'), (string) json_encode($told->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Planned for three weeks and ended on the second day, because it looked good. */
    #[Test]
    public function an_experiment_ended_before_its_planned_day_says_so_in_its_record_the_list_and_the_question(): void
    {
        $told = [];

        foreach (['2026-05-11', '2026-05-31'] as $last) {
            $this->travelTo(CarbonImmutable::parse('2026-05-08 09:00', 'Asia/Kuwait'));
            $id = $this->asks('POST', 'experiments', ['ends_on' => '2026-05-31'] + self::PLAN)->assertCreated()->assertJsonPath('data.planned_until', null)->json('data.id');
            $this->travelTo(CarbonImmutable::parse($last.' 20:00', 'Asia/Kuwait'));
            $this->asks('POST', "experiments/{$id}/begin", ['lock_version' => 1])->assertOk();
            $this->asks('POST', "experiments/{$id}/end", ['lock_version' => 2, 'last_day' => $last])->assertOk()->assertJsonPath('data.ends_on', $last)->assertJsonPath('data.planned_until', '2026-05-31');
            $question = $this->asks('POST', "experiments/{$id}/board", ['lock_version' => 3])->assertOk()->json('data.decision.id');
            $asked = StrategyDecision::query()->withoutGlobalScopes()->findOrFail($question)->getRawOriginal('asked');
            $row = array_column($this->page('experiments')['blocks']['experiments']['rows'], null, 'link')['/enterprise/marketing/experiments/'.$id.'?entity='.$this->ours->id];
            $told[] = [str_contains(json_encode($row['cells']['result'], JSON_UNESCAPED_SLASHES), 'Ended before its planned last day, 31 May 2026'), str_contains($asked, '"last": "'.$last.'"') && str_contains($asked, '"planned": "2026-05-31"')];
        }

        $this->assertSame([[true, true], [false, false]], $told);
    }
}
