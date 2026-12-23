<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Work\TaskBoard;
use App\Jobs\ReevaluateAfterChange;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalLifecycleCase;
use App\Models\LegalLifecycleStage;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreesToTaxChanges;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Forming a company and closing one: steps with an owner, a day and a proof, and a company that
 * changes state only when its registrar's paper is on file.
 */
final class LifecycleCaseTest extends TestCase
{
    use AgreesToTaxChanges;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const FORMING = [
        'name_reservation', 'constitutional_documents', 'capital_deposit', 'commercial_registration', 'licence', 'tax_registration', 'bank_opening',
    ];

    private Company $company;

    private Company $other;

    private LegalEntity $planned;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
        $this->planned = $this->entityOf(null, ['name' => 'Example Newco', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft']);
        $this->clerk = $this->clerkOf($this->company, $this->planned);
    }

    #[Test]
    public function forming_a_company_is_seven_steps_in_order_each_named_in_both_languages(): void
    {
        $case = $this->open($this->planned, ['kind' => 'incorporation'])->assertCreated()->json('data');

        $this->assertSame(self::FORMING, array_column($case['stages'], 'key'));
        $this->assertSame(['waiting'], array_values(array_unique(array_column($case['stages'], 'status'))));
        $this->assertSame(['name' => 'Name reserved', 'name_ar' => 'حجز الاسم'], array_intersect_key($case['stages'][0], ['name' => 1, 'name_ar' => 1]));
        $this->assertSame(['name' => 'Not started', 'name_ar' => 'لم تبدأ'], $case['stages'][0]['status_name']);
        $this->assertSame($case['stages'][0]['id'], $case['next']);
        $this->assertSame([['id' => $case['stages'][0]['id'], 'key' => 'name_reservation', 'name' => 'Name reserved', 'name_ar' => 'حجز الاسم']], $case['stages'][1]['waits_for']);

        // Once each, and only for a company that is not there yet.
        $this->open($this->planned, ['kind' => 'incorporation'])->assertUnprocessable()->assertJsonPath('problems', ['this_work_is_already_open:kind']);
        $this->open($this->planned, ['kind' => 'dissolution'])->assertUnprocessable()->assertJsonPath('problems', ['this_company_was_never_formed:kind']);
        $this->open($this->entity, ['kind' => 'incorporation'])->assertUnprocessable()->assertJsonPath('problems', ['this_company_is_already_formed:kind']);
    }

    #[Test]
    public function whoever_opens_the_work_puts_the_steps_in_their_own_order_and_keeps_what_it_is_for(): void
    {
        $this->open($this->planned, ['kind' => 'incorporation', 'steps' => ['licence', 'name_reservation']])
            ->assertUnprocessable()->assertJsonPath('problems', ['a_step_is_missing:steps']);
        $this->open($this->planned, ['kind' => 'incorporation', 'steps' => ['licence', 'licence', 'commercial_registration', 'a_step_nobody_knows']])
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:steps', 'twice:steps']);

        $case = $this->open($this->planned, ['kind' => 'incorporation', 'steps' => ['licence', 'commercial_registration']])->assertCreated()->json('data');

        $this->assertSame(['licence', 'commercial_registration'], array_column($case['stages'], 'key'));
    }

    #[Test]
    public function a_step_has_an_owner_and_a_day_on_the_shared_list_and_ticking_it_there_proves_nothing(): void
    {
        $stage = $this->open($this->planned, ['kind' => 'incorporation'])->json('data.stages.0');
        $people = $this->actingAs($this->clerk)->getJson('/api/v1/legal/tasks/people?kind=lifecycle_stage&entity='.$this->planned->id)->assertOk()->json('data');
        $this->assertContains((int) $this->clerk->id, array_column($people, 'id'));

        $given = $this->assign($stage['id'], ['owner_id' => $this->clerk->id, 'target_on' => '2026-01-10'])->assertOk()->json('data.stages.0');
        $this->assertSame([(int) $this->clerk->id, $this->clerk->name, '2026-01-10', true, 'waiting'], [
            $given['task']['owner_id'], $given['task']['owner'], $given['task']['due_on'], $given['task']['is_late'], $given['status'],
        ]);

        $held = $this->assign($stage['id'], ['state' => 'blocked'])->assertUnprocessable();
        $this->assertSame(['blocked_states_no_reason'], $held->json('problems'));
        $held = $this->assign($stage['id'], ['state' => 'blocked', 'reason' => 'The register is closed'])->assertOk()->json('data.stages.0');
        $this->assertSame(['blocked', 'The register is closed', (int) $this->clerk->id], [$held['status'], $held['task']['blocked_reason'], $held['task']['owner_id']]);

        // One piece of work, however often it is changed, on the board everything else is on.
        $task = Task::query()->withoutGlobalScopes()->where('kind', Task::LIFECYCLE_STAGE)->sole();
        $this->assertSame([(int) $this->planned->id, 'legal_entity'], [(int) $task->legal_entity_id, $task->scope_kind]);

        app(TaskBoard::class)->move($task, Task::DONE, $this->clerk);
        $ticked = $this->lifecycle($this->planned)->json('data.cases.0.stages.0');
        $this->assertSame(['awaiting_proof', false], [$ticked['status'], $ticked['is_settled']]);
    }

    #[Test]
    public function a_step_is_given_to_somebody_who_can_open_the_company(): void
    {
        $stage = $this->open($this->planned, ['kind' => 'incorporation'])->json('data.stages.0');
        $elsewhere = $this->clerkOf($this->other);

        $this->assign($stage['id'], ['owner_id' => $elsewhere->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['the_person_does_not_reach_this_entity:owner_id']);
        $this->assign($stage['id'], ['owner_id' => 999999])->assertUnprocessable()->assertJsonPath('problems', ['unknown:owner_id']);
        $this->assertSame(0, Task::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_step_is_finished_by_its_paper_and_after_the_ones_before_it(): void
    {
        [$first, $second] = $this->open($this->planned, ['kind' => 'incorporation'])->json('data.stages');
        $paper = $this->paperOf($this->planned, 'incorporation_document', 'Name certificate');
        $theirs = $this->paperOf($this->entity, 'incorporation_document', 'Another company');
        $this->assign($first['id'], ['owner_id' => $this->clerk->id]);

        $this->settle($first['id'], ['outcome' => 'done'])->assertUnprocessable()->assertJsonPath('problems', ['needs_a_paper:evidence_document_id']);
        $this->settle($first['id'], ['outcome' => 'done', 'evidence_document_id' => $theirs->id])->assertUnprocessable()->assertJsonPath('problems', ['unknown:evidence_document_id']);
        $this->settle($second['id'], ['outcome' => 'done', 'evidence_document_id' => $paper->id])->assertUnprocessable()->assertJsonPath('problems', ['an_earlier_step_is_open:outcome']);
        $this->settle($first['id'], ['outcome' => 'done', 'evidence_document_id' => $paper->id, 'settled_on' => '2099-01-01'])->assertUnprocessable()->assertJsonPath('problems', ['not_yet:settled_on']);

        $done = $this->settle($first['id'], ['outcome' => 'done', 'evidence_document_id' => $paper->id, 'settled_on' => '2026-02-01'])->assertOk()->json('data');
        $this->assertSame(['done', '2026-02-01', (int) $paper->id, 1, $second['id']], [
            $done['stages'][0]['status'], $done['stages'][0]['settled_on'], $done['stages'][0]['evidence']['id'], $done['finished'], $done['next'],
        ]);
        // Its owner is not left with it on their list.
        $this->assertSame(Task::DONE, Task::query()->withoutGlobalScopes()->sole()->state);

        $this->settle($first['id'], ['outcome' => 'done', 'evidence_document_id' => $paper->id])->assertUnprocessable()->assertJsonPath('problems', ['the_step_is_finished:outcome']);
    }

    #[Test]
    public function a_refused_step_is_still_to_be_done_and_the_refusal_stays_on_record(): void
    {
        $stage = $this->open($this->planned, ['kind' => 'incorporation'])->json('data.stages.0');

        $this->settle($stage['id'], ['outcome' => 'refused'])->assertUnprocessable()->assertJsonPath('problems', ['missing:note']);
        $refused = $this->settle($stage['id'], ['outcome' => 'refused', 'note' => 'The name is taken', 'settled_on' => '2026-02-01'])->assertOk()->json('data.stages.0');
        $this->assertSame(['refused', false, 'The name is taken'], [$refused['status'], $refused['is_settled'], $refused['note']]);

        $this->settle($stage['id'], ['outcome' => 'done', 'evidence_document_id' => $this->paperOf($this->planned)->id, 'settled_on' => '2026-02-20'])->assertOk();

        $kept = LegalEntityChange::query()->withoutLegalEntityScope()->where('subject', LegalEntityChange::LIFECYCLE_STAGE)->orderBy('id')->get();
        $this->assertSame([['refused', 'The name is taken'], ['done', null]], $kept->map(static fn ($row): array => [$row->after['outcome'], $row->source_note])->all());
        $this->assertSame('refused', $kept[1]->before['outcome']);
    }

    #[Test]
    public function a_step_finished_by_mistake_is_opened_again_with_the_reason(): void
    {
        $case = $this->open($this->planned, ['kind' => 'incorporation', 'steps' => ['licence', 'commercial_registration']])->json('data');
        $paper = $this->paperOf($this->planned, 'incorporation_document');
        $act = $this->incorporation($this->planned);
        $this->proofOf($act, '2024-02-10', $paper);

        $this->settle($case['stages'][0]['id'], ['outcome' => 'not_needed', 'note' => 'This activity needs none', 'settled_on' => '2026-02-01'])->assertOk();
        $finished = $this->settle($case['stages'][1]['id'], ['outcome' => 'done', 'legal_governance_act_id' => $act->id, 'settled_on' => '2026-03-01'])->assertOk()->json('data');
        $this->assertSame(['finished', 2, null], [$finished['state'], $finished['finished'], $finished['next']]);

        $this->settle($case['stages'][0]['id'], ['outcome' => 'open', 'correction' => true])->assertUnprocessable()->assertJsonPath('problems', ['missing:note']);
        $again = $this->settle($case['stages'][0]['id'], ['outcome' => 'open', 'correction' => true, 'note' => 'It does need one'])->assertOk()->json('data');
        $this->assertSame(['open', 'waiting', 1], [$again['state'], $again['stages'][0]['status'], $again['finished']]);
    }

    #[Test]
    public function the_step_the_work_is_for_needs_a_decision_its_registrar_has_registered(): void
    {
        $stage = $this->open($this->planned, ['kind' => 'incorporation', 'steps' => ['commercial_registration']])->json('data.stages.0');
        $done = fn (int $act): TestResponse => $this->settle($stage['id'], ['outcome' => 'done', 'legal_governance_act_id' => $act]);
        $act = $this->incorporation($this->planned);
        $elsewhere = $this->recordedAct($this->planned, GovernanceActKind::RESOLUTION_OTHER, ['business' => 'Something else']);

        $this->settle($stage['id'], ['outcome' => 'not_needed', 'note' => 'We would rather not'])->assertUnprocessable()->assertJsonPath('problems', ['this_step_is_what_the_work_is_for:outcome']);
        $done((int) $elsewhere->id)->assertUnprocessable()->assertJsonPath('problems', ['that_decision_cannot_cause_this:legal_governance_act_id']);
        $done((int) $act->id)->assertUnprocessable()->assertJsonPath('problems', ['no_authority_has_registered_it:legal_governance_act_id']);

        $this->proofOf($act);
        $done((int) $act->id)->assertUnprocessable()->assertJsonPath('problems', ['the_proof_has_no_paper:legal_governance_act_id']);

        $this->proofOf($act, '2024-02-11', $this->paperOf($this->planned, 'incorporation_document'));
        $done((int) $act->id)->assertOk()->assertJsonPath('data.stages.0.decision.id', (int) $act->id);

        // Every step is finished and the company is still only planned: this work forms nobody.
        $this->assertSame(LegalEntity::KIND_PLANNED, $this->fresh($this->planned)->kind);
    }

    #[Test]
    public function a_planned_company_stays_planned_and_unnumbered_until_its_registrars_paper_is_here(): void
    {
        Queue::fake();
        $promote = fn (array $body = ['registration_number' => 'EX-100']): TestResponse => $this->actingAs($this->clerk)
            ->postJson($this->entityUrl($this->planned, 'promotion'), $body);
        $refused = function (TestResponse $response, array $why): void {
            $response->assertUnprocessable()->assertJsonPath('problems', $why);
            $this->assertCount(count($why), $response->json('details'), 'a refusal has no sentence');
            $this->assertSame([LegalEntity::KIND_PLANNED, null, null], [
                $this->fresh($this->planned)->kind, $this->fresh($this->planned)->registration_number, $this->fresh($this->planned)->formation_date,
            ]);
        };

        $refused($promote(), ['no_incorporation_act:kind']);

        // A draft is nobody's decision yet.
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->planned, 'governance-acts'), [
            'kind' => GovernanceActKind::INCORPORATION, 'title' => 'Form the company', 'decided_by_body' => 'sole_owner', 'decision_mode' => 'sole_owner_decision',
            'decided_on' => '2024-01-05', 'particulars' => ['jurisdiction' => 'AE', 'entity_form' => 'Limited company'],
        ])->assertCreated();
        $refused($promote(), ['the_incorporation_act_is_still_a_draft:kind', 'no_authority_has_registered_it:kind', 'nobody_has_approved_it:kind']);

        DB::table('legal_governance_acts')->where('record_state', 'drafted')->delete();
        $act = $this->incorporation($this->planned);
        $refused($promote(), ['no_authority_has_registered_it:kind']);

        // The number of a certificate typed in is not the certificate.
        $this->proofOf($act);
        $refused($promote(), ['the_proof_has_no_paper:kind']);
        // And the ordinary way of changing a record is no way around it.
        $refused($this->actingAs($this->clerk)->patchJson($this->entityUrl($this->planned), [
            'kind' => LegalEntity::KIND_REGISTERED, 'registration_number' => 'EX-100',
        ]), ['the_proof_has_no_paper:kind']);

        $paper = $this->paperOf($this->planned, 'incorporation_document');
        $this->proofOf($act, '2024-03-15', $paper);
        $refused($promote([]), ['missing:registration_number']);

        $promote()->assertOk()->assertJsonPath('data.kind', LegalEntity::KIND_REGISTERED)
            ->assertJsonPath('data.registration_number', 'EX-100')
            // The day its registrar entered it, whatever day this was typed.
            ->assertJsonPath('data.formation_date', '2024-03-15');

        $change = LegalEntityChange::query()->withoutLegalEntityScope()->where('subject', LegalEntityChange::IDENTITY)->where('action', LegalEntityChange::CHANGED)->sole();
        $this->assertSame(['2024-03-15', (int) $act->id, (int) $paper->id], [
            $change->effective_on->toDateString(), (int) $change->caused_by_act_id, (int) $change->evidence_document_id,
        ]);
        $this->assertTrue(AuditLog::query()->where('action', 'legal.entity.promoted')->exists());
        Queue::assertPushed(ReevaluateAfterChange::class, 1);

        $promote()->assertUnprocessable()->assertJsonPath('problems', ['this_company_is_already_formed:kind']);
    }

    #[Test]
    public function a_company_is_not_dissolved_while_an_authority_still_has_it_on_its_books(): void
    {
        $tax = $this->registration('vat', 'active', 'EX-VAT-1');
        $payroll = $this->registration('payroll', 'suspended', 'EX-PAY-1');
        $this->registration('customs', 'deregistered', 'EX-CUS-1', '2024-06-30');
        $this->dissolutionOnFile();

        $refused = $this->dissolve()->assertUnprocessable();
        $this->assertSame(['a_registration_is_still_open:status'], $refused->json('problems'));
        $this->assertSame(['EX-VAT-1', 'EX-PAY-1'], array_column($refused->json('blocking.registrations'), 'number'));
        $this->assertSame('active', $this->fresh($this->entity)->status);

        // Nor by a repair that never came through here.
        try {
            DB::transaction(fn () => DB::table('legal_entities')->where('id', $this->entity->id)->update(['status' => 'dissolved', 'dissolution_date' => '2026-05-01']));
            $this->fail('the database let a company go while an authority still had it');
        } catch (QueryException $refusal) {
            $this->assertStringContainsString('still has an open', $refusal->getMessage());
        }

        $case = $this->open($this->entity, ['kind' => 'dissolution', 'steps' => ['deregistration', 'final_deregistration']])->assertCreated()->json('data');
        $this->assertSame(['deregistration', 'deregistration', 'final_deregistration'], array_column($case['stages'], 'key'));
        $this->assertSame(['EX-VAT-1', 'EX-PAY-1', null], array_map(static fn (array $stage): ?string => $stage['registration']['number'] ?? null, $case['stages']));

        // One ends with its paper.
        $this->settle($case['stages'][0]['id'], ['outcome' => 'done'], $this->entity)->assertUnprocessable()->assertJsonPath('problems', ['the_registration_is_still_open:outcome']);
        $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity, 'registrations/'.$tax->id), [
            'status' => 'deregistered', 'effective_to' => '2026-04-30', 'effective_on' => '2026-04-30',
        ])->assertAccepted();
        $this->settle($case['stages'][0]['id'], ['outcome' => 'done'], $this->entity)->assertUnprocessable()->assertJsonPath('problems', ['the_registration_is_still_open:outcome']);
        $this->agreeToTheRegistration();
        $this->settle($case['stages'][0]['id'], ['outcome' => 'done'], $this->entity)->assertUnprocessable()->assertJsonPath('problems', ['needs_a_paper:evidence_document_id']);
        $this->settle($case['stages'][0]['id'], ['outcome' => 'done', 'evidence_document_id' => $this->paperOf($this->entity)->id], $this->entity)->assertOk();

        $refused = $this->dissolve()->assertUnprocessable();
        $this->assertSame(['a_registration_is_still_open:status', 'a_step_of_closing_is_still_open:status'], $refused->json('problems'));
        $this->assertSame(['EX-PAY-1'], array_column($refused->json('blocking.registrations'), 'number'));

        // The other is left standing, and somebody says why.
        $this->settle($case['stages'][1]['id'], ['outcome' => 'not_needed'], $this->entity)->assertUnprocessable()->assertJsonPath('problems', ['missing:note']);
        $this->settle($case['stages'][1]['id'], ['outcome' => 'not_needed', 'note' => 'The office closes it by itself after the final return'], $this->entity)->assertOk();

        $this->dissolve()->assertOk()->assertJsonPath('data.status', 'dissolved');
        $this->assertSame('suspended', $payroll->refresh()->status, 'closing the company rewrote a registration');
    }

