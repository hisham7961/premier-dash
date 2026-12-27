<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Access\Permissions as P;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceReview;
use App\Models\WorkforceTrial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/** What could be changed about the staff, out of counts and never by itself. */
final class AdviceTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheQuality([P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT]);
    }

    #[Test]
    public function the_same_finding_three_times_asks_for_training_and_twice_does_not(): void
    {
        $one = $this->analyst();
        $this->reviewed($one, 'missing_source', 2);
        self::assertSame([], $this->advice());
        $this->reviewed($one, 'missing_source', 1);

        $said = $this->advice();
        self::assertSame([['train', 'd'.$one->id, 'academy']], array_map(static fn (array $of): array => [$of['kind']['code'], $of['who']['id'], $of['leads_to']], $said));
        self::assertSame('The same finding on 3 of 3 reviewed: Source missing', $said[0]['because'][0]['en']);
        // Nothing was changed by saying it.
        self::assertSame(WorkforceDeployment::ACTIVE, $this->pastTheDoors(static fn () => $one->refresh()->state));
        self::assertSame(1, DB::table('workforce_deployment_versions')->where('deployment_id', $one->id)->count());
    }

    #[Test]
    public function three_critical_findings_ask_for_a_pause_and_loosen_no_check(): void
    {
        $one = $this->analyst();
        $this->reviewed($one, 'wrong_figure', 3, 'critical');
        self::assertSame(['hold', 'train'], array_map(static fn (array $of): string => $of['kind']['code'], $this->advice()));
        self::assertSame(0, DB::table('workforce_quality_rules')->count());
    }

    #[Test]
    public function good_at_one_kind_of_work_and_not_at_another_is_told_apart(): void
    {
        $one = $this->analyst();
        // Ten of ten at one, six of ten at the other: 100 and 60 of a hundred.
        $this->reviewed($one, null, 10, work: 'sales');
        $this->reviewed($one, null, 6, work: 'taxes');
        foreach (['unclear', 'unclear', 'missed_point', 'missed_point'] as $issue) {
            $this->reviewed($one, $issue, 1, work: 'taxes');
        }

        $said = collect($this->advice())->firstWhere('kind.code', 'specialise');
        self::assertSame(['100.0', '60.0'], array_column($said['because'], 'share'));
        self::assertStringContainsString('6 of 10', $said['because'][1]['en']);
    }

    #[Test]
    public function two_of_one_role_with_little_to_do_could_be_one_and_one_without_work_could_go(): void
    {
        [$one, $other, $idle] = [$this->analyst(), $this->analyst(), $this->analyst('risk_analyst')];
        self::assertSame([], $this->advice(), 'Nobody is judged by their first days');
        $this->pastTheDoors(static fn () => DB::table('workforce_deployments')->update(['created_at' => now()->subDays(120)]));
        $this->order($this->oursOffice, $one);
        $this->order($this->oursOffice, $other);

        $said = $this->advice();
        self::assertSame([['join', 'd'.$one->id, 'd'.$other->id], ['retire', 'd'.$idle->id, null]], array_map(static fn (array $of): array => [$of['kind']['code'], $of['who']['id'], $of['with']['id'] ?? null], $said));
    }

    #[Test]
    public function work_piles_up_with_one_while_another_of_the_role_is_free(): void
    {
        [$one, $other] = [$this->analyst(), $this->analyst()];

        for ($i = 0; $i < 11; $i++) {
            $this->order($this->oursOffice, $one);
        }

        $said = $this->advice();
        self::assertSame(['move_work', 'd'.$one->id, 'd'.$other->id, 11, 0], [$said[0]['kind']['code'], $said[0]['who']['id'], $said[0]['with']['id'], $said[0]['because'][0]['count'], $said[0]['because'][1]['count']]);
    }

    #[Test]
    public function a_role_several_offices_hardly_use_could_be_shared_and_no_foreign_office_is_named(): void
    {
        [$here, $there] = [$this->analyst(), $this->analyst(in: $this->twoBooksOffice)];
        $this->analyst(in: $this->theirsOffice);
        $this->pastTheDoors(static fn () => DB::table('workforce_deployments')->update(['created_at' => now()->subDays(120)]));

        $said = $this->callAs($this->insider, 'GET', '/api/v1/workforce/center/advice/sharing')->assertOk()->json('data');
        self::assertSame([['financial_analyst', ['d'.$here->id, 'd'.$there->id]]], array_map(static fn (array $of): array => [$of['role'], array_column(array_column($of['staff'], 'who'), 'id')], $said));
        self::assertSame([], $this->callAs($this->stranger, 'GET', '/api/v1/workforce/center/advice/sharing')->assertOk()->json('data'));
        $this->callAs($this->userWith([P::WORKFORCE_VIEW], []), 'GET', '/api/v1/workforce/center/advice/sharing')->assertForbidden();
    }

    #[Test]
    public function an_advice_opens_the_form_it_means_and_what_was_done_there_leads_back_to_it(): void
    {
        $one = $this->analyst();
        $this->reviewed($one, 'wrong_figure', 3, 'critical');
        $hold = $this->advice()[0];
        self::assertSame("/workforce/employees/{$one->id}?act=suspended&advice={$hold['key']}", $hold['form']);
        self::assertStringStartsWith("/workforce/academy/employees/{$one->id}?", $this->advice()[1]['form']);

        $form = $this->callAs($this->insider, 'GET', $this->at('quality/advice/'.$hold['key']))->assertOk()->json('data');
        self::assertSame('3 pieces of work with a critical finding in 90 days', $form['because'][0]['en']);
        // Opened and nothing done: nothing is on record, and the note says so.
        $this->callAs($this->insider, 'POST', $this->at('quality/advice/carried-out'), ['note' => $form['note']])->assertStatus(422)->assertJsonPath('problems', ['nothing_was_carried_out']);
        self::assertSame(WorkforceDeployment::ACTIVE, $this->pastTheDoors(static fn () => $one->refresh()->state));

        $this->callAs($this->insider, 'POST', $this->at("deployments/{$one->id}/moves"), ['to' => 'suspended', 'reason' => $form['because'][0]['en'], 'lock_version' => $this->pastTheDoors(static fn () => $one->refresh()->lock_version)])->assertOk();
        $kept = $this->callAs($this->insider, 'POST', $this->at('quality/advice/carried-out'), ['note' => $form['note']])->assertCreated()->json('data');
        self::assertSame(['hold', 'paused', "/workforce/employees/{$one->id}?part=history"], [$kept['kind']['code'], $kept['did']['code'], $kept['to']]);
        // Said twice it is one, and somebody else's note says nothing.
        self::assertSame($kept['id'], $this->callAs($this->insider, 'POST', $this->at('quality/advice/carried-out'), ['note' => $form['note']])->assertCreated()->json('data.id'));
        $this->callAs($this->owner, 'POST', $this->at('quality/advice/carried-out'), ['note' => $form['note']])->assertStatus(422)->assertJsonPath('problems', ['no_such_advice']);
        self::assertSame([$kept['id']], array_column($this->callAs($this->insider, 'GET', $this->at('quality/advice/carried-out'))->assertOk()->json('data'), 'id'));
        // The history of the employee leads back to the advice.
        $history = $this->callAs($this->insider, 'GET', $this->at("deployments/{$one->id}/history"))->assertOk()->json('data');
        self::assertSame(['hold', "/workforce/performance/advice?done={$kept['id']}"], [$history[0]['advice']['kind']['code'], $history[0]['advice']['to']]);
        self::assertNull($history[1]['advice'] ?? null);
        // Nothing speaks for it any more, and the way in its form is closed.
        $this->callAs($this->insider, 'GET', $this->at('quality/advice/'.$hold['key']))->assertNotFound();
    }

    #[Test]
    public function whoever_may_not_change_the_staff_sees_the_advice_and_no_form(): void
    {
        $one = $this->analyst();
        $this->reviewed($one, 'wrong_figure', 3, 'critical');
        $reader = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN], [$this->books['ours']->id]);
        $said = $this->callAs($reader, 'GET', $this->at('quality/advice'))->assertOk()->json('data.0');
        self::assertNull($said['form']);
        $this->callAs($reader, 'GET', $this->at('quality/advice/'.$said['key']))->assertForbidden();
        $this->callAs($this->stranger, 'GET', $this->at('quality/advice/'.$said['key']))->assertNotFound();
    }

    #[Test]
    public function specialising_begins_a_version_without_what_it_is_weak_at(): void
    {
        $one = $this->employ($this->oursOffice, ['skills' => [['key' => 'financial_analysis', 'version' => 1], ['key' => 'decision_draft', 'version' => 1]]], ['template_key' => 'financial_analyst', 'template_version' => 1]);
        $this->reviewed($one, null, 10, work: 'sales');
        foreach (['unclear', 'unclear', 'unclear', 'missed_point', 'missed_point'] as $issue) {
            $this->reviewed($one, $issue, 1, work: 'financial_analysis');
        }
        $this->reviewed($one, null, 5, work: 'financial_analysis');

        $said = collect($this->advice())->firstWhere('kind.code', 'specialise');
        self::assertStringStartsWith("/workforce/studio?change={$one->id}&advice=", $said['form']);
        $form = $this->callAs($this->insider, 'GET', $this->at('quality/advice/'.$said['key']))->assertOk()->json('data');
        $held = array_column($this->pastTheDoors(static fn () => $one->version->terms['skills']), 'key');
        self::assertContains('financial_analysis', $held);
        self::assertSame(array_values(array_diff($held, ['financial_analysis'])), array_column($form['filled']['terms']['skills'], 'key'));
        self::assertSame('financial_analysis', $form['filled']['without']);

        $made = $this->callAs($this->insider, 'POST', $this->at("deployments/{$one->id}/versions"), ['terms' => $form['filled']['terms'], 'lock_version' => $one->lock_version])->assertCreated()->json('data');
        $kept = $this->callAs($this->insider, 'POST', $this->at('quality/advice/carried-out'), ['note' => $form['note']])->assertCreated()->json('data');
        self::assertSame(['version_begun', 'Version 2 was begun'], [$kept['did']['code'], $kept['did']['en']]);
        self::assertSame("/workforce/studio/versions/{$made['id']}", $kept['to']);
    }

    #[Test]
    public function an_advice_to_train_leads_to_the_test_that_was_begun_for_it_and_that_leads_back(): void
    {
        $one = $this->analyst();
        $this->reviewed($one, 'missing_source', 3);
        $said = collect($this->advice())->firstWhere('kind.code', 'train');
        self::assertStringStartsWith("/workforce/academy/employees/{$one->id}?advice=", $said['form']);
        $note = $this->callAs($this->insider, 'GET', $this->at('quality/advice/'.$said['key']))->assertOk()->json('data.note');
        $this->callAs($this->insider, 'POST', $this->at('quality/advice/carried-out'), ['note' => $note])->assertUnprocessable();

        $trial = $this->pastTheDoors(fn (): WorkforceTrial => WorkforceTrial::query()->create(['office_id' => $one->office_id, 'deployment_id' => $one->id, 'version_id' => $one->version_id, 'asked_by' => $this->insider->id, 'asked_at' => now(), 'digest' => str_repeat('a', 64), 'curriculum' => 'invented', 'curriculum_version' => '1']));
        $kept = $this->callAs($this->insider, 'POST', $this->at('quality/advice/carried-out'), ['note' => $note])->assertCreated()->json('data');
        self::assertSame(['trial_begun', "/workforce/academy/trials/{$trial->id}"], [$kept['did']['code'], $kept['to']]);
        self::assertSame("/workforce/performance/advice?done={$kept['id']}", $this->callAs($this->insider, 'GET', $this->at("academy/trials/{$trial->id}"))->assertOk()->json('data.advice.to'));
    }

    #[Test]
    public function joining_hands_the_work_of_one_to_the_other_and_moving_takes_half_of_what_is_too_much(): void
    {
        [$one, $other] = [$this->analyst(), $this->analyst()];
        for ($i = 0; $i < 11; $i++) {
            $this->order($this->oursOffice, $one, ['stage' => 'queued']);
        }

        $move = $this->advice()[0];
        self::assertSame("/workforce/employees/{$one->id}?act=hand_over&advice={$move['key']}", $move['form']);
        // Moving work takes the right to give work, and no right over the staff.
        $giver = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN], [$this->books['ours']->id]);
        $form = $this->callAs($giver, 'GET', $this->at('quality/advice/'.$move['key']))->assertOk()->json('data');
        self::assertSame('d'.$other->id, $form['filled']['to']);
        self::assertCount(11, $form['filled']['orders']);
        $ticked = array_column(array_filter($form['filled']['orders'], static fn (array $of): bool => $of['ticked']), 'id');
        self::assertCount(5, $ticked);

        $this->callAs($giver, 'POST', $this->at("deployments/{$one->id}/hand-over"), ['to' => 'd'.$other->id, 'orders' => $ticked, 'done' => 'Nothing was begun'])->assertOk()->assertJsonPath('data.handed', 5);
        self::assertSame([6, 5], [$this->openOf($one), $this->openOf($other)]);
        $kept = $this->callAs($giver, 'POST', $this->at('quality/advice/carried-out'), ['note' => $form['note']])->assertCreated()->json('data');
        self::assertSame(['5 pieces of work were moved', 'd'.$one->id, 'd'.$other->id], [$kept['did']['en'], $kept['who']['id'], $kept['with']['id']]);
    }

    #[Test]
    public function the_later_of_two_retires_into_the_earlier_and_a_shared_one_is_begun_from_the_role(): void
    {
        [$one, $other, $there] = [$this->analyst(), $this->analyst(), $this->analyst(in: $this->twoBooksOffice)];
        $this->pastTheDoors(static fn () => DB::table('workforce_deployments')->update(['created_at' => now()->subDays(120)]));
        $this->order($this->oursOffice, $one);
        $this->order($this->oursOffice, $other);
        $join = collect($this->advice())->firstWhere('kind.code', 'join');
        self::assertSame("/workforce/employees/{$other->id}?act=retired&advice={$join['key']}", $join['form']);
        self::assertSame(['successor' => 'd'.$one->id, 'heir' => 'd'.$one->id], $this->callAs($this->insider, 'GET', $this->at('quality/advice/'.$join['key']))->assertOk()->json('data.filled'));

        $share = $this->callAs($this->insider, 'GET', '/api/v1/workforce/center/advice/sharing')->assertOk()->json('data.0');
        self::assertStringStartsWith('/workforce/studio/new?from=role:financial_analyst&kind=shared&advice='.$share['key'], $share['form']);
        $form = $this->callAs($this->insider, 'GET', $this->at('quality/advice/'.$share['key']))->assertOk()->json('data');
        self::assertSame('share', $form['kind']['code']);
        $this->callAs($this->insider, 'POST', $this->at('quality/advice/carried-out'), ['note' => $form['note']])->assertStatus(422);
        self::assertSame(WorkforceDeployment::ACTIVE, $this->pastTheDoors(static fn () => $there->refresh()->state));
    }

    #[Test]
    public function only_work_that_left_the_busy_one_is_told_as_moved_and_each_piece_once(): void
    {
        [$one, $other, $third] = [$this->analyst(), $this->analyst(), $this->analyst('risk_analyst')];
        $busy = array_map(fn (): int => (int) $this->order($this->oursOffice, $one, ['stage' => 'queued'])->id, range(1, 11));
        $theirs = (int) $this->order($this->oursOffice, $third, ['stage' => 'queued'])->id;
        $move = collect($this->advice())->firstWhere('kind.code', 'move_work');
        [$note, $second, $later] = [$this->noteOf($move), $this->noteOf($move), $this->noteOf($move)];
        $hands = fn (WorkforceDeployment $from, array $orders) => $this->callAs($this->insider, 'POST', $this->at("deployments/{$from->id}/hand-over"), ['to' => 'd'.$other->id, 'orders' => $orders, 'done' => 'Nothing yet'])->assertOk()->assertJsonPath('data.handed', count($orders));

        $hands($third, [$theirs]);
        $this->carries($note)->assertStatus(422)->assertJsonPath('problems', ['nothing_was_carried_out']);
        $hands($one, [$busy[0]]);
        $kept = $this->carries($note)->assertCreated()->json('data');
        self::assertSame(['One piece of work was moved', 'نُقل عمل واحد', 'd'.$one->id], [$kept['did']['en'], $kept['did']['ar'], $kept['who']['id']]);
        self::assertSame($kept['id'], $this->carries($second)->assertCreated()->json('data.id'));

        $this->travel(5)->minutes();
        $hands($one, [$busy[1], $busy[2]]);
        self::assertSame('2 pieces of work were moved', $this->carries($later)->assertCreated()->json('data.did.en'));
        self::assertSame(8, $this->openOf($one));
    }

    #[Test]
    public function one_act_is_carried_out_once_however_often_its_form_was_opened(): void
    {
        [$hold, $one] = $this->holdOf();
        [$first, $second] = [$this->noteOf($hold), $this->noteOf($hold)];
        $this->pauses($one, $this->insider);
        self::assertSame($this->carries($first)->assertCreated()->json('data.id'), $this->carries($second)->assertCreated()->json('data.id'));
        self::assertCount(1, $this->callAs($this->insider, 'GET', $this->at('quality/advice/carried-out'))->json('data'));
    }

    #[Test]
    public function what_was_done_before_the_form_was_opened_is_not_carried_out_by_it(): void
    {
        [$hold, $one] = $this->holdOf();
        $this->pauses($one, $this->insider);
        $this->pastTheDoors(static fn () => DB::table('workforce_deployments')->where('id', $one->id)->update(['state' => 'active', 'suspended_from' => null]));
        $this->travel(5)->minutes();
        $this->carries($this->noteOf($hold))->assertStatus(422)->assertJsonPath('problems', ['nothing_was_carried_out']);
    }

    #[Test]
    public function what_somebody_else_did_is_not_carried_out_by_whoever_holds_the_note(): void
    {
        [$hold, $one] = $this->holdOf();
        $note = $this->noteOf($hold);
        $this->pauses($one, $this->owner);
        $this->carries($note)->assertStatus(422)->assertJsonPath('problems', ['nothing_was_carried_out']);
    }

    #[Test]
    public function a_note_is_good_for_a_day_and_no_longer(): void
    {
        [$hold, $one] = $this->holdOf();
        $note = $this->noteOf($hold);
        $this->pauses($one, $this->insider);
        $this->travel(25)->hours();
        $this->carries($note)->assertStatus(422)->assertJsonPath('problems', ['no_such_advice']);
        // Told from the noon the offices stand at, and not from the hour the test is run.
        $this->travel(-2)->hours();
        $this->carries($note)->assertCreated();
    }

    #[Test]
    public function what_led_to_a_shared_employee_says_nothing_of_the_work_in_the_other_office(): void
    {
        [$here, $there] = [$this->analyst(), $this->analyst(in: $this->twoBooksOffice)];
        $this->pastTheDoors(static fn () => DB::table('workforce_deployments')->update(['created_at' => now()->subDays(120)]));
        $this->order($this->oursOffice, $here);
        array_map(fn () => $this->order($this->twoBooksOffice, $there), range(1, 3));
        $share = $this->callAs($this->insider, 'GET', '/api/v1/workforce/center/advice/sharing')->json('data.0');
        self::assertSame(4, $share['orders']);
        $note = $this->noteOf($share);
        $this->employ($this->oursOffice, [], ['kind' => 'shared', 'template_key' => 'financial_analyst', 'template_version' => 1, 'created_by' => $this->insider->id]);
        $this->carries($note)->assertCreated();

        $reader = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $this->callAs($reader, 'GET', "/api/v1/workforce/offices/{$this->twoBooksOffice->id}/quality/advice")->assertNotFound();
        $why = $this->callAs($reader, 'GET', $this->at('quality/advice/carried-out'))->assertOk()->json('data.0.because');
        self::assertSame([['little_work_here', 1, null, 'Work given to this role here in 90 days: 1']], array_map(static fn (array $of): array => [$of['key'], $of['count'], $of['of'], $of['en']], $why));
    }

    #[Test]
    public function the_way_from_a_history_finds_its_advice_however_many_came_after_it_and_only_in_its_office(): void
    {
        $keep = fn (WorkforceDeployment $of, int $at): int => (int) DB::table('workforce_advice_taken')->insertGetId(['office_id' => $of->office_id, 'kind' => 'hold', 'deployment_id' => $of->id, 'because' => '[]', 'did' => 'paused', 'done_to_id' => $of->id,
            'by_user_id' => $this->insider->id, 'advised_at' => now(), 'at' => now()->addSeconds($at), 'note' => hash('sha256', $of->id.':'.$at)]);
        [$one, $foreign] = [$this->analyst(), $this->analyst(in: $this->theirsOffice)];
        $all = array_map(static fn (int $at): int => $keep($one, $at), range(0, 30));
        $elsewhere = $keep($foreign, 0);
        $told = fn (string $asked): array => array_column($this->callAs($this->insider, 'GET', $this->at('quality/advice/carried-out').$asked)->assertOk()->json('data'), 'id');

        self::assertSame(array_reverse(array_slice($all, 1)), $told(''));
        self::assertSame(array_reverse($all), $told('?done='.$all[0]));
        self::assertCount(30, $told('?done='.$all[30]));
        self::assertSame($told(''), $told('?done='.$elsewhere));
        $this->callAs($this->insider, 'GET', $this->at('quality/advice/carried-out').'?done=x')->assertUnprocessable();
    }

    /** @return array{0: array<string, mixed>, 1: WorkforceDeployment} the advice to let one rest, and whom */
    private function holdOf(): array
    {
        $one = $this->analyst();
        $this->reviewed($one, 'wrong_figure', 3, 'critical');

        return [$this->advice()[0], $one];
    }

    private function noteOf(array $advice): string
    {
        return $this->callAs($this->insider, 'GET', $this->at('quality/advice/'.$advice['key']))->assertOk()->json('data.note');
    }

    private function carries(string $note): TestResponse
    {
        return $this->callAs($this->insider, 'POST', $this->at('quality/advice/carried-out'), ['note' => $note]);
    }

    private function pauses(WorkforceDeployment $one, User $by): void
    {
        $this->callAs($by, 'POST', $this->at("deployments/{$one->id}/moves"), ['to' => 'suspended', 'reason' => 'Invented', 'lock_version' => $this->pastTheDoors(static fn () => $one->refresh()->lock_version)])->assertOk();
    }

    private function openOf(WorkforceDeployment $one): int
    {
        return DB::table('workforce_orders')->where('deployment_id', $one->id)->whereNotIn('stage', ['completed', 'closed', 'cancelled'])->count();
    }

    private function analyst(string $role = 'financial_analyst', ?WorkforceOffice $in = null): WorkforceDeployment
    {
        return $this->employ($in ?? $this->oursOffice, [], ['template_key' => $role, 'template_version' => 1]);
    }

    private function reviewed(WorkforceDeployment $one, ?string $issue, int $times, string $severity = 'minor', string $work = 'sales'): void
    {
        for ($i = 0; $i < $times; $i++) {
            $order = $this->order($this->oursOffice, $one, ['stage' => 'completed', 'skill_key' => $work]);
            $made = DB::table('workforce_deliverables')->insertGetId(['office_id' => $order->office_id, 'order_id' => $order->id, 'number' => 1, 'form' => 'answer', 'content' => '{}', 'digest' => str_repeat('b', 64), 'state' => 'passed', 'plan_version' => 1,
                'deployment_id' => $one->id, 'version_id' => $one->version_id, 'checked_at' => now(), 'settled_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('workforce_checks')->insert(['office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $made, 'gate' => (string) str()->uuid(), 'moment' => 'after', 'key' => 'has_its_sources', 'state' => 'passed', 'severity' => 'material', 'saw' => '{}',
                'plan_version' => 1, 'deployment_id' => $one->id, 'version_id' => $one->version_id, 'digest' => str_repeat('b', 64), 'list_version' => 1, 'created_at' => now()]);
            $this->pastTheDoors(fn () => WorkforceReview::query()->create([
                'office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $made, 'kind' => 'sample', 'level' => 'person', 'why' => 'it_was_drawn', 'state' => 'given', 'verdict' => $issue === null ? 'accepted' : 'returned', 'severity' => $issue === null ? null : $severity,
                'findings' => $issue === null ? [] : [['issue' => $issue, 'severity' => $severity, 'said' => null, 'evidence' => [], 'order' => null]], 'method' => 'read_by_a_person', 'digest' => str_repeat('b', 64), 'plan_version' => 1,
                'worker_id' => $one->id, 'worker_version_id' => $one->version_id, 'reviewer_user_id' => $this->owner->id, 'given_at' => now(),
            ]));
        }
    }

    /** @return list<array<string, mixed>> */
    private function advice(): array
    {
        return $this->callAs($this->insider, 'GET', $this->at('quality/advice'))->assertOk()->json('data');
    }
}
