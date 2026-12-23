<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\WorksTheQueue;
use Tests\TestCase;

/**
 * A duty through its real addresses, from being written down to being closed: with the two
 * permissions it takes and no other, shut to whoever only reads, and not there for another company.
 *
 * Every rule and name here is invented.
 */
final class TheWayOfADutyTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use WorksTheQueue;

    private const DUTIES = '/api/v1/legal/obligations';

    private const RECEIPT = ['kind' => 'filing_receipt', 'reference' => 'INVENTED-1', 'description' => 'An invented receipt.', 'occurred_on' => '2026-12-20'];

    private Company $company;

    private Jurisdiction $place;

    private LegalEntity $entity;

    /** In the same place, and somebody else's. */
    private LegalEntity $beside;

    private User $clerk;

    private User $reader;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->company, $another] = $this->seedCompanies();
        $this->place = $this->placeOnTheMap('ZZ', 'ZZ');
        $this->place->forceFill(['timezone' => 'Asia/Dubai'])->save();
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->place->id]);
        $this->beside = $this->entityOf($another, ['name' => 'Example Components', 'jurisdiction_id' => $this->place->id]);

        $manages = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS];
        $this->clerk = $this->userWith($manages, [(int) $this->company->id]);
        $this->reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $this->stranger = $this->userWith($manages, [(int) $another->id]);
    }

    #[Test]
    public function it_goes_from_written_down_to_closed_and_every_step_is_on_record(): void
    {
        $colleague = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->company->id]);

        $id = (int) $this->writtenDown()
            ->assertJsonStructure(['data' => ['id', 'legal_entity_id', 'title' => ['en', 'ar'], 'period_key', 'due_on', 'origin', 'lifecycle_state', 'to']])
            ->assertJsonPath('data.legal_entity_id', (int) $this->entity->id)
            ->assertJsonPath('data.title', ['en' => 'An invented duty', 'ar' => 'واجب مخترع'])
            ->json('data.id');
        $this->assertDatabaseHas('legal_obligations', [
            'id' => $id, 'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->place->id, 'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'A letter we were sent.', 'lifecycle_state' => LegalObligation::DRAFT, 'recorded_by' => $this->clerk->id, 'due_on' => null,
        ]);

        $this->on($id, 'assign', ['owner_id' => $colleague->id])->assertOk()->assertJsonPath('data.owner_id', (int) $colleague->id);
        $this->on($id, 'progress', ['lifecycle_state' => LegalObligation::IN_PROGRESS], $colleague)->assertOk()->assertJsonPath('data.lifecycle_state', LegalObligation::IN_PROGRESS);
        $this->on($id, 'evidence', self::RECEIPT, $colleague)->assertCreated()
            ->assertJsonPath('data.compliance_status', 'under_review')->assertJsonPath('data.evidence_count', 1);

        // Handed in is not met. It is met once somebody has accepted what shows it.
        $evidence = LegalObligationEvidence::query()->withoutLegalEntityScope()->sole();
        self::assertSame(
            [$id, (int) $this->entity->id, 'INVENTED-1', (int) $colleague->id, null],
            [(int) $evidence->legal_obligation_id, (int) $evidence->legal_entity_id, $evidence->reference, (int) $evidence->recorded_by, $evidence->reviewed_by],
        );
        $this->on($id, 'evidence/'.$evidence->id.'/accept')->assertOk()
            ->assertJsonPath('data.review_state', LegalObligationEvidence::ACCEPTED)->assertJsonPath('data.status.status', 'compliant');
        $this->on($id, 'close', ['reason' => 'It was met.'])->assertOk()->assertJsonPath('data.lifecycle_state', LegalObligation::CLOSED);

        $this->assertDatabaseHas('legal_obligations', [
            'id' => $id, 'owner_id' => $colleague->id, 'compliance_status' => 'compliant', 'lifecycle_state' => LegalObligation::CLOSED, 'closure_reason' => 'It was met.',
        ]);
        $this->assertDatabaseHas('legal_obligation_evidence', ['id' => $evidence->id, 'review_state' => LegalObligationEvidence::ACCEPTED, 'reviewed_by' => $this->clerk->id]);

        // Whoever only reads finds it as it was left.
        $this->actingAs($this->reader)->getJson(self::DUTIES)->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['total', 'per_page', 'current_page', 'last_page', 'statuses', 'boundary', 'coverage_note']])
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.lifecycle_state', LegalObligation::CLOSED);
        $this->actingAs($this->reader)->getJson(self::DUTIES.'/'.$id)->assertOk()
            ->assertJsonPath('data.evidence.0.reference', 'INVENTED-1')->assertJsonPath('data.evidence.0.accepted_by_its_recorder', false);

        $steps = ['legal.obligation.recorded_by_hand', 'legal.obligation_assigned', 'legal.obligation_progressed', 'legal.obligation_evidence_recorded', 'legal.obligation_evidence_accepted', 'legal.obligation_closed'];
        self::assertSame(
            array_map(null, $steps, [$this->clerk->id, $this->clerk->id, $colleague->id, $colleague->id, $this->clerk->id, $this->clerk->id]),
            AuditLog::query()->whereIn('action', $steps)->where('company_id', $this->company->id)->orderBy('id')->get()
                ->map(static fn (AuditLog $entry): array => [$entry->action, $entry->user_id])->all(),
        );
    }

    #[Test]
    public function every_step_is_shut_to_a_reader_and_there_is_no_such_duty_for_another_company(): void
    {
        $id = (int) $this->writtenDown()->json('data.id');
        $this->on($id, 'evidence', self::RECEIPT)->assertCreated();
        $evidence = (int) LegalObligationEvidence::query()->withoutLegalEntityScope()->sole()->id;
        $before = $this->stored($id);

        foreach ([
            'assign' => ['owner_id' => $this->clerk->id],
            'progress' => ['lifecycle_state' => LegalObligation::IN_PROGRESS],
            'evidence' => self::RECEIPT,
            'evidence/'.$evidence.'/accept' => [],
            'close' => ['reason' => 'It was met.'],
        ] as $step => $said) {
            $this->on($id, $step, $said, $this->reader)->assertForbidden()->assertJsonStructure(['error', 'message', 'message_ar']);
            $this->on($id, $step, $said, $this->stranger)->assertNotFound();
        }

        $this->writtenDown($this->reader)->assertForbidden();
        $this->writtenDown($this->stranger)->assertNotFound();

        self::assertSame($before, $this->stored($id));
        self::assertSame(1, LegalObligation::query()->withoutGlobalScopes()->count());
        self::assertSame(1, LegalObligationEvidence::query()->withoutLegalEntityScope()->count());

        $this->actingAs($this->stranger)->getJson(self::DUTIES.'/'.$id)->assertNotFound();
        $this->actingAs($this->stranger)->getJson(self::DUTIES)->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('data', []);

        // Managing duties is no leave to look into the centre.
        $blind = $this->userWith([Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->company->id]);
        $this->actingAs($blind)->getJson(self::DUTIES.'/'.$id)->assertForbidden();
        $this->on($id, 'close', ['reason' => 'It was met.'], $blind)->assertForbidden();
    }

    /** A fact is recorded, and the rule that was waiting for it is asked by a worker, for this company alone. */
    #[Test]
    public function a_rule_takes_over_what_somebody_had_added_when_the_worker_comes(): void
    {
        $rule = $this->returnsAreDueFrom(5);
        $this->workWaits();

        $id = (int) $this->actingAs($this->clerk)->postJson($this->addresses(), [
            'legal_rule_id' => $rule->legal_rule_id, 'period' => '2026-Q4', 'basis' => 'Our adviser said so.',
        ])->assertCreated()->assertJsonPath('data.origin', LegalObligation::MANUAL)->assertJsonPath('data.due_on', '2027-01-28')->json('data.id');

        $keeper = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], [(int) $this->company->id]);
        $fact = ['fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'value' => ['count' => 9], 'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2026-10-01'];
        $facts = '/api/v1/legal/entities/'.$this->entity->id.'/facts';
        $this->actingAs($this->clerk)->postJson($facts, $fact)->assertForbidden();
        $this->actingAs($keeper)->postJson($facts, $fact)->assertCreated();

        // Once because the duty was added, and once because the fact was recorded.
        self::assertSame(['ReevaluateLegalEntity', 'ReevaluateAfterChange'], $this->waitingWork());
        $this->actingAs($this->reader)->getJson(self::DUTIES.'/'.$id)->assertOk()
            ->assertJsonPath('data.origin', LegalObligation::MANUAL)->assertJsonPath('data.determined_rule_version_id', null);

        $this->aWorkerComes();

        $this->assertDatabaseHas('legal_obligations', [
            'id' => $id, 'origin' => LegalObligation::DERIVED, 'determined_rule_version_id' => $rule->id,
            'manual_provenance' => 'Our adviser said so.', 'recorded_by' => $this->clerk->id,
        ]);
        $this->actingAs($this->reader)->getJson(self::DUTIES.'/'.$id)->assertOk()
            ->assertJsonPath('data.origin', LegalObligation::DERIVED)->assertJsonPath('data.determined_rule_version_id', (int) $rule->id)
            ->assertJsonPath('data.basis_given', 'Our adviser said so.')->assertJsonPath('data.recorded_by', $this->clerk->name);

        self::assertSame(0, LegalObligation::query()->withoutGlobalScopes()->where('legal_entity_id', $this->beside->id)->count());
        $this->actingAs($this->stranger)->getJson(self::DUTIES.'/'.$id)->assertNotFound();
    }

    private function addresses(): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/obligations';
    }

    private function writtenDown(?User $by = null): TestResponse
    {
        $answer = $this->actingAs($by ?? $this->clerk)->postJson($this->addresses(), [
            'jurisdiction_id' => $this->place->id, 'topic' => 'licensing', 'title' => 'An invented duty', 'title_ar' => 'واجب مخترع', 'basis' => 'A letter we were sent.',
        ]);

        return $by === null ? $answer->assertCreated() : $answer;
    }

    /** @param  array<string, mixed>  $said */
    private function on(int $duty, string $step, array $said = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->clerk)->postJson(self::DUTIES.'/'.$duty.'/'.$step, $said);
    }

    /** @return array<string, mixed> */
    private function stored(int $duty): array
    {
        return LegalObligation::query()->withoutGlobalScopes()->findOrFail($duty)->getAttributes();
    }

    /** An invented return of every quarter, for whoever employs this many people. */
    private function returnsAreDueFrom(int $staff): LegalRuleVersion
    {
        $this->approvedRule($this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 28], key: 'duty.date', packCode: 'FIX.licensing', topic: 'licensing', publish: false);

        return $this->approvedRule(
            $this->place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-1', 'frequency' => 'quarter', 'dated_by' => 'duty.date'],
            key: 'duty.return', packCode: 'FIX.licensing', topic: 'licensing',
            expression: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => $staff]],
            inputs: ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'label' => 'Staff', 'label_ar' => 'الموظفون']],
        );
    }
}