    #[Test]
    public function an_exception_made_in_work_that_was_given_up_is_no_exception(): void
    {
        $this->registration('vat', 'active', 'EX-VAT-1');
        $this->dissolutionOnFile();
        $case = $this->open($this->entity, ['kind' => 'dissolution', 'steps' => ['deregistration', 'final_deregistration']])->json('data');
        $this->settle($case['stages'][0]['id'], ['outcome' => 'not_needed', 'note' => 'Left standing'], $this->entity)->assertOk();

        $giveUp = fn (array $body): TestResponse => $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'lifecycle/cases/'.$case['id'].'/give-up'), $body);
        $giveUp([])->assertUnprocessable()->assertJsonPath('problems', ['missing:reason']);
        $giveUp(['reason' => 'The company goes on'])->assertOk()->assertJsonPath('data.state', 'given_up');

        $this->dissolve()->assertUnprocessable()->assertJsonPath('problems', ['a_registration_is_still_open:status']);
        $this->settle($case['stages'][1]['id'], ['outcome' => 'refused', 'note' => 'Too late'], $this->entity)->assertUnprocessable()->assertJsonPath('problems', ['the_work_is_closed:stage']);
    }

    #[Test]
    public function a_registration_found_while_the_company_is_being_closed_is_one_more_step(): void
    {
        $this->registration('vat', 'active', 'EX-VAT-1');
        $this->open($this->entity, ['kind' => 'dissolution']);
        $place = $this->placeOnTheMap('AE');

        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'registrations'), [
            'kind' => 'withholding', 'status' => 'active', 'number' => 'EX-WHT-1', 'jurisdiction_id' => $place->id, 'effective_from' => '2025-01-01',
        ])->assertAccepted();
        $this->agreeToTheRegistration();

        $stages = $this->lifecycle($this->entity)->json('data.cases.0.stages');
        $this->assertSame(
            ['resolution_to_liquidate', 'liquidator_appointment', 'creditor_clearance', 'tax_clearance', 'deregistration', 'deregistration', 'final_deregistration'],
            array_column($stages, 'key'),
        );
        $this->assertSame('EX-WHT-1', $stages[5]['registration']['number']);
    }

    #[Test]
    public function everything_about_a_dissolved_company_can_still_be_read(): void
    {
        $registration = $this->registration('vat', 'deregistered', 'EX-VAT-1', '2026-04-30');
        $fact = $this->factOn($this->entity, 'market', ['country' => 'AE'], '2020-01-01');
        $place = LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => 'branch', 'name' => 'Example branch', 'opened_on' => '2020-01-01', 'closed_on' => '2026-04-30',
        ]);
        $act = $this->dissolutionOnFile();
        $before = [$registration->refresh()->getAttributes(), $fact->refresh()->getAttributes(), $place->refresh()->getAttributes()];

        $this->dissolve()->assertOk();

        $this->assertSame($before, [$registration->refresh()->getAttributes(), $fact->refresh()->getAttributes(), $place->refresh()->getAttributes()]);
        $read = fn (string $path, string $query = '') => $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, $path, $query))->assertOk();
        $this->assertSame([(int) $registration->id], array_column($read('registrations')->json('data'), 'id'));
        $this->assertSame([(int) $fact->id], array_column($read('facts')->json('data'), 'id'));
        $this->assertSame([(int) $place->id], array_column($read('establishments', 'history=1')->json('data'), 'id'));
        $this->assertContains((int) $act->id, array_column($read('governance-acts')->json('data'), 'id'));
        $this->assertSame('dissolved', $read('changes')->json('data.0.after.status'));

        // And nothing new can be running on a company that is gone.
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'registrations'), [
            'kind' => 'customs', 'status' => 'active', 'jurisdiction_id' => $this->placeOnTheMap('AE')->id,
        ])->assertUnprocessable()->assertJsonPath('problems', ['a_dissolved_company_is_on_no_register:status']);
        $this->open($this->entity, ['kind' => 'dissolution'])->assertUnprocessable()->assertJsonPath('problems', ['this_company_is_already_dissolved:kind']);
    }

    #[Test]
    public function the_work_of_one_company_is_not_found_by_somebody_who_holds_another(): void
    {
        $case = $this->open($this->planned, ['kind' => 'incorporation'])->json('data');
        $stranger = $this->clerkOf($this->other);
        $as = fn (string $method, string $path, array $body = []): TestResponse => $this->actingAs($stranger)->json($method, $this->entityUrl($this->planned, $path), $body);

        $as('GET', 'lifecycle')->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/legal/tasks/people?kind=lifecycle_stage&entity='.$this->planned->id)->assertNotFound();
        $as('POST', 'lifecycle/cases', ['kind' => 'incorporation'])->assertNotFound();
        $as('POST', 'lifecycle/cases/'.$case['id'].'/give-up', ['reason' => 'Because'])->assertNotFound();
        $as('PATCH', 'lifecycle/stages/'.$case['stages'][0]['id'], ['state' => 'in_progress'])->assertNotFound();
        $as('POST', 'lifecycle/stages/'.$case['stages'][0]['id'].'/outcome', ['outcome' => 'not_needed', 'note' => 'No'])->assertNotFound();
        $as('POST', 'promotion', ['registration_number' => 'EX-1'])->assertNotFound();

        // Nor through a company they do hold.
        $theirs = $this->entityOf($this->other);
        $this->actingAs($stranger)->postJson($this->entityUrl($theirs, 'lifecycle/stages/'.$case['stages'][0]['id'].'/outcome'), ['outcome' => 'not_needed', 'note' => 'No'])->assertNotFound();
        $this->assertNull(LegalLifecycleStage::query()->withoutLegalEntityScope()->findOrFail($case['stages'][0]['id'])->outcome);

        // Reading is not writing.
        $reader = $this->readerOf($this->planned);
        $this->actingAs($reader)->getJson($this->entityUrl($this->planned, 'lifecycle'))->assertOk();
        $this->actingAs($reader)->postJson($this->entityUrl($this->planned, 'lifecycle/cases'), ['kind' => 'incorporation'])->assertForbidden();
        $this->assertSame(1, LegalLifecycleCase::query()->withoutLegalEntityScope()->count());
    }

    /** @param  array<string, mixed>  $body */
    private function open(LegalEntity $entity, array $body): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($entity, 'lifecycle/cases'), $body);
    }

    private function lifecycle(LegalEntity $entity): TestResponse
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($entity, 'lifecycle'))->assertOk();
    }

    /** @param  array<string, mixed>  $body */
    private function assign(int $stage, array $body): TestResponse
    {
        return $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->planned, 'lifecycle/stages/'.$stage), $body);
    }

    /** @param  array<string, mixed>  $body */
    private function settle(int $stage, array $body, ?LegalEntity $entity = null): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($entity ?? $this->planned, 'lifecycle/stages/'.$stage.'/outcome'), $body);
    }

    private function dissolve(): TestResponse
    {
        return $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity), [
            'status' => 'dissolved', 'dissolution_date' => '2026-05-01', 'effective_on' => '2026-05-01',
        ]);
    }

    /** The decision that this company goes, and the registrar's word that it has. */
    private function dissolutionOnFile()
    {
        $act = $this->recordedAct($this->entity, GovernanceActKind::LIFECYCLE_TRANSITION, ['from_status' => 'active', 'to_status' => 'dissolved'], ['decided_on' => '2026-04-01']);
        $this->proofOf($act, '2026-05-01', $this->paperOf($this->entity, 'government_correspondence', 'Removal certificate'));

        return $act;
    }

    private function incorporation(LegalEntity $entity)
    {
        return $this->recordedAct($entity, GovernanceActKind::INCORPORATION, ['jurisdiction' => 'AE', 'entity_form' => 'Limited company'], ['decided_on' => '2024-01-05']);
    }

    private function registration(string $kind, string $status, string $number, ?string $until = null): LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => $kind, 'status' => $status, 'number' => $number,
            'jurisdiction_id' => $this->placeOnTheMap('AE')->id, 'effective_from' => '2020-01-01', 'effective_to' => $until,
        ])->refresh();
    }

    private function fresh(LegalEntity $entity): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->findOrFail($entity->id);
    }
}
