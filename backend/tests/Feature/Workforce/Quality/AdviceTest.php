<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Access\Permissions as P;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceReview;
use App\Models\WorkforceTrial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
