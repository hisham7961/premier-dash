<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Workflows\ComplianceWorkflows;
use App\Models\Approval;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceWorkflow;
use App\Models\ComplianceWorkflowRun;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** Steps the business defines once and follows every time, with proof and a second person where it asks for them. */
final class WorkflowsTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');
    }

    #[Test]
    public function a_step_waits_for_its_proof_and_for_somebody_else_and_only_then_opens_the_next(): void
    {
        $run = $this->start($this->define()->json('data.id'));
        [$first, $second] = $run->json('data.steps');
        self::assertSame(['current', 'waiting'], [$first['state'], $second['state']]);
        self::assertSame(['2026-06-17', '2026-06-22'], [$first['due_on'], $second['due_on']]);

        $this->complete($second['id'])->assertUnprocessable()->assertJsonPath('problems.0', 'not_its_turn:waiting');
        $this->complete($first['id'])->assertUnprocessable()->assertJsonPath('problems.0', 'required:evidence');

        $paper = $this->documentOnFile('Reconciled ledger');
        $this->attach($first['id'], $paper->id)->assertCreated();
        $asked = $this->complete($first['id'])->assertOk();
        self::assertSame(['awaiting_approval', 'waiting'], array_column($asked->json('data.steps'), 'state'));

        // Nobody has agreed yet, and what is being looked at does not change under them.
        $this->complete($first['id'])->assertUnprocessable()->assertJsonPath('problems.0', 'waiting_for_approval');
        $this->attach($first['id'], $this->documentOnFile('Another paper')->id)->assertUnprocessable();

        // Whoever carried it out cannot be the one who agrees, whatever they are allowed to do.
        $approval = (int) $asked->json('data.steps.0.approval.id');
        $this->manager()->role->permissions()->syncWithoutDetaching(Permission::query()->where('key', Permissions::LEGAL_APPROVE_ACTIONS)->pluck('id'));
        $self = $this->actingAs($this->manager()->fresh())->postJson("/api/v1/legal/approvals/{$approval}/approval", [
            'seen_digest' => Approval::query()->findOrFail($approval)->payload_digest, 'qualification' => 'fixture',
        ]);
        self::assertNotSame(200, $self->status(), 'the requester approved their own step');

        $this->approve($approval);
        $done = $this->complete($first['id'])->assertOk();
        self::assertSame(['done', 'current'], array_column($done->json('data.steps'), 'state'));

        $end = $this->complete($second['id'], 'Told the owner')->assertOk();
        $end->assertJsonPath('data.state', 'finished')->assertJsonPath('data.steps.1.note', 'Told the owner');
        $this->complete($second['id'])->assertUnprocessable()->assertJsonPath('problems.0', 'the_run_has_ended');
    }

    #[Test]
    public function an_approval_does_not_cover_a_document_swapped_in_after_it(): void
    {
        $run = $this->start($this->define()->json('data.id'));
        $step = $run->json('data.steps.0.id');
        $this->attach($step, $this->documentOnFile()->id)->assertCreated();
        $approval = (int) $this->complete($step)->assertOk()->json('data.steps.0.approval.id');
        $this->approve($approval);

        // Behind the API's back, as a script or a defect would.
        ComplianceEvidence::query()->withoutLegalEntityScope()->update(['document_sha256' => str_repeat('a', 64)]);

        $this->complete($step)->assertUnprocessable();
        self::assertSame('awaiting_approval', $this->runNow($run->json('data.id'))->json('data.steps.0.state'));
    }

    #[Test]
    public function a_refused_step_goes_back_to_whoever_does_it(): void
    {
        $run = $this->start($this->define()->json('data.id'));
        $step = $run->json('data.steps.0.id');
        $this->attach($step, $this->documentOnFile()->id)->assertCreated();
        $approval = (int) $this->complete($step)->assertOk()->json('data.steps.0.approval.id');

        $this->runAs($this->signer());
        app(ApprovalGate::class)->reject($approval, $this->signer(), (string) Approval::query()->findOrFail($approval)->payload_digest, 'The total is wrong');

        $this->complete($step)->assertUnprocessable()->assertJsonPath('problems.0', 'not_approved');
        self::assertSame('current', $this->runNow($run->json('data.id'))->json('data.steps.0.state'));
    }

    #[Test]
    public function a_run_says_which_duty_it_is_for_and_not_what_its_reader_may_not_open(): void
    {
        $workflow = $this->define()->json('data.id');
        $rule = $this->rule('privacy.notice');
        $mine = $this->owes($this->entity(), $rule);
        $theirs = $this->owes($this->entityIn($this->country(), 'Neighbour Fixture LLC'), $rule);

        $run = $this->startFor($workflow, ['legal_obligation_id' => $mine, 'started_on' => '2026-06-01'])->assertCreated();
        $about = $run->json('data.about');
        self::assertSame(['obligation', $mine, $rule->rule->title, false], [$about['subject'], $about['id'], $about['title'], $about['withheld']]);
        self::assertSame(['2026-06-01', '2026-06-30'], [$about['period_start'], $about['period_end']]);
        self::assertSame('2026-06-03', $run->json('data.steps.0.due_on'), 'the days are counted from the day it began');
        self::assertSame($about, $this->actingAs($this->reader())->getJson($this->url('compliance-workflows'))->json('data.0.runs.0.about'));

        $this->startFor($workflow, ['legal_obligation_id' => $theirs])->assertUnprocessable()->assertJsonPath('problems', ['unknown:legal_obligation_id']);

        // An entry of an area that opens only to those who may read about people.
        $person = $this->record('kyc_party', '', ['party_role' => 'director', 'party_kind' => 'person', 'party_name' => 'A Person'], ['retain_until' => '2030-01-01']);
        $this->startFor($workflow, ['legal_obligation_id' => $mine, 'compliance_record_id' => $person])->assertUnprocessable()->assertJsonPath('problems', ['one_subject_only']);
        $this->startFor($workflow, ['compliance_record_id' => $person])->assertCreated()->assertJsonPath('data.about.withheld', false)->assertJsonPath('data.about.id', $person);

        $closed = ['subject' => 'record', 'id' => null, 'module' => null, 'title' => LegalFactKey::MASK, 'title_ar' => LegalFactKey::MASK, 'link' => null, 'period_start' => null, 'period_end' => null, 'withheld' => true];
        self::assertSame($closed, $this->actingAs($this->reader())->getJson($this->url('compliance-workflows'))->json('data.0.runs.0.about'));

        $writer = $this->person('writer', [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $this->startFor($workflow, ['compliance_record_id' => $person], $writer)->assertUnprocessable()->assertJsonPath('problems', ['unknown:compliance_record_id']);
    }

    #[Test]
    public function steps_begun_about_an_incident_or_a_requirement_stand_on_its_page_with_whose_turn_it_is(): void
    {
        $doer = $this->person('doer', [Permissions::LEGAL_VIEW]);
        $workflow = $this->define(['steps' => [
            ['title' => 'Close the way in', 'due_offset_days' => 1, 'owner_user_id' => $doer->id],
            ['title' => 'Write down what was learnt', 'due_offset_days' => 7],
        ]])->json('data.id');
        $incident = $this->record('breach', 'Laptop left behind', ['detected_at' => '2026-06-14T08:00:00+04:00']);
        $duty = $this->actingAs($this->manager())->postJson($this->url('compliance-requirements'), [
            'module_key' => 'privacy', 'source_class' => 'guidance', 'title' => 'Fixture duty', 'issuer' => 'Fixture body',
        ])->assertCreated()->json('data.id');

        // The day left empty counts from today.
        $this->startFor($workflow, ['compliance_record_id' => $incident, 'started_on' => null])->assertCreated()->assertJsonPath('data.started_on', '2026-06-15');
        $this->startFor($workflow, ['compliance_requirement_id' => $duty])->assertCreated()->assertJsonPath('data.about.title', 'Fixture duty');
        $this->startFor($workflow, ['compliance_record_id' => $incident, 'compliance_requirement_id' => $duty])->assertUnprocessable()->assertJsonPath('problems', ['one_subject_only']);

        foreach (["compliance-records/{$incident}", "compliance-requirements/{$duty}"] as $page) {
            $begun = $this->actingAs($doer)->getJson($this->url($page))->assertOk()->json('data.runs');
            self::assertCount(1, $begun, $page);
            self::assertSame(['Month end check', 0, 2], [$begun[0]['title'], $begun[0]['done'], $begun[0]['of']]);
            self::assertSame(['Close the way in', $doer->name, '2026-06-16', false], [$begun[0]['now']['title'], $begun[0]['now']['owner'], $begun[0]['now']['due_on'], $begun[0]['now']['overdue']]);
        }

        // Neither is reached from another company, and what is about one entry does not stand on the next.
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $this->grant($this->manager(), $neighbour);
        $elsewhere = $this->record('breach', 'Another laptop', ['detected_at' => '2026-06-14T08:00:00+04:00'], [], $neighbour);
        $this->startFor($workflow, ['compliance_record_id' => $elsewhere])->assertUnprocessable()->assertJsonPath('problems', ['unknown:compliance_record_id']);
        $this->actingAs($this->manager())->getJson($this->url("compliance-records/{$elsewhere}", $neighbour))->assertOk()->assertJsonPath('data.runs', []);
    }

    #[Test]
    public function a_run_keeps_the_steps_it_began_with(): void
    {
        $workflow = $this->define()->json('data.id');
        $run = $this->start($workflow)->json('data.id');

        $this->actingAs($this->manager())->patchJson($this->url('compliance-workflows/'.$workflow), ['steps' => [['title' => 'One thing only']]])->assertOk()
            ->assertJsonCount(1, 'data.steps');
        self::assertCount(2, $this->runNow($run)->json('data.steps'));
    }

    #[Test]
    public function a_recurring_one_opens_once_a_period_and_never_for_a_period_that_passed(): void
    {
        $id = $this->define(['recurrence' => 'monthly', 'starts_on' => '2026-01-31'])->json('data.id');
        $this->runAs($this->manager());
        $service = app(ComplianceWorkflows::class);
        $open = fn (string $day): int => $service->openWhatIsDue($this->entity(), CarbonImmutable::parse($day, 'Asia/Dubai'));

        // June has no 31st, so it opens on its last day; and only once, however often it is asked.
        self::assertSame(0, $open('2026-06-29'));
        self::assertSame(1, $open('2026-06-30'));
        self::assertSame(0, $open('2026-06-30'));
        self::assertSame(1, $open('2026-08-31'), 'the next period did not open');

        $slots = ComplianceWorkflowRun::query()->where('compliance_workflow_id', $id)->orderBy('id')->pluck('slot')->all();
        self::assertCount(2, $slots, 'a run was made up for July, which nobody worked in');

        // Retired is retired.
        ComplianceWorkflow::query()->findOrFail($id)->update(['status' => 'retired']);
        self::assertSame(0, $open('2026-09-30'));
    }

    #[Test]
    public function a_step_that_is_due_is_on_the_due_list_until_the_run_stops(): void
    {
        $run = $this->start($this->define()->json('data.id'))->json('data.id');
        $this->travelTo('2026-06-18 09:00:00');

        $due = $this->actingAs($this->reader())->getJson($this->url('compliance-due-items?workspace=controls'))->assertOk();
        self::assertSame([['workflow_step', $run, '2026-06-17', -1]], array_map(static fn (array $row): array => [$row['subject'], $row['subject_id'], $row['due_on'], $row['days_left']], $due->json('data')));
        self::assertSame(1, $due->json('meta.overdue'));

        $this->actingAs($this->manager())->postJson($this->url("compliance-workflows/runs/{$run}/stop"), ['stopped_because' => ''])->assertUnprocessable();
        $this->postJson($this->url("compliance-workflows/runs/{$run}/stop"), ['stopped_because' => 'Not needed after all'])->assertOk()->assertJsonPath('data.state', 'stopped');
        $this->getJson($this->url('compliance-due-items'))->assertJsonCount(0, 'data');
    }

    #[Test]
    public function a_step_cannot_fall_due_before_the_one_it_follows(): void
    {
        $this->actingAs($this->manager())->postJson($this->url('compliance-workflows'), [
            'title' => 'Backwards', 'module_key' => 'internal_controls', 'steps' => [
                ['title' => 'First', 'due_offset_days' => 9], ['title' => 'Second', 'due_offset_days' => 2],
            ],
        ])->assertUnprocessable()->assertJsonPath('problems.0', 'before_the_step_it_follows:steps.1.due_offset_days');
        $this->postJson($this->url('compliance-workflows'), ['title' => 'Empty', 'module_key' => 'internal_controls', 'steps' => []])->assertUnprocessable();
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $changes */
    private function define(array $changes = []): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url('compliance-workflows'), [
            'title' => 'Month end check', 'title_ar' => 'مراجعة نهاية الشهر', 'module_key' => 'internal_controls',
            'steps' => [
                ['title' => 'Reconcile', 'title_ar' => 'المطابقة', 'due_offset_days' => 2, 'evidence_wanted' => 'The reconciled ledger', 'needs_approval' => true],
                ['title' => 'Tell the owner', 'due_offset_days' => 7],
            ],
            ...$changes,
        ])->assertCreated();
    }

    private function start(int $workflow): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url("compliance-workflows/{$workflow}/runs"))->assertCreated();
    }

    /** @param  array<string, mixed>  $about */
    private function startFor(int $workflow, array $about, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->manager())->postJson($this->url("compliance-workflows/{$workflow}/runs"), $about);
    }

    private function runNow(int $run): TestResponse
    {
        return $this->actingAs($this->manager())->getJson($this->url("compliance-workflows/runs/{$run}"))->assertOk();
    }

    private function complete(int $step, ?string $note = null): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url("compliance-workflows/run-steps/{$step}/completion"), ['note' => $note]);
    }

    private function attach(int $step, int $document): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url("compliance-workflows/run-steps/{$step}/evidence"), ['legal_document_id' => $document]);
    }
}
