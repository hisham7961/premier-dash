<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Governance\GovernanceRegistry;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The one writer of `legal_governance_acts`, and what it refuses.
 *
 * `GovernanceSpineTest` is about what the DATABASE refuses — the CHECKs, the triggers, the frozen
 * columns — and runs its writes straight at the table. This is about what reaches a person: every
 * one of those refusals restated as a key they can act on, plus the four things no constraint can
 * ask. The two overlap deliberately. A refusal that exists only here is one a later session can
 * delete; a refusal that exists only in the database arrives as five hundred words of SQL.
 *
 * The sequence under test throughout is §18's: draft, revise, ask, a second person decides, record.
 * Nothing in it incorporates a company, and the one place this platform's record can say a company
 * exists is the separate proof table, which has its own file.
 */
final class GovernanceRegistryTest extends TestCase
{
    use RefreshDatabase;

    private GovernanceRegistry $registry;

    private LegalEntity $entity;

    private User $clerk;

    private User $decider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();

        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Premier Holding',
            'kind' => LegalEntity::KIND_PLANNED,
            'status' => 'draft',
            'country_code' => 'AE',
        ]);

        // `legal.approve_actions` as well: attesting and retracting a proof are priced at the
        // grant whose own description is "an act with an effect outside this platform".
        $grants = [
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_ENTITIES,
            Permissions::LEGAL_APPROVE_ACTIONS,
        ];

        $this->clerk = $this->reader($grants);
        $this->decider = $this->reader($grants);

        $this->registry = app(GovernanceRegistry::class);
        $this->asReader($this->clerk);
    }

    // ── The draft ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_draft_is_born_with_the_digest_of_what_it_says(): void
    {
        [$act, $problems] = $this->registry->draft($this->entity->id, $this->resolution(), $this->clerk);

        self::assertSame([], $problems);
        self::assertNotNull($act);
        self::assertSame(LegalGovernanceAct::DRAFTED, $act->record_state);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $act->content_digest);

        // The digest is over the stored columns, so it can be recomputed from the row alone.
        self::assertSame(
            GovernanceActKind::digestOf([
                'legal_entity_id' => $this->entity->id,
                'kind' => GovernanceActKind::RESOLUTION_OTHER,
                'title' => 'A resolution of the board',
                'particulars' => ['business' => 'To approve the annual accounts'],
                'decided_by_body' => 'board',
                'decision_mode' => 'meeting',
                'decided_on' => '2026-03-04',
                'decided_on_is_unknown' => false,
            ]),
            $act->content_digest,
        );
    }

    /**
     * An entity this reader cannot reach is unknown, not forbidden.
     *
     * The registry stays inside `LegalEntityScope`, which fails closed, so a reader with no grant
     * over the entity gets the same answer as for an id that does not exist. That is the answer
     * §29 asks for: a 403 would confirm the entity is there.
     */
    #[Test]
    public function an_entity_outside_the_readers_grant_is_unknown(): void
    {
        $stranger = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], grant: false);
        $this->asReader($stranger);

        [$act, $problems] = $this->registry->draft($this->entity->id, $this->resolution(), $stranger);

        self::assertNull($act);
        self::assertSame(['unknown:legal_entity'], $problems);
    }

    #[Test]
    public function every_refusal_the_form_can_earn_is_collected_rather_than_thrown_one_at_a_time(): void
    {
        [$act, $problems] = $this->registry->draft($this->entity->id, [
            'kind' => 'not_a_kind',
            'title' => '   ',
            'decision_mode' => 'telepathy',
            'decided_by_body' => 'the_vibes',
            'decided_on' => now()->addMonth()->toDateString(),
            'operative_from' => '2026-06-30',
            'operative_to' => '2026-06-01',
        ], $this->clerk);

        self::assertNull($act);

        foreach ([
            'unknown:act_kind',
            'missing:title',
            'unknown:decision_mode',
            'unknown:decided_by_body',
            'decided_on_is_in_the_future',
            'period_is_not_ordered',
        ] as $expected) {
            self::assertContains($expected, $problems, 'a person filling this form was not told about '.$expected);
        }
    }

    /**
     * A delegation that had expired did not authorise a decision taken after it.
     *
     * No constraint compares the two dates — the schema pins the authorising act to the same entity
     * and stops there — so this is one of the four things only the registry can ask.
     */
    #[Test]
    public function an_authorising_act_that_was_not_operative_on_the_day_is_refused(): void
    {
        $delegation = $this->recorded([
            'kind' => GovernanceActKind::DELEGATION_OF_AUTHORITY,
            'title' => 'Delegation to the manager',
            'particulars' => ['scope' => 'Day-to-day banking', 'delegate' => 'The general manager'],
            'operative_from' => '2026-01-01',
            'operative_to' => '2026-02-28',
        ]);

        [$act, $problems] = $this->registry->draft($this->entity->id, [
            ...$this->resolution(),
            'authorising_act_id' => $delegation->id,
            'decided_on' => '2026-06-01',
        ], $this->clerk);

        self::assertNull($act);
        self::assertContains('the_authorising_act_was_not_operative_on_that_date', $problems);
    }

    #[Test]
    public function a_minute_reference_already_used_on_this_entity_is_refused(): void
    {
        [$first] = $this->registry->draft(
            $this->entity->id,
            [...$this->resolution(), 'minute_reference' => 'BM-2026-03'],
            $this->clerk,
        );

        self::assertNotNull($first);

        [$second, $problems] = $this->registry->draft(
            $this->entity->id,
            [...$this->resolution(), 'minute_reference' => 'BM-2026-03', 'title' => 'Another resolution'],
            $this->clerk,
        );

        self::assertNull($second);
        self::assertContains('minute_reference_is_already_used', $problems);
    }

    // ── The revision ─────────────────────────────────────────────────────────────────────

    /**
     * Revising a draft closes the approval waiting on what it used to say.
     *
     * Without this, a decider approves the text they read yesterday and the recording then fails
     * with a digest mismatch nobody asked for — or, worse, the digest was too narrow and it
     * succeeds. `ApprovalGate::supersede()` documents this exact transition.
     */
    #[Test]
    public function revising_a_draft_supersedes_the_request_to_record_what_it_used_to_say(): void
    {
        [$act] = $this->registry->draft($this->entity->id, $this->resolution(), $this->clerk);
        self::assertNotNull($act);

        // Captured before the revision: `reviseDraft()` mutates this very row, so reading the old
        // digest off `$act` afterwards would compare the new one with itself.
        $before = (string) $act->content_digest;

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);
        self::assertSame(Approval::PENDING, $approval->status);

        [$revised] = $this->registry->reviseDraft(
            $act,
            [...$this->resolution(), 'title' => 'A resolution of the board, as amended'],
            $this->clerk,
        );

        self::assertNotNull($revised);
        self::assertSame(Approval::SUPERSEDED, $approval->fresh()?->status);
        self::assertNotSame($before, (string) $revised->content_digest);
    }

    /** A revision that changes nothing leaves the request alone. */
    #[Test]
    public function a_revision_that_changes_nothing_leaves_the_request_pending(): void
    {
        [$act] = $this->registry->draft($this->entity->id, $this->resolution(), $this->clerk);
        self::assertNotNull($act);

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);

        $this->registry->reviseDraft($act, $this->resolution(), $this->clerk);

        self::assertSame(Approval::PENDING, $approval->fresh()?->status);
    }

    #[Test]
    public function a_recorded_act_cannot_be_revised(): void
    {
        $act = $this->recorded();

        [$revised, $problems] = $this->registry->reviseDraft(
            $act,
            [...$this->resolution(), 'title' => 'Something else'],
            $this->clerk,
        );

        self::assertNull($revised);
        self::assertSame(['not_drafted'], $problems);
    }

    // ── The recording ────────────────────────────────────────────────────────────────────

    /**
     * The payload carries identifiers and digests, and never the act's words.
     *
     * `approvals.payload` is read by the approvals queue, which knows nothing of
     * `legal.view_sensitive_parties`. A title in there is a side door around §5's masking for the
     * twelve sensitive kinds — a share transfer's own title names the parties.
     */
    #[Test]
    public function the_recording_payload_carries_no_word_of_the_act(): void
    {
        $act = $this->draftOf([
            'kind' => GovernanceActKind::SHARE_TRANSFER,
            'title' => 'Transfer of 400 shares from Fatima Al-Sabah to Omar Haddad',
            'particulars' => ['shares_transferred' => '400', 'consideration' => '1000000'],
        ]);

        $payload = $this->registry->recordingPayload($act);

        self::assertArrayNotHasKey('title', $payload);
        self::assertArrayNotHasKey('title_ar', $payload);
        self::assertArrayNotHasKey('particulars', $payload);
        self::assertStringNotContainsString(
            'Fatima',
            (string) json_encode($payload),
            'the approvals queue reads this payload and knows nothing of legal.view_sensitive_parties',
        );

        // What it does carry: the two keys the SQL trigger reads, plus the act id the trigger does
        // NOT read — the payload is the only place that asymmetry can be repaired.
        self::assertSame((int) $act->id, $payload['legal_governance_act_id']);
        self::assertSame((string) $act->content_digest, $payload['content_digest']);
        self::assertSame(GovernanceActKind::SHARE_TRANSFER, $payload['act_kind']);
    }

    #[Test]
    public function a_second_person_records_the_act_and_the_approval_is_spent(): void
    {
        $act = $this->draftOf();

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);

        $this->decide($approval);

        [$recorded, $problems] = $this->registry->record($act, $this->clerk, (int) $approval->id);

        self::assertSame([], $problems);
        self::assertNotNull($recorded);
        self::assertSame(LegalGovernanceAct::RECORDED, $recorded->record_state);
        self::assertSame((int) $approval->id, (int) $recorded->approval_id);
        self::assertNotNull($recorded->recorded_at);
        self::assertNotNull($approval->fresh()?->consumed_at);
    }

    /** One person cannot both ask and decide: `second_person` is the operation's own property. */
    #[Test]
    public function the_person_who_asked_cannot_be_the_person_who_decided(): void
    {
        $act = $this->draftOf();

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->clerk,
            (string) $approval->payload_digest,
        );

        self::assertNull($decided);
        self::assertNotSame([], $problems);
    }

    /**
     * An act whose body is not named cannot be recorded.
     *
     * `recorded_names_its_decider` is a CHECK that fires on the UPDATE, so without this the owner
     * meets a `check_violation` at the end of the sequence rather than a sentence at the start.
     */
    #[Test]
    public function an_act_with_no_deciding_body_cannot_be_recorded(): void
    {
        $act = $this->draftOf(['decided_by_body' => null]);

        self::assertContains('missing:decided_by_body', $this->registry->recordProblemsWith($act));

        [$approval, $problems] = $this->registry->requestRecording($act, $this->clerk);

        self::assertNull($approval);
        self::assertContains('missing:decided_by_body', $problems);
    }

    /**
     * The hole the widened digest closes, run end to end.
     *
     * Draft, raise the approval, then move the decision date and the deciding body, then record.
     * Both triggers compare only the digest and the kind, so while `decided_on` sat outside the
     * digest this sequence recorded a different decision from the one the approver signed — in the
     * table whose whole purpose is that what was decided cannot be rewritten afterwards.
     */
    #[Test]
    public function a_decision_moved_after_the_approval_cannot_be_recorded_on_it(): void
    {
        $act = $this->draftOf();

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);
        $this->decide($approval);

        // Straight at the table, as a second route or a later session would: the registry's own
        // revision would have superseded the approval, which is the other half of the defence.
        LegalGovernanceAct::query()->withoutLegalEntityScope()->whereKey($act->id)->update([
            'decided_on' => '2025-03-04',
            'decided_by_body' => 'shareholders_extraordinary',
        ]);

        [$recorded, $problems] = $this->registry->record($act->fresh(), $this->clerk, (int) $approval->id);

        self::assertNull($recorded, 'a decision the approver never saw was recorded on their approval');
        self::assertContains('digest_does_not_match_the_content', $problems);
    }

    /**
     * And a frozen column the payload does not carry is caught by the digest alone.
     *
     * `decided_on` and `decided_by_body` are in the recording payload as well, so the test above
     * would also fail on `ApprovalDigest`'s own check — two defences, which is the point, but it
     * means that test does not isolate either. `title_ar` is in neither the payload nor, before this
     * work, the digest: it is frozen, it is the title an Arabic reader sees, and it was the one
     * column a reviewer could have changed after approval with nothing to stop them.
     */
    #[Test]
    public function an_arabic_title_changed_after_the_approval_cannot_be_recorded_on_it(): void
    {
        $act = $this->draftOf(['title_ar' => 'قرار من مجلس الإدارة']);

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);
        $this->decide($approval);

        // The payload does not mention `title_ar` at all, so nothing but the content digest can
        // notice this.
        self::assertArrayNotHasKey('title_ar', $this->registry->recordingPayload($act));

        LegalGovernanceAct::query()->withoutLegalEntityScope()->whereKey($act->id)->update([
            'title_ar' => 'قرار آخر تماماً',
        ]);

        [$recorded, $problems] = $this->registry->record($act->fresh(), $this->clerk, (int) $approval->id);

        self::assertNull($recorded, 'the Arabic title was rewritten after it was signed for');
        self::assertContains('digest_does_not_match_the_content', $problems);
    }

    // ── Taking it back ───────────────────────────────────────────────────────────────────

    /**
     * A recorded act needs a second person to be taken back, which the database does not ask.
     *
     * `premier_governance_act_approval_is_real` gates the recording and nothing gates the
     * withdrawal, so without the registry one person could remove what two people put on the
     * record. This is the strongest single argument for the class existing.
     */
    #[Test]
    public function withdrawing_a_recorded_act_without_an_approval_is_refused(): void
    {
        $act = $this->recorded();

        [$withdrawn, $problems] = $this->registry->withdraw(
            $act,
            'The board minute was transcribed from the wrong meeting.',
            $this->clerk,
        );

        self::assertNull($withdrawn);
        self::assertSame(['a_recorded_act_needs_an_approval_to_be_withdrawn'], $problems);
    }

    #[Test]
    public function a_withdrawal_reason_of_one_full_stop_is_refused(): void
    {
        $act = $this->recorded();

        [, $problems] = $this->registry->requestWithdrawal($act, '.', $this->clerk);

        self::assertContains('reason_is_too_short', $problems);
    }

    #[Test]
    public function a_second_person_withdraws_a_recorded_act_with_its_reason(): void
    {
        $act = $this->recorded();
        $reason = 'The board minute was transcribed from the wrong meeting.';

        [$approval] = $this->registry->requestWithdrawal($act, $reason, $this->clerk);
        self::assertNotNull($approval);
        self::assertSame(ApprovalOperation::GOVERNANCE_ACT_WITHDRAW, $approval->operation);

        $this->decide($approval);

        [$withdrawn, $problems] = $this->registry->withdraw($act, $reason, $this->clerk, (int) $approval->id);

        self::assertSame([], $problems);
        self::assertNotNull($withdrawn);
        self::assertSame(LegalGovernanceAct::WITHDRAWN, $withdrawn->record_state);
        self::assertSame($reason, $withdrawn->settled_reason);
        self::assertSame((int) $this->clerk->id, (int) $withdrawn->settled_by);
    }

    /** A draft is abandoned rather than withdrawn, and needs nobody's signature. */
    #[Test]
    public function a_draft_is_discarded_outright_and_its_request_goes_with_it(): void
    {
        $act = $this->draftOf();

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);

        [$discarded, $problems] = $this->registry->discardDraft($act, $this->clerk);

        self::assertSame([], $problems);
        self::assertTrue($discarded);
        self::assertSame(Approval::WITHDRAWN, $approval->fresh()?->status);
        self::assertNull(LegalGovernanceAct::query()->withoutLegalEntityScope()->find($act->id));
    }

    #[Test]
    public function a_recorded_act_cannot_be_discarded(): void
    {
        [$discarded, $problems] = $this->registry->discardDraft($this->recorded(), $this->clerk);

        self::assertFalse($discarded);
        self::assertSame(['not_drafted'], $problems);
    }

    // ── Correcting it ────────────────────────────────────────────────────────────────────

    /**
     * Supersession needs the replacement recorded and already naming its predecessor.
     *
     * `supersedes_act_id` is frozen once recorded, so the order cannot be any other way: draft the
     * replacement naming the old act, record it, then mark the old one superseded. A screen that
     * does not say so sends the owner round in a circle, which is why the registry names the
     * refusal rather than leaving it to a foreign key.
     */
    #[Test]
    public function a_successor_that_does_not_name_this_act_cannot_supersede_it(): void
    {
        $act = $this->recorded();
        $unrelated = $this->recorded(['title' => 'An unrelated resolution', 'minute_reference' => 'BM-2026-09']);

        [$superseded, $problems] = $this->registry->supersede(
            $act,
            $unrelated,
            'The first minute named the wrong share class.',
            $this->clerk,
        );

        self::assertNull($superseded);
        self::assertContains('the_successor_does_not_name_this_act', $problems);
    }

    #[Test]
    public function a_recorded_successor_naming_its_predecessor_supersedes_it(): void
    {
        $act = $this->recorded();
        $successor = $this->recorded([
            'title' => 'A resolution of the board, corrected',
            'minute_reference' => 'BM-2026-04',
            'supersedes_act_id' => $act->id,
        ]);

        $reason = 'The first minute named the wrong share class.';

        [$superseded, $problems] = $this->registry->supersede($act, $successor, $reason, $this->clerk);

        self::assertSame([], $problems);
        self::assertNotNull($superseded);
        self::assertSame(LegalGovernanceAct::SUPERSEDED, $superseded->record_state);
        self::assertSame((int) $successor->id, (int) $superseded->superseded_by_act_id);
        self::assertSame($reason, $superseded->settled_reason);
    }

    // ── The proof an authority acted ─────────────────────────────────────────────────────

    /**
     * Saying the world moved takes four facts about an outside party, not a flag.
     *
     * `registration_names_its_authority_and_reference` is the central constraint of the proof
     * table. The registry names each missing one rather than letting the insert fail with the
     * constraint's own name, because *which* of the four is missing is the only actionable part.
     */
    #[Test]
    public function a_registered_outcome_with_no_certificate_names_every_missing_fact(): void
    {
        $act = $this->recorded($this->incorporation());

        $problems = $this->registry->attestationProblemsWith($act, ['outcome' => 'registered']);

        foreach ([
            'missing:registered_on',
            'missing:external_party',
            'missing:authority_reference',
            'missing:instrument_kind',
            'missing:filed_on',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
    }

    /**
     * A registration that was never filed is not a registration.
     *
     * `filing_is_dated` and the registered outcome's own four conditions couple: a `registered`
     * proof needs BOTH dates. An imported history holding only the certificate is refused and told
     * which date is missing, rather than having one invented for it.
     */
    #[Test]
    public function a_certificate_with_no_filing_date_is_refused_rather_than_dated_for_us(): void
    {
        $act = $this->recorded($this->incorporation());

        $problems = $this->registry->attestationProblemsWith($act, [
            ...$this->certificate(),
            'filed_on' => null,
        ]);

        self::assertSame(['missing:filed_on'], $problems);
    }

    #[Test]
    public function a_person_cannot_write_a_proof_as_a_model_proposal(): void
    {
        $act = $this->recorded($this->incorporation());

        $problems = $this->registry->attestationProblemsWith($act, [
            ...$this->certificate(),
            'provenance' => 'ai_proposed',
        ]);

        self::assertContains('not_recordable_by_a_person:ai_proposed', $problems);
    }

    #[Test]
    public function a_proof_cannot_be_written_against_a_draft(): void
    {
        $draft = $this->draftOf($this->incorporation());

        self::assertContains(
            'act_is_not_recorded',
            $this->registry->attestationProblemsWith($draft, $this->certificate()),
        );
    }

    #[Test]
    public function a_second_person_transcribes_the_certificate(): void
    {
        $act = $this->recorded($this->incorporation());

        [$approval, $problems] = $this->registry->requestAttestation($act, $this->certificate(), $this->clerk);

        self::assertSame([], $problems);
        self::assertNotNull($approval);
        self::assertSame(ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST, $approval->operation);

        $this->decide($approval, qualification: 'company secretary');

        [$proof, $writeProblems] = $this->registry->attest(
            $act,
            $this->certificate(),
            $this->clerk,
            (int) $approval->id,
        );

        self::assertSame([], $writeProblems);
        self::assertNotNull($proof);
        self::assertSame('registered', $proof->outcome);
        self::assertSame('CR-2026-88421', $proof->authority_reference);
        self::assertTrue($proof->isStanding());
    }

    /**
     * Two standing certificates from one registrar for one act is a record nobody can read.
     *
     * No constraint can say this: "the same counterpart" is a name in a text column. A second one
     * has to name the row it replaces, which is what `supersedes_registration_id` is for.
     */
    #[Test]
    public function a_second_certificate_from_the_same_registrar_must_name_the_one_it_replaces(): void
    {
        $act = $this->recorded($this->incorporation());
        $first = $this->proofOn($act);

        $problems = $this->registry->attestationProblemsWith($act, [
            ...$this->certificate(),
            'authority_reference' => 'CR-2026-88422',
        ]);

        self::assertContains('another_proof_from_this_counterpart_stands', $problems);

        // Naming the one it replaces is accepted.
        self::assertNotContains(
            'another_proof_from_this_counterpart_stands',
            $this->registry->attestationProblemsWith($act, [
                ...$this->certificate(),
                'authority_reference' => 'CR-2026-88422',
                'supersedes_registration_id' => $first->id,
            ]),
        );
    }

    /**
     * Retracting a transcription costs what making it cost, and says what it leaves behind.
     *
     * `premier_entity_legal_existence_names_an_act` fires only on `planned → registered` and never
     * again, so withdrawing the last standing proof does not take `legal_entities.kind` back and
     * nothing recomputes it. That is reported and does not block: a false record has to be
     * correctable, and the honest answer is to let it through and then say so.
     */
    #[Test]
    public function withdrawing_the_last_proof_is_allowed_and_says_what_it_leaves_behind(): void
    {
        $act = $this->recorded($this->incorporation());
        $proof = $this->proofOn($act);

        // The entity reads as registered, which is the state the notice is about.
        $this->entity->forceFill(['kind' => LegalEntity::KIND_REGISTERED])->save();

        self::assertTrue($this->registry->isLastProofOfExistence($proof->fresh()));

        $reason = 'The certificate number was transcribed from the wrong filing.';

        [$approval] = $this->registry->requestProofWithdrawal($proof, $reason, $this->clerk);
        self::assertNotNull($approval);

        $this->decide($approval, qualification: 'company secretary');

        [$withdrawn, $problems, $notices] = $this->registry->withdrawProof(
            $proof,
            $reason,
            $this->clerk,
            (int) $approval->id,
        );

        self::assertSame([], $problems);
        self::assertNotNull($withdrawn);
        self::assertNotNull($withdrawn->withdrawn_at);
        self::assertSame(['this_is_the_last_proof_holding_the_entity_in_existence'], $notices);
    }

    #[Test]
    public function a_proof_cannot_be_withdrawn_twice(): void
    {
        $act = $this->recorded($this->incorporation());
        $proof = $this->proofOn($act);
        $reason = 'The certificate number was transcribed from the wrong filing.';

        [$approval] = $this->registry->requestProofWithdrawal($proof, $reason, $this->clerk);
        self::assertNotNull($approval);
        $this->decide($approval, qualification: 'company secretary');
        $this->registry->withdrawProof($proof, $reason, $this->clerk, (int) $approval->id);

        self::assertSame(
            ['already_withdrawn'],
            $this->registry->proofWithdrawalProblemsWith($proof->fresh(), $reason),
        );
    }

    // ── What the database would refuse, said first ───────────────────────────────────────

    /**
     * An entity with nothing behind it is told what is missing, in order.
     *
     * `premier_entity_legal_existence_names_an_act` raises a `check_violation` whose message says
     * nothing about governance. These are its own six conditions, each named, so the owner reads
     * *no incorporation act* rather than a constraint name.
     */
    #[Test]
    public function an_entity_with_no_incorporation_act_is_told_so_before_it_asks(): void
    {
        $readiness = $this->registry->existenceReadiness($this->entity);

        self::assertFalse($readiness['ready']);
        self::assertSame(['no_incorporation_act'], $readiness['problems']);
    }

    #[Test]
    public function a_draft_incorporation_act_is_not_enough_and_says_which_step_is_missing(): void
    {
        $this->draftOf($this->incorporation());

        $readiness = $this->registry->existenceReadiness($this->entity);

        self::assertFalse($readiness['ready']);
        self::assertContains('the_incorporation_act_is_still_a_draft', $readiness['problems']);
        self::assertContains('no_authority_has_registered_it', $readiness['problems']);
    }

    #[Test]
    public function a_recorded_act_with_a_standing_proof_is_ready(): void
    {
        $act = $this->recorded($this->incorporation());
        $proof = $this->proofOn($act);

        $readiness = $this->registry->existenceReadiness($this->entity);

        self::assertTrue($readiness['ready']);
        self::assertTrue($readiness['supported']);
        self::assertSame((int) $act->id, $readiness['act_id']);
        self::assertSame((int) $proof->id, $readiness['proof_id']);
        self::assertSame([], $readiness['problems']);
    }

    /**
     * A registered entity whose proof was withdrawn is the one case `supported` exists for.
     *
     * The trigger fires on `planned → registered` and never again, so `legal_entities.kind` still
     * reads `registered` and nothing recomputes it. This read is the only place that is ever said.
     */
    #[Test]
    public function an_entity_whose_proof_was_withdrawn_is_no_longer_supported(): void
    {
        $act = $this->recorded($this->incorporation());
        $proof = $this->proofOn($act);
        $this->entity->forceFill(['kind' => LegalEntity::KIND_REGISTERED])->save();

        $reason = 'The certificate number was transcribed from the wrong filing.';
        [$approval] = $this->registry->requestProofWithdrawal($proof, $reason, $this->clerk);
        self::assertNotNull($approval);
        $this->decide($approval, qualification: 'company secretary');
        $this->registry->withdrawProof($proof, $reason, $this->clerk, (int) $approval->id);

        $readiness = $this->registry->existenceReadiness($this->entity->fresh());

        self::assertFalse($readiness['supported'], 'the record still says registered with nothing behind it');
        self::assertContains('the_proof_was_withdrawn', $readiness['problems']);
    }

    /**
     * A lifecycle act about a different move does not authorise this one.
     *
     * The trigger matches `particulars->>'from_status'` and `particulars->>'to_status'` against the
     * actual move. An act that exists, is recorded and is about something else is the one failure
     * whose cause is invisible on a screen, which is why the read matches the same way.
     */
    #[Test]
    public function a_lifecycle_act_for_another_move_does_not_make_this_one_ready(): void
    {
        $this->recorded([
            'kind' => GovernanceActKind::LIFECYCLE_TRANSITION,
            'title' => 'Resolution to suspend operations',
            'particulars' => ['from_status' => 'active', 'to_status' => 'suspended'],
        ]);

        $readiness = $this->registry->lifecycleReadiness($this->entity, 'dissolved');

        self::assertFalse($readiness['ready']);
        self::assertSame(['no_lifecycle_act_for_this_move'], $readiness['problems']);
    }

    #[Test]
    public function a_change_of_standing_has_to_change_it(): void
    {
        $move = fn (string $from, string $to): array => $this->registry->draft($this->entity->id, [
            ...$this->resolution(), 'kind' => GovernanceActKind::LIFECYCLE_TRANSITION, 'minute_reference' => "{$from}-{$to}",
            'particulars' => ['from_status' => $from, 'to_status' => $to],
        ], $this->clerk)[1];

        self::assertSame(['it_already_stands_so:to_status'], $move('active', 'active'));
        self::assertSame([], $move('active', 'dormant'));
    }

    /** And a dissolution takes the registrar, not only the board. */
    #[Test]
    public function a_dissolution_needs_the_registrar_as_well_as_the_resolution(): void
    {
        /*
         * A second entity, born active.
         *
         * `premier_entity_lifecycle_follows_an_act` fires on any `status` UPDATE, so moving the
         * shared fixture from `draft` to `active` needs its own recorded act — the trigger doing
         * its job, and not what this test is about. An insert is not gated, which is the point: a
         * status is only governed once the record claims the company has one.
         */
        $active = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Premier Trading',
            'kind' => LegalEntity::KIND_PLANNED,
            'status' => 'active',
            'country_code' => 'AE',
        ]);

        $this->clerk->legalEntities()->attach($active->id);
        $this->decider->legalEntities()->attach($active->id);
        $this->asReader($this->clerk->fresh());

        $act = $this->recordedFor($active, [
            'kind' => GovernanceActKind::LIFECYCLE_TRANSITION,
            'title' => 'Resolution to dissolve the company',
            'particulars' => ['from_status' => 'active', 'to_status' => 'dissolved'],
        ]);

        $readiness = $this->registry->lifecycleReadiness($active->fresh(), 'dissolved');

        self::assertFalse($readiness['ready']);
        self::assertSame(
            ['a_dissolution_needs_the_registrar_and_not_only_the_board'],
            $readiness['problems'],
        );

        // With the registrar's own proof on the same act, it is ready.
        $this->proofOn($act);

        self::assertTrue($this->registry->lifecycleReadiness($active->fresh(), 'dissolved')['ready']);
    }

    // ── Fixtures ─────────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function resolution(): array
    {
        return [
            'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'title' => 'A resolution of the board',
            'particulars' => ['business' => 'To approve the annual accounts'],
            'decided_by_body' => 'board',
            'decision_mode' => 'meeting',
            'decided_on' => '2026-03-04',
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function draftOf(array $overrides = []): LegalGovernanceAct
    {
        [$act, $problems] = $this->registry->draft(
            $this->entity->id,
            [...$this->resolution(), ...$overrides],
            $this->clerk,
        );

        self::assertSame([], $problems, 'the fixture itself was refused: '.implode(', ', $problems));
        self::assertNotNull($act);

        return $act;
    }

    /** The same as {@see self::recorded()}, for an entity other than the shared fixture. */
    private function recordedFor(LegalEntity $entity, array $overrides = []): LegalGovernanceAct
    {
        [$act, $problems] = $this->registry->draft(
            $entity->id,
            [...$this->resolution(), ...$overrides],
            $this->clerk,
        );

        self::assertSame([], $problems, 'the fixture itself was refused: '.implode(', ', $problems));
        self::assertNotNull($act);

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);

        $this->decide($approval);

        [$recorded, $recordProblems] = $this->registry->record($act, $this->clerk, (int) $approval->id);

        self::assertSame([], $recordProblems, 'the recorded fixture was refused: '.implode(', ', $recordProblems));
        self::assertNotNull($recorded);

        return $recorded;
    }

    /**
     * A recorded act, through the real sequence.
     *
     * Deliberately not written straight at the table: a fixture that bypassed the approval would
     * also bypass the thing most of these tests are about.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function recorded(array $overrides = []): LegalGovernanceAct
    {
        $act = $this->draftOf($overrides);

        [$approval] = $this->registry->requestRecording($act, $this->clerk);
        self::assertNotNull($approval);

        $this->decide($approval);

        [$recorded, $problems] = $this->registry->record($act, $this->clerk, (int) $approval->id);

        self::assertSame([], $problems, 'the recorded fixture was refused: '.implode(', ', $problems));
        self::assertNotNull($recorded);

        return $recorded;
    }

    /**
     * The second person decides, on the digest they were shown.
     *
     * `$seenDigest` is a parameter and not read from the row for §4's reason: reading it from the
     * row would compare the payload with itself, and the whole point is that a payload changed
     * since the decider read it invalidates their decision.
     */
    private function decide(Approval $approval, ?string $qualification = null): Approval
    {
        $this->asReader($this->decider);

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->decider,
            (string) $approval->payload_digest,
            null,
            $qualification,
        );

        self::assertSame([], $problems, 'the decision itself was refused: '.implode(', ', $problems));
        self::assertNotNull($decided);

        // Back to the clerk: the registry's writes are the clerk's, and the scope has to be theirs.
        $this->asReader($this->clerk);

        return $decided;
    }

    /**
     * Act as this reader, and resolve the legal-entity scope for them.
     *
     * `LegalEntityScope` reads the container's `LegalEntityContext`, which an HTTP request's
     * middleware resolves and a direct call does not. The sibling registry tests do the same; the
     * alternative is a registry that drops the scope, which is what this one deliberately does not.
     */
    private function asReader(User $user): void
    {
        $this->actingAs($user);
        app(LegalEntityContext::class)->resolve($user->fresh());
    }

    /**
     * The act a company's existence hangs on, with the two particulars its kind requires.
     *
     * @return array<string, mixed>
     */
    private function incorporation(): array
    {
        return [
            'kind' => GovernanceActKind::INCORPORATION,
            'title' => 'Incorporation of Premier Holding',
            'particulars' => ['jurisdiction' => 'Dubai', 'entity_form' => 'LLC'],
        ];
    }

    /**
     * A registrar's certificate, as the four conditions on `registered` require it.
     *
     * @return array<string, mixed>
     */
    private function certificate(): array
    {
        return [
            'outcome' => 'registered',
            'external_party' => 'Department of Economic Development',
            'requirement' => 'required',
            'filed_on' => '2026-03-10',
            'registered_on' => '2026-03-18',
            'authority_reference' => 'CR-2026-88421',
            'instrument_kind' => 'certificate',
            'provenance' => 'asserted',
        ];
    }

    /** A standing proof on this act, through the real sequence. */
    private function proofOn(LegalGovernanceAct $act): LegalGovernanceActRegistration
    {
        [$approval, $problems] = $this->registry->requestAttestation($act, $this->certificate(), $this->clerk);

        self::assertSame([], $problems, 'the proof fixture was refused: '.implode(', ', $problems));
        self::assertNotNull($approval);

        $this->decide($approval, qualification: 'company secretary');

        [$proof, $writeProblems] = $this->registry->attest(
            $act,
            $this->certificate(),
            $this->clerk,
            (int) $approval->id,
        );

        self::assertSame([], $writeProblems, 'the proof fixture was refused: '.implode(', ', $writeProblems));
        self::assertNotNull($proof);

        return $proof;
    }

    /** @param list<string> $permissions */
    private function reader(array $permissions, bool $grant = true): User
    {
        $user = $this->userWith($permissions);

        if ($grant) {
            $user->legalEntities()->attach($this->entity->id);
        }

        return $user->fresh();
    }
}
