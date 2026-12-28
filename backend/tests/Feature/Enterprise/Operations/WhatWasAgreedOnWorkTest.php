<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Operations;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Operations\OperationalScore;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ConnectSource;
use App\Models\EnterpriseHypothesis;
use App\Models\EnterpriseProcess;
use App\Models\EnterpriseTarget;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\WorkThatRuns;
use Tests\TestCase;

/**
 * What a company agrees on how its work goes: one person proposes with a reason, another one approves, and only then is
 * anything late or missed. What nobody agreed is told as usual and judges nobody.
 */
final class WhatWasAgreedOnWorkTest extends TestCase
{
    use RefreshDatabase;
    use WorkThatRuns;

    private ConnectSource $shop;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-16 09:00:00');
        $this->openTheEnterprise([...self::SEES_WORK, P::ENTERPRISE_IMPROVE]);
        $this->shop = $this->giveSource($this->accountOf($this->ownBooks), $this->ownBooks);
        $this->other = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_IMPROVE, P::LEGAL_VIEW], [$this->books['ours']->id]);
        UserLegalEntityAccess::query()->firstOrCreate(['user_id' => $this->other->id, 'legal_entity_id' => $this->ownBooks->id]);
        // Twelve hours to the repair and to the hand over in eight, two days and more in two.
        // One from the month before: of cases on the first day of a log nobody knows whether they began then.
        $cases = ['old' => [['in', '2026-04-01T08:00'], ['handed_over', '2026-04-02T08:00', ['is_end' => true]]]];

        foreach (range(1, 8) as $n) {
            $cases["a{$n}"] = [['in', '2026-05-04T08:00'], ['repaired', '2026-05-04T20:00'], ['handed_over', '2026-05-05T08:00', ['is_end' => true]]];
        }

        foreach (range(1, 2) as $n) {
            $cases["b{$n}"] = [['in', '2026-05-04T08:00'], ['repaired', '2026-05-06T10:00'], ['handed_over', '2026-05-07T10:00', ['is_end' => true]]];
        }

        $this->logged($this->shop, 'repair', $cases);
    }

    public function test_a_time_counts_only_once_somebody_else_approved_it(): void
    {
        self::assertSame('-', self::tiles($this->look('process', $this->ownBooks, ['process' => 'told:repair']), 'at_a_glance')['in_time']);
        $made = $this->agree('processes', $this->definition())->assertCreated()->json('data');
        self::assertSame('proposed', $made['state']);
        self::assertSame('-', self::tiles($this->look('process', $this->ownBooks, ['process' => 'told:repair']), 'at_a_glance')['in_time'], 'It was only proposed.');

        $this->agree('processes', $this->definition())->assertStatus(409);
        $this->answer($made['approval_id'], $this->insider)->assertStatus(422);
        $this->answer($made['approval_id'], $this->other)->assertOk();

        $told = $this->look('process', $this->ownBooks, ['process' => 'told:repair']);
        self::assertSame(['80', '100'], [self::tiles($told, 'at_a_glance')['in_time'], self::tiles($told, 'at_a_glance')['as_meant']]);
        self::assertSame(['Within 24 hours', '8', '2'], self::rows($told, 'agreed', 'agreed', 'kept', 'late')['in>repaired']);
        self::assertStringContainsString('2 cases took longer than the agreed 24 hours', self::sentences($this->look('today', $this->ownBooks), 'look_at')[0]);
        self::assertSame(['enterprise.process.proposed', 'enterprise.process.approved'], AuditLog::query()->where('action', 'like', 'enterprise.process.%')->orderBy('id')->pluck('action')->all());

        // The next version ends the one before it, and what it said stays.
        $next = $this->agree('processes', $this->definition('60'))->assertCreated()->json('data');
        $this->answer($next['approval_id'], $this->other)->assertOk();
        self::assertSame(['ended', 'approved'], EnterpriseProcess::query()->withoutGlobalScopes()->orderBy('version')->pluck('state')->all());
        self::assertSame('100', self::tiles($this->look('process', $this->ownBooks, ['process' => 'told:repair']), 'at_a_glance')['in_time']);
    }

    public function test_what_does_not_go_together_is_not_proposed(): void
    {
        $of = fn (array $change): TestResponse => $this->agree('processes', array_replace_recursive($this->definition(), ['definition' => $change]));

        $of(['agreed' => [['to' => 'sold']]])->assertStatus(422);
        $of(['agreed' => [['hours' => '0']]])->assertStatus(422);
        $this->agree('processes', ['process' => 'told:unheard', ...array_diff_key($this->definition(), ['process' => 1])])->assertStatus(404);
        $this->agree('processes', ['process' => 'told:repair', 'why' => 'x', 'definition' => ['steps' => ['in']]])->assertStatus(422);
        $this->parcel($this->shop, 'p1', null, '2026-05-04T08:00:00Z', null);
        $this->agree('processes', ['process' => 'fulfilment', 'why' => 'x', 'definition' => ['steps' => ['made', 'flown']]])->assertStatus(422);
        $this->agree('processes', ['process' => 'fulfilment', 'why' => 'x', 'definition' => ['agreed' => [['from' => 'made', 'to' => 'delivered', 'hours' => '72', 'in' => 'hours']]]])->assertCreated();
        self::assertSame(1, EnterpriseProcess::query()->withoutGlobalScopes()->count());
    }

    /** What it was is worked out, never sent: it stands beside the target from the day somebody proposed it. */
    public function test_a_target_has_what_it_was_and_who_answers_and_an_exception_is_not_missed(): void
    {
        $made = $this->agree('targets', $this->target('hours', '20'))->assertCreated()->json('data');
        self::assertSame(['At most 20 hours', '24 hours', $this->other->name], [$made['says'], $made['was'], $made['owner']]);
        self::assertSame([], self::rows($this->look('targets', $this->ownBooks), 'targets', 'now'), 'A target nobody approved is none.');
        $this->answer($made['approval_id'], $this->other)->assertOk();

        self::assertSame([['24', 'Missed', '24']], array_values(self::rows($this->look('targets', $this->ownBooks), 'targets', 'now', 'state', 'was')));
        self::assertStringContainsString('the target is 20', self::sentences($this->look('today', $this->ownBooks), 'look_at')[0]);

        $exception = $this->agree('targets/'.$made['id'].'/exceptions', ['from_day' => '2026-05-01', 'until_day' => '2026-05-15', 'why' => 'The workshop moved'])->assertCreated()->json('data');
        self::assertSame([['Excepted']], array_values(self::rows($this->look('targets', $this->ownBooks), 'targets', 'state')));
        $this->agree('targets/'.$made['id'].'/exceptions', ['from_day' => '2026-05-06', 'until_day' => '2026-05-09', 'why' => 'Again'])->assertStatus(409);
        $this->agree('exceptions/'.$exception['id'].'/end', [])->assertOk();
        self::assertSame([['Missed']], array_values(self::rows($this->look('targets', $this->ownBooks), 'targets', 'state')));

        $this->agree('targets', $this->target('cost_each', '5'))->assertStatus(422);
        $this->agree('targets', $this->target('in_time', '120'))->assertStatus(422);
        $this->agree('targets', [...$this->target('in_time', '90'), 'owner' => $this->stranger->id])->assertStatus(422);
    }

    /** On the days that are left it is judged, and nobody takes it out of the others by an exception of a day. */
    public function test_a_target_is_judged_on_the_days_on_which_it_counts_and_that_are_not_excepted(): void
    {
        $said = ['process' => 'told:repair', 'measure' => 'hours', 'value' => '20', 'currency' => null, 'owner' => $this->other->id, 'until_day' => null, 'why' => 'Promised to customers'];
        $late = $this->agree('targets', [...$said, 'from_day' => '2026-05-14'])->assertCreated()->json('data');
        $this->answer($late['approval_id'], $this->other)->assertOk();
        $told = $this->look('targets', $this->ownBooks);
        self::assertSame([['-', 'Not known']], array_values(self::rows($told, 'targets', 'now', 'state')), 'Nothing was finished since it counts.');
        self::assertStringContainsString('measured from 14 May 2026 to 15 May 2026', json_encode($told['gaps']));
        self::assertSame([], self::sentences($this->look('today', $this->ownBooks), 'look_at'));
        $this->agree('targets/'.$late['id'].'/end', [])->assertOk();

        $made = $this->agree('targets', [...$said, 'from_day' => '2026-05-01'])->assertCreated()->json('data');
        $this->answer($made['approval_id'], $this->other)->assertOk();
        $this->agree('targets/'.$made['id'].'/exceptions', ['from_day' => '2026-05-15', 'until_day' => '2026-05-15', 'why' => 'Stock was counted'])->assertCreated();
        self::assertSame([['24', 'Missed']], array_values(self::rows($this->look('targets', $this->ownBooks), 'targets', 'now', 'state')));
        // Eight were through on the fifth. Without that day the two of the seventh are left, after 74 hours.
        $this->agree('targets/'.$made['id'].'/exceptions', ['from_day' => '2026-05-05', 'until_day' => '2026-05-05', 'why' => 'The workshop moved'])->assertCreated();
        self::assertSame([['~74', 'Missed']], array_values(self::rows($this->look('targets', $this->ownBooks), 'targets', 'now', 'state')));
    }

    public function test_a_case_is_open_until_the_agreed_end_also_where_the_log_never_told_of_it_yet(): void
    {
        $this->logged($this->shop, 'build', ['x0' => [['begun', '2026-04-01T08:00']], 'x1' => [['begun', '2026-05-04T08:00'], ['built', '2026-05-06T08:00']], 'x2' => [['begun', '2026-05-05T08:00']]]);
        $made = $this->agree('processes', ['process' => 'told:build', 'why' => 'x', 'definition' => ['steps' => ['begun', 'drawn', 'built', 'handed_over'], 'starts' => ['begun'], 'ends' => [['handed_over']]]])->assertCreated()->json('data');
        $this->answer($made['approval_id'], $this->other)->assertOk();
        $look = $this->lookedAt($this->ownBooks, 'told:build');

        self::assertSame([3, 0], [$look->mined->cases('open'), $look->mined->cases('ended')]);
        self::assertSame(['drawn'], $look->mined->told['unseen'], 'Only what a case went past without a word is recorded by nobody.');
    }

    /** What is paid in any case is shared by what came to its outcome: three that were cancelled are none. */
    public function test_a_cancelled_case_is_not_a_finished_one(): void
    {
        $this->parcel($this->shop, 'p1', null, '2026-05-04T08:00:00Z', '2026-05-05T10:00:00Z');

        foreach (['p2', 'p3', 'p4'] as $key) {
            $this->parcel($this->shop, $key, null, '2026-05-04T08:00:00Z', null, [], ['state' => 'cancelled', 'closed_at' => '2026-05-05T10:00:00Z']);
        }

        $made = $this->agree('processes', ['process' => 'fulfilment', 'why' => 'x', 'definition' => ['fixed' => ['amount' => '1500', 'currency' => 'KWD']]])->assertCreated()->json('data');
        // Nobody agrees to how the parcels go who may not see them.
        $this->answer($made['approval_id'], $this->other)->assertForbidden();
        $this->answer($made['approval_id'], $this->whoSeesTheParcels())->assertOk();

        // Fifteen of the 31 days of May: 1500 x 15 / 31.
        self::assertSame('725.806 KWD', self::tiles($this->look('process', $this->ownBooks, ['process' => 'fulfilment']), 'cost')['fixed_each']);
    }

    public function test_nothing_is_told_from_which_the_time_of_a_small_team_could_be_worked_out(): void
    {
        $cases = ['before' => [['in', '2026-04-01T08:00'], ['out', '2026-04-02T08:00', ['is_end' => true]]]];

        foreach (range(1, 25) as $n) {
            $cases["h{$n}"] = [['in', '2026-05-04T08:00', ['team' => 'hall_a']], ['out', '2026-05-06T08:00', ['team' => 'hall_a', 'is_end' => true]]];
            $cases["d{$n}"] = [['in', '2026-05-04T08:00', ['team' => 'desk']], ['out', '2026-05-04T13:00', ['team' => 'desk', 'is_end' => true]]];
        }

        $this->logged($this->shop, 'pack', $cases);
        $agree = function (array $teams): array {
            $made = $this->agree('processes', ['process' => 'told:pack', 'why' => 'x', 'definition' => ['steps' => ['in', 'out'], 'starts' => ['in'], 'ends' => [['out']], 'teams' => $teams]])->assertCreated()->json('data');
            $this->answer($made['approval_id'], $this->other)->assertOk();

            return [$this->look('process', $this->ownBooks, ['process' => 'told:pack']), $this->look('capacity', $this->ownBooks)];
        };

        [$told, $room] = $agree(['hall_a' => 6, 'desk' => 1]);
        self::assertSame([[], [], []], [self::rows($told, 'teams', 'team'), self::rows($room, 'teams_load', 'team'), self::rows($told, 'goes_with', 'trait')]);
        self::assertContains('Teams that are not shown either, because a small one could be worked out from them: 1.', self::sentences($told, 'not_whole'));
        self::assertStringNotContainsString('hall', json_encode([$told, $room]));

        [$told] = $agree(['hall_a' => 6, 'desk' => 5]);
        self::assertSame([['desk', '5'], ['hall a', '48']], array_values(self::rows($told, 'teams', 'team', 'usual')));
        self::assertSame([], self::rows($told, 'goes_with', 'trait'), 'A team is not what makes a case long.');
    }

    public function test_who_sees_less_of_a_company_is_not_shown_a_better_score(): void
    {
        $this->doesBusiness($this->ownBooks, ['ecommerce']);

        foreach (range(1, 10) as $n) {
            $this->parcel($this->shop, "p{$n}", null, '2026-05-04T08:00:00Z', '2026-05-12T10:00:00Z', [['key' => "p{$n}-1", 'at' => '2026-05-06T10:00:00Z', 'state' => 'failed']]);
        }

        foreach ([$this->definition(), ['process' => 'fulfilment', 'why' => 'x', 'definition' => ['agreed' => [['from' => 'made', 'to' => 'delivered', 'hours' => '72', 'in' => 'hours']]]]] as $one) {
            $this->answer($this->agree('processes', $one)->assertCreated()->json('data.approval_id'), $this->whoSeesTheParcels())->assertOk();
        }

        $whole = $this->look('score', $this->ownBooks);
        self::assertSame('81.82', self::tiles($whole, 'score')['covered']);
        $part = $this->look('score', $this->ownBooks, by: $this->other);
        self::assertSame(['score' => '-', 'covered' => '0', 'version' => '1'], self::tiles($part, 'score'));
        self::assertSame([['-'], ['-'], ['-'], ['-'], ['-']], array_values(self::rows($part, 'parts-'.$this->ownBooks->id, 'value')));
    }

    public function test_a_thought_stays_one_until_it_was_tried(): void
    {
        $made = $this->agree('hypotheses', ['process' => 'told:repair', 'thought' => 'Parts come on Wednesdays only', 'test' => 'Order parts twice a week for a month'])->assertCreated()->json('data');
        $of = 'hypotheses/'.$made['id'];
        $this->agree($of.'/evidence', ['lock_version' => 1, 'side' => 'for', 'said' => 'Both late ones waited for a part'])->assertOk();
        $this->agree($of.'/evidence', ['lock_version' => 1, 'side' => 'against', 'said' => 'One of them had it'])->assertStatus(409);
        $this->agree($of.'/result', ['lock_version' => 2, 'came' => 'refuted', 'result' => 'Still two of ten', 'tested_on' => '2026-05-15'])->assertOk()->assertJsonPath('data.state', EnterpriseHypothesis::REFUTED)->assertJsonPath('data.evidence.0.side', 'for');
        $this->agree($of.'/drop', ['lock_version' => 3])->assertStatus(409);
        self::assertSame([['Did not hold up', '1', '0']], array_values(self::rows($this->look('process', $this->ownBooks, ['process' => 'told:repair']), 'thoughts', 'state', 'for', 'against')));
    }

    public function test_nobody_of_another_company_reaches_any_of_it(): void
    {
        $theirs = $this->giveSource($this->accountOf($this->theirs), $this->theirs);
        $this->logged($theirs, 'repair', ['r1' => [['in', '2026-05-04T08:00'], ['handed_over', '2026-05-06T08:00', ['is_end' => true]]]]);
        $made = $this->agree('processes', $this->definition())->json('data');
        $target = $this->agree('targets', $this->target('hours', '20'))->json('data');

        $this->actingAs($this->stranger)->getJson("/api/v1/enterprise/companies/{$this->ownBooks->id}/operations/agreements")->assertNotFound();
        $this->actingAs($this->stranger)->postJson("/api/v1/enterprise/companies/{$this->theirs->id}/operations/processes/{$made['id']}/end")->assertNotFound();
        $this->actingAs($this->stranger)->postJson("/api/v1/enterprise/companies/{$this->theirs->id}/operations/targets/{$target['id']}/end")->assertNotFound();
        self::assertNull(collect($this->actingAs($this->stranger)->getJson("/api/v1/enterprise/companies/{$this->theirs->id}/operations/agreements")->assertOk()->json('data.processes'))->firstWhere('key', 'told:repair')['waits']);
        self::assertSame(['proposed'], EnterpriseTarget::query()->withoutGlobalScopes()->pluck('state')->all());
    }

    /** Half of what the score is made of is not known: it covers less, is worked out of the rest, and is never filled with nought. */
    public function test_a_score_with_half_of_its_parts_missing(): void
    {
        self::assertCount(4, OperationalScore::MODELS);
        array_map(app(ScoreModels::class)->get(...), OperationalScore::MODELS);
        $this->doesBusiness($this->ownBooks, ['services']);
        $told = $this->look('score', $this->ownBooks);
        self::assertSame(['score' => '-', 'covered' => '22.22', 'version' => '1'], self::tiles($told, 'score'), 'Two of nine is known, which is no score.');

        $made = $this->agree('processes', $this->definition())->json('data');
        $this->answer($made['approval_id'], $this->other)->assertOk();
        $told = $this->look('score', $this->ownBooks);
        // 80 in time by 3, 100 without doing it again by 2, 100 as agreed by 2: 640 of 700. No target: its 2 are not covered.
        self::assertSame(['score' => '91.43', 'covered' => '77.78', 'version' => '1'], self::tiles($told, 'score'));
        self::assertSame(['Targets met', '-', '2', '-'], self::rows($told, 'parts-'.$this->ownBooks->id, 'part', 'value', 'weight', 'adds')['targets']);
        self::assertArrayNotHasKey('service_up', self::rows($told, 'parts-'.$this->ownBooks->id, 'part'), 'A company that serves has no service to watch.');
    }

    public function test_companies_of_another_kind_are_not_put_beside_each_other(): void
    {
        $this->logged($this->giveSource($this->accountOf($this->ours), $this->ours), 'repair', ['r1' => [['in', '2026-05-04T08:00'], ['handed_over', '2026-05-06T08:00', ['is_end' => true]]]]);
        $this->doesBusiness($this->ownBooks, ['services']);
        $this->doesBusiness($this->ours, ['ecommerce']);
        $told = $this->look('beside', [$this->ownBooks, $this->ours]);
        self::assertSame(['left_out'], array_keys($told['blocks']));

        $this->doesBusiness($this->ours, ['services']);
        $told = $this->look('beside', [$this->ownBooks, $this->ours]);
        $beside = array_find($told['blocks'], static fn (array $one): bool => $one['kind'] === 'beside');
        self::assertSame([null], array_values(array_unique(array_column($beside['questions'], 'better'))), 'It names no winner.');
        self::assertCount(2, $beside['things']);
    }

    private function agree(string $what, array $with, ?User $by = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->postJson("/api/v1/enterprise/companies/{$this->ownBooks->id}/operations/{$what}", $with);
    }

    /** Somebody else of the same company, who also sees what was bought, brought in and handed over. */
    private function whoSeesTheParcels(): User
    {
        $one = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_IMPROVE, P::LEGAL_VIEW], [$this->books['ours']->id]);
        UserLegalEntityAccess::query()->firstOrCreate(['user_id' => $one->id, 'legal_entity_id' => $this->ownBooks->id]);

        return $one;
    }

    private function answer(int $approval, User $by): TestResponse
    {
        $digest = (string) Approval::query()->withoutGlobalScopes()->findOrFail($approval)->payload_digest;

        return $this->actingAs($by)->postJson("/api/v1/legal/approvals/{$approval}/approval", ['note' => 'As it should be.', 'seen_digest' => $digest]);
    }

    /** @return array<string, mixed> */
    private function definition(string $hours = '24'): array
    {
        return ['process' => 'told:repair', 'name' => 'Repairs', 'why' => 'So that a customer knows when to come', 'definition' => ['steps' => ['in', 'repaired', 'handed_over'], 'starts' => ['in'], 'ends' => [['handed_over']], 'is' => ['repaired>handed_over' => 'wait'], 'agreed' => [['from' => 'in', 'to' => 'repaired', 'hours' => $hours, 'in' => 'hours']]]];
    }

    /** @return array<string, mixed> */
    private function target(string $measure, string $value): array
    {
        return ['process' => 'told:repair', 'measure' => $measure, 'value' => $value, 'currency' => null, 'owner' => $this->other->id, 'from_day' => '2026-05-01', 'until_day' => null, 'why' => 'Promised to customers'];
    }
}
