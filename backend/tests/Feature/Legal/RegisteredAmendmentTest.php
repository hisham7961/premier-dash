<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Governance\Promotion;
use App\Domain\Legal\LegalFactKey;
use App\Jobs\ReevaluateAfterChange;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalGovernanceAct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * A decision from its first draft to the day an authority registers it, over HTTP.
 *
 * At every step the record says where the decision stands and what it has done in law, and the
 * company itself changes at the last step and at no other.
 */
final class RegisteredAmendmentTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const ORDINARY = [
        'particulars' => ['business' => 'Example business'],
        'decided_by_body' => 'shareholders_extraordinary',
        'decision_mode' => 'meeting',
        'decided_on' => '2024-05-01',
    ];

    private Company $company;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company, ['name' => 'Example Trading', 'entity_form' => 'Limited company']);
        $this->clerk = $this->granted([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_APPROVE_ACTIONS,
        ], $this->company);
    }

    #[Test]
    public function an_amendment_changes_the_company_on_the_day_it_is_registered_and_not_before(): void
    {
        Queue::fake();
        $this->factOn($this->entity, LegalFactKey::REGISTERED_ADDRESS, ['address' => 'Old Street 1']);
        $act = $this->draft($this->amendment());

        // The server writes down what the record says today beside what it is to say.
        $this->assertSame([
            ['field' => 'name', 'from' => 'Example Trading', 'to' => 'Example Holdings'],
            ['field' => 'entity_form', 'from' => 'Limited company', 'to' => 'Joint stock company'],
            ['field' => 'registered_address', 'from' => 'Old Street 1', 'to' => 'New Street 2'],
        ], $act['particulars']['changes']);
        $this->assertSame(['draft', 'draft'], [$act['stage']['key'], $act['effect']['state']]);

        $recorded = $this->putOnRecord((int) $act['id']);
        $this->assertSame(['recorded', 'awaiting_registration'], [$recorded['stage']['key'], $recorded['effect']['state']]);
        $this->assertStringContainsString('no effect in law', $recorded['effect']['text']);
        $this->assertStringContainsString('لا أثر له قانونا', $recorded['effect']['text_ar']);

        // Decided, on record, and nothing about the company is different.
        $this->assertSame(['Example Trading', 'Limited company', 'Old Street 1'], $this->identity());
        $this->assertSame(0, LegalEntityChange::query()->withoutLegalEntityScope()->count());

        $applied = $this->prove((int) $act['id'], '2024-05-20')->assertCreated()->json('meta.applied');

        $this->assertSame('applied', $applied['state']);
        $this->assertSame(['name', 'entity_form', 'registered_address'], array_column($applied['fields'], 'key'));
        $this->assertSame(['Example Holdings', 'Joint stock company', 'New Street 2'], $this->identity());
        $this->assertSame('registered', $this->read((int) $act['id'])['effect']['state']);
        Queue::assertPushed(ReevaluateAfterChange::class, 1);

        // The trail says who, and what of the company moved. What each of them said is the register's.
        $line = AuditLog::query()->where('action', 'legal.entity.amended')->sole();
        $this->assertSame($this->clerk->id, $line->user_id);
        $this->assertSame(['name', 'entity_form', 'registered_address'], $line->context['fields']);
        $this->assertNull($line->changes);
        $kept = LegalEntityChange::query()->withoutLegalEntityScope()->where('subject', LegalEntityChange::IDENTITY)->sole();
        $this->assertEquals(['name' => 'Example Trading', 'entity_form' => 'Limited company'], $kept->before);
        $this->assertEquals(['name' => 'Example Holdings', 'entity_form' => 'Joint stock company'], $kept->after);

        // The day before, the company is still what it was.
        $twin = fn (string $on): array => $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'twin', 'as_of='.$on))->assertOk()->json('data.entity');
        $this->assertSame(['Example Trading', 'Limited company'], [$twin('2024-05-19')['name'], $twin('2024-05-19')['entity_form']]);
        $this->assertSame(['Example Holdings', 'Joint stock company'], [$twin('2024-05-20')['name'], $twin('2024-05-20')['entity_form']]);
    }

    #[Test]
    public function a_refusal_by_the_authority_changes_nothing_and_is_kept(): void
    {
        $act = (int) $this->draft($this->amendment())['id'];
        $this->putOnRecord($act);

        $this->prove($act, null, ['outcome' => 'refused'])->assertCreated()->assertJsonPath('meta.applied', null);

        $this->assertSame(['Example Trading', 'Limited company', null], $this->identity());
        $this->assertSame('refused', $this->read($act)['effect']['state']);
        $this->assertSame(['refused'], array_column($this->read($act)['registrations'], 'outcome'));
    }

    /** A company with its new name and its old address is a company nobody registered. */
    #[Test]
    public function all_of_it_is_applied_or_none_and_the_reason_is_said(): void
    {
        // Another address is on record from the very day the registrar gives, and one of the two is wrong.
        $this->factOn($this->entity, LegalFactKey::REGISTERED_ADDRESS, ['address' => 'Old Street 1'], '2024-05-20');
        $act = (int) $this->draft($this->amendment())['id'];
        $this->putOnRecord($act);

        $applied = $this->prove($act, '2024-05-20')->assertCreated()->json('meta.applied');

        $this->assertSame(['not_applied', []], [$applied['state'], $applied['fields']]);
        $this->assertSame(['dated_on_or_before_what_it_replaces:effective_from'], $applied['problems']);
        $this->assertNotEmpty($applied['reasons'][0]['text_ar']);
        $this->assertSame(['Example Trading', 'Limited company', 'Old Street 1'], $this->identity());
        $this->assertSame(0, LegalEntityChange::query()->withoutLegalEntityScope()->count());
        // The proof is a fact of its own and stands.
        $this->assertTrue($this->read($act)['registrations'][0]['standing']);
    }

    #[Test]
    public function a_second_authority_registering_the_same_change_moves_nothing_again(): void
    {
        $act = (int) $this->draft($this->amendment())['id'];
        $this->putOnRecord($act);
        $this->prove($act, '2024-05-20')->assertCreated();

        $this->prove($act, '2024-06-20', ['external_party' => 'Example Chamber'])->assertCreated()->assertJsonPath('meta.applied.state', 'already');
        $this->assertSame(1, AuditLog::query()->where('action', 'legal.entity.amended')->count());
    }

    /** A certificate that is issued again stands in the place of the first, and whoever agrees to it reads which that is. */
    #[Test]
    public function a_second_certificate_names_the_one_it_replaces_and_stands_in_its_place(): void
    {
        [$act, $other] = array_map(function (string $title): int {
            $id = (int) $this->draft(['kind' => GovernanceActKind::NAME_CHANGE, 'title' => $title, 'particulars' => ['previous_name' => 'A', 'new_name' => 'B']])['id'];
            $this->putOnRecord($id);

            return $id;
        }, ['New name', 'Another name']);
        $first = (int) $this->prove($act, '2024-05-20')->assertCreated()->json('data.id');
        $elsewhere = (int) $this->prove($other, '2024-05-20')->assertCreated()->json('data.id');
        $again = [
            'outcome' => 'registered', 'external_party' => 'Example Registrar', 'requirement' => 'not_required', 'requirement_basis' => 'Advice of 3 May',
            'filed_on' => '2024-05-10', 'registered_on' => '2024-05-20', 'authority_reference' => 'EX-REG-2', 'instrument_kind' => 'certificate',
        ];
        $asked = fn (array $more = []): TestResponse => $this->write($act, 'registrations/attestation', $more + $again);
        $stands = 'another_proof_from_this_counterpart_stands';

        $asked()->assertUnprocessable()->assertJsonPath('problems', [$stands]);
        // A proof of another decision is not what this one replaces.
        $asked(['supersedes_registration_id' => $elsewhere])->assertUnprocessable()->assertJsonPath('problems', ['unknown:superseded_registration', $stands]);

        $waiting = (int) $asked(['supersedes_registration_id' => $first])->assertStatus(202)->json('data.approval_id');
        $lines = collect($this->actingAs($this->clerk)->getJson('/api/v1/legal/approvals/'.$waiting)->assertOk()->json('data.summary'))
            ->mapWithKeys(fn (array $line): array => [$line['label']['en'] => $line['text']['en'] ?? $line['on'] ?? null]);
        $this->assertSame(['EX-REG-1', 'Advice of 3 May'], [$lines['It replaces'], $lines['Reason given']]);
        $this->assertStringContainsString('does not have to be registered', $lines['Registering it']);
        $says = $this->read($act)['requests'][0]['says'];
        $this->assertSame([$first, 'Advice of 3 May'], [$says['supersedes_registration_id'], $says['requirement_basis']]);

        $this->agreeTo($waiting, $this->entity);
        $this->write($act, 'registrations/attest', ['approval_id' => $waiting])->assertCreated()->assertJsonPath('data.supersedes_registration_id', $first);

        // A third replaces the second. Naming the first would leave the second standing beside it.
        $asked(['authority_reference' => 'EX-REG-3', 'supersedes_registration_id' => $first])->assertUnprocessable()->assertJsonPath('problems', [$stands]);
        $second = (int) $this->read($act)['registrations'][1]['id'];
        $this->prove($act, '2024-05-20', ['authority_reference' => 'EX-REG-3', 'supersedes_registration_id' => $second])->assertCreated();
        $decision = LegalGovernanceAct::query()->withoutLegalEntityScope()->findOrFail($act);
        $this->assertSame('EX-REG-3', Promotion::provenBy($decision)?->authority_reference, 'the paper that is shown is that of the one that stands');
    }

    #[Test]
    public function a_resolution_goes_from_draft_to_record_and_each_step_says_what_it_is(): void
    {
        $paper = $this->paperOf($this->entity, 'shareholder_document', 'Signed resolution');
        $draft = $this->draft([
            'kind' => GovernanceActKind::RESOLUTION_OTHER, 'title' => 'Dividend policy', 'title_ar' => 'سياسة التوزيعات',
            'particulars' => [
                'business' => 'To keep a reserve', 'text' => 'It is resolved.', 'text_ar' => 'تقرر ما يلي.',
                'signed_by' => [['name' => 'Signatory One', 'capacity' => 'Chair']], 'document_ids' => [$paper->id],
            ],
        ]);
        $id = (int) $draft['id'];
        $this->assertSame(['draft', 'Signed resolution'], [$draft['stage']['key'], $draft['documents'][0]['title']]);

        $asked = (int) $this->write($id, 'recording')->assertStatus(202)->json('data.approval_id');
        $this->assertSame('proposed', $this->read($id)['stage']['key']);

        $this->agreeTo($asked, $this->entity);
        $this->assertSame('agreed', $this->read($id)['stage']['key']);

        $recorded = $this->write($id, 'record', ['approval_id' => $asked])->assertOk()->json('data');
        $this->assertSame(['recorded', 'registration_not_settled'], [$recorded['stage']['key'], $recorded['effect']['state']]);

        // Every part of it by name, in the order the kind asks for it.
        $full = $this->read($id);
        $this->assertSame(['business', 'text', 'text_ar', 'signed_by', 'document_ids'], array_column($full['details'], 'key'));
        $this->assertSame(['ما تقرر', 'long_text', 'To keep a reserve'], [$full['details'][0]['name_ar'], $full['details'][0]['type'], $full['details'][0]['value']]);

        // On record it is not edited. It is followed by another.
        $this->revise($id, ['kind' => GovernanceActKind::RESOLUTION_OTHER, 'title' => 'Another policy'])
            ->assertUnprocessable()->assertJsonPath('problems', ['not_drafted']);
        $next = (int) $this->draft(['kind' => GovernanceActKind::RESOLUTION_OTHER, 'title' => 'New policy', 'supersedes_act_id' => $id])['id'];
        $this->putOnRecord($next);
        $this->write($id, 'supersession', ['successor_act_id' => $next, 'reason' => 'The policy changed'])->assertOk();

        $old = $this->read($id);
        $this->assertSame(['superseded', 'ended', $next, 'To keep a reserve'], [
            $old['stage']['key'], $old['effect']['state'], $old['superseded_by']['id'], $old['particulars']['business'],
        ]);
    }

    /** What was agreed to and what is there now are both given, so that whoever is refused can compare. */
    #[Test]
    public function a_draft_changed_after_it_was_agreed_cannot_be_recorded_on_that_agreement(): void
    {
        $said = ['kind' => GovernanceActKind::RESOLUTION_OTHER, 'title' => 'Dividend policy'];
        $draft = $this->draft($said);
        $id = (int) $draft['id'];
        $asked = (int) $this->write($id, 'recording')->json('data.approval_id');
        $this->agreeTo($asked, $this->entity);

        $changed = $this->revise($id, ['title' => 'Another policy'] + $said)->assertOk()->json('data');
        $this->assertSame('draft', $changed['stage']['key']);
        $this->assertNotSame($draft['content_digest'], $changed['content_digest']);

        $refused = $this->write($id, 'record', ['approval_id' => $asked])->assertUnprocessable();
        $this->assertContains('digest_mismatch', $refused->json('problems'));
        $this->assertSame(['approved' => $draft['content_digest'], 'now' => $changed['content_digest']], $refused->json('digests'));
        $this->assertSame('drafted', $this->read($id)['record_state']);
    }

    #[Test]
    public function what_was_asked_for_is_on_the_decision_and_is_carried_out_as_it_was_asked(): void
    {
        Queue::fake();
        $id = (int) $this->draft($this->amendment())['id'];
        $this->putOnRecord($id);

        $asked = (int) $this->write($id, 'registrations/attestation', [
            'outcome' => 'registered', 'external_party' => 'Example Registrar', 'requirement' => 'required', 'filed_on' => '2024-05-10',
            'registered_on' => '2024-05-20', 'authority_reference' => 'EX-REG-7', 'instrument_kind' => 'registry_extract',
        ])->assertStatus(202)->json('data.approval_id');

        [$request] = $this->read($id)['requests'];
        $this->assertSame(['attest', $asked, 'pending', 'EX-REG-7'], [$request['does'], $request['approval_id'], $request['status'], $request['says']['authority_reference']]);
        // One who may not read who is behind the company learns that something is waiting, and not what.
        $this->assertNull($this->actingAs($this->readerOf($this->company))->getJson($this->entityUrl($this->entity, 'governance-acts/'.$id))->assertOk()->json('data.requests.0.says'));

        // Nothing is carried out before a second person agreed, and then without typing it again.
        $this->write($id, 'registrations/attest', ['approval_id' => $asked])->assertUnprocessable();
        $this->agreeTo($asked, $this->entity);
        $proof = $this->write($id, 'registrations/attest', ['approval_id' => $asked])->assertCreated()->json('data');
        $this->assertSame(['EX-REG-7', '2024-05-20'], [$proof['authority_reference'], $proof['registered_on']]);
        $this->assertSame([], $this->read($id)['requests']);

        // A request about another decision enters nothing here.
        $other = (int) $this->draft(['kind' => GovernanceActKind::NAME_CHANGE, 'title' => 'Another', 'particulars' => ['previous_name' => 'A', 'new_name' => 'B']])['id'];
        $this->putOnRecord($other);
        $this->write($other, 'registrations/attest', ['approval_id' => $asked])->assertUnprocessable();

        // The proof is asked back with a reason, which stands beside it and in no request.
        $back = (int) $this->write($id, 'registrations/'.$proof['id'].'/withdrawal', ['reason' => 'Entered on the wrong company'])->assertStatus(202)->json('data.approval_id');
        $this->assertStringNotContainsString('wrong company', json_encode(Approval::query()->withoutGlobalScopes()->findOrFail($back)->getAttributes(), JSON_THROW_ON_ERROR));
        [$request] = $this->read($id)['requests'];
        $this->assertSame(['withdraw_proof', $proof['id'], 'Entered on the wrong company'], [$request['does'], $request['registration_id'], $request['reason']]);
        $this->agreeTo($back, $this->entity);
        $this->write($id, 'registrations/'.$proof['id'].'/withdraw', ['approval_id' => $back])->assertOk()
            ->assertJsonPath('data.withdrawal_reason', 'Entered on the wrong company');

        // So is the decision.
        $back = (int) $this->write($id, 'withdrawal', ['reason' => 'It was never passed'])->assertStatus(202)->json('data.approval_id');
        $this->agreeTo($back, $this->entity);
        $this->assertSame(['withdraw', 'approved', 'It was never passed'], [($request = $this->read($id)['requests'][0])['does'], $request['status'], $request['reason']]);
        $this->write($id, 'withdraw', ['approval_id' => $back])->assertOk()->assertJsonPath('data.settled_reason', 'It was never passed');
    }

    /** @return array<string, mixed> */
    private function amendment(): array
    {
        return [
            'kind' => GovernanceActKind::CONSTITUTIONAL_AMENDMENT,
            'title' => 'Name, form and seat',
            'particulars' => ['what_changed' => 'Three articles', 'changes' => [
                ['field' => 'name', 'to' => 'Example Holdings'],
                ['field' => 'entity_form', 'to' => 'Joint stock company'],
                ['field' => 'registered_address', 'to' => 'New Street 2'],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $act
     * @return array<string, mixed>
     */
    private function draft(array $act): array
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'governance-acts'), $act + self::ORDINARY)
            ->assertCreated()->json('data');
    }

    /** @param  array<string, mixed>  $act */
    private function revise(int $id, array $act): TestResponse
    {
        return $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity, 'governance-acts/'.$id), $act + self::ORDINARY);
    }

    /** @return array<string, mixed> */
    private function putOnRecord(int $act): array
    {
        $asked = (int) $this->write($act, 'recording')->assertStatus(202)->json('data.approval_id');
        $this->agreeTo($asked, $this->entity);

        return $this->write($act, 'record', ['approval_id' => $asked])->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $more */
    private function prove(int $act, ?string $on, array $more = []): TestResponse
    {
        $proof = $more + [
            'outcome' => 'registered', 'external_party' => 'Example Registrar', 'requirement' => 'required', 'filed_on' => '2024-05-10',
            'evidence_document_id' => $this->paperOf($this->entity, 'incorporation_document', 'Registry extract')->id,
        ] + ($on === null ? [] : ['registered_on' => $on, 'authority_reference' => 'EX-REG-1', 'instrument_kind' => 'registry_extract']);

        $asked = (int) $this->write($act, 'registrations/attestation', $proof)->assertStatus(202)->json('data.approval_id');
        $this->agreeTo($asked, $this->entity);

        return $this->write($act, 'registrations/attest', $proof + ['approval_id' => $asked]);
    }

    /** @param  array<string, mixed>  $body */
    private function write(int $act, string $path, array $body = []): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'governance-acts/'.$act.'/'.$path), $body);
    }

    /** @return array<string, mixed> */
    private function read(int $act): array
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'governance-acts/'.$act))->assertOk()->json('data');
    }

    /** @return array{0: string, 1: ?string, 2: ?string} name, form and address as the record has them now */
    private function identity(): array
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->findOrFail($this->entity->id);
        $address = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'facts', 'fact_key='.LegalFactKey::REGISTERED_ADDRESS))->json('data.0.value.address');

        return [$entity->name, $entity->entity_form, $address];
    }
}
