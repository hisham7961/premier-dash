<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Documents\Correspondence\ReplyDrafts;
use App\Domain\Legal\Documents\Correspondence\StatementSupport;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\Approval;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceEvent;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §23's lifecycle, and the four things that must never be assertable by clicking.
 *
 * An undeclared move. An external status with no receipt. A send with no approval. A send against
 * an approval of a draft that has since changed. Each case below is one of those, written so that
 * it fails if the gate is removed rather than merely passing while it is there.
 */
final class CorrespondenceThreadTest extends TestCase
{
    use RefreshDatabase;

    private ?LegalEntity $entityRow = null;

    private ?LegalEntity $otherEntityRow = null;

    /** @var array<string, User> */
    private array $users = [];

    #[Test]
    public function an_incoming_notice_opens_as_received_and_needs_proof_that_it_arrived(): void
    {
        /*
         * R23.15 applies to the arrival as much as to the reply. "We received a penalty notice" is
         * a claim about an authority, and the envelope, the courier slip or the portal reference is
         * what backs it. Without one there is a letter and no account of where it came from.
         */
        [$nothing, $problems] = $this->threads()->open($this->notice(), $this->clerk());

        self::assertNull($nothing);
        self::assertContains('required:proof', $problems);

        [$thread, $none] = $this->threads()->open($this->notice($this->proof()), $this->clerk());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalCorrespondence::class, $thread);
        self::assertSame(CorrespondenceVocabulary::RECEIVED, (string) $thread->state);

        $opening = $thread->events()->first();

        self::assertInstanceOf(LegalCorrespondenceEvent::class, $opening);
        self::assertNull($opening->from_state, 'the opening event came from nowhere');
        self::assertTrue($opening->hasProof());
    }

    #[Test]
    public function an_outgoing_draft_opens_asserting_nothing_about_anybody(): void
    {
        [$thread, $problems] = $this->threads()->open($this->reply(), $this->clerk());

        self::assertSame([], $problems, 'a draft needs no proof: it claims nothing');
        self::assertInstanceOf(LegalCorrespondence::class, $thread);
        self::assertSame(CorrespondenceVocabulary::INTERNAL_DRAFT, (string) $thread->state);
    }

    #[Test]
    public function three_undeclared_moves_are_refused_by_name(): void
    {
        /*
         * R23.14. The third is the one that matters most: there is no edge from `approved` back to
         * `internal_draft`, and that absence is what makes the approval binding enforceable at all.
         * A draft that can be re-opened after approval is a draft whose approval means nothing.
         */
        [$draft] = $this->threads()->open($this->reply(), $this->clerk());

        self::assertInstanceOf(LegalCorrespondence::class, $draft);

        $refusals = [];

        foreach ([
            CorrespondenceVocabulary::SENT,
            CorrespondenceVocabulary::ACCEPTED,
            CorrespondenceVocabulary::CLOSED,
        ] as $to) {
            [$row, $problems] = $this->threads()->move($draft->fresh(), $to, $this->clerk(), $this->proof());

            self::assertNull($row, 'internal_draft -> '.$to.' was allowed');
            $refusals[] = $problems[0];
        }

        self::assertSame([
            'illegal_transition:internal_draft->sent',
            'illegal_transition:internal_draft->accepted',
            'illegal_transition:internal_draft->closed',
        ], $refusals);

        // And the one that would undo an approval does not exist either.
        [$approved] = $this->approvedDraft();
        [$reopened, $reopenProblems] = $this->threads()->move(
            $approved->fresh(),
            CorrespondenceVocabulary::INTERNAL_DRAFT,
            $this->clerk(),
        );

        self::assertNull($reopened);
        self::assertSame(['illegal_transition:approved->internal_draft'], $reopenProblems);
    }

    #[Test]
    public function a_letter_makes_every_declared_move_and_no_other(): void
    {
        // Written out here rather than read from the vocabulary, so that a move added there fails.
        $declared = [
            CorrespondenceVocabulary::INTERNAL_DRAFT => [CorrespondenceVocabulary::APPROVED, CorrespondenceVocabulary::WITHDRAWN],
            CorrespondenceVocabulary::APPROVED => [CorrespondenceVocabulary::SENT, CorrespondenceVocabulary::WITHDRAWN],
            CorrespondenceVocabulary::SENT => [
                CorrespondenceVocabulary::RECEIVED, CorrespondenceVocabulary::REJECTED,
                CorrespondenceVocabulary::ACCEPTED, CorrespondenceVocabulary::CLOSED,
            ],
            CorrespondenceVocabulary::RECEIVED => [
                CorrespondenceVocabulary::REJECTED, CorrespondenceVocabulary::ACCEPTED, CorrespondenceVocabulary::CLOSED,
            ],
            CorrespondenceVocabulary::REJECTED => [CorrespondenceVocabulary::CLOSED],
            CorrespondenceVocabulary::ACCEPTED => [CorrespondenceVocabulary::CLOSED],
            CorrespondenceVocabulary::CLOSED => [],
            CorrespondenceVocabulary::WITHDRAWN => [],
        ];

        self::assertEqualsCanonicalizing(CorrespondenceVocabulary::STATES, array_keys($declared));

        foreach ($declared as $from => $allowed) {
            [$still] = $this->letterThatIs($from);

            foreach (array_diff(array_keys($declared), $allowed) as $to) {
                [$row, $problems] = $this->threads()->move($still->fresh(), $to, $this->clerk(), $this->proof());

                self::assertNull($row, $from.' -> '.$to.' was allowed');
                self::assertSame(['illegal_transition:'.$from.'->'.$to], $problems);
            }

            self::assertSame($from, (string) $still->fresh()->state, 'a refused move leaves it where it was');

            foreach ($allowed as $to) {
                // The gate makes this one when somebody approves, and the helper goes through the gate.
                if ($to === CorrespondenceVocabulary::APPROVED) {
                    $this->approvedDraft();

                    continue;
                }

                [$letter, $approval] = $this->letterThatIs($from);
                [$moved, $problems] = $this->threads()->move(
                    $letter->fresh(), $to, $this->clerk(), $this->proof(),
                    $to === CorrespondenceVocabulary::SENT ? $approval : null,
                );

                self::assertSame([], $problems, $from.' -> '.$to);
                self::assertSame($to, (string) $moved?->state);
                self::assertSame(['from_state' => $from, 'to_state' => $to], $moved->events()->get()->last()?->only(['from_state', 'to_state']));
            }
        }
    }

    #[Test]
    public function a_terminal_state_is_terminal(): void
    {
        [$thread] = $this->threads()->open($this->notice($this->proof()), $this->clerk());
        [$closed] = $this->threads()->move($thread, CorrespondenceVocabulary::CLOSED, $this->clerk());

        self::assertInstanceOf(LegalCorrespondence::class, $closed);

        foreach (CorrespondenceVocabulary::STATES as $to) {
            [$row] = $this->threads()->move($closed->fresh(), $to, $this->clerk(), $this->proof());

            self::assertNull($row, 'closed -> '.$to.' was allowed');
        }
    }

    #[Test]
    public function an_external_status_cannot_be_asserted_without_a_receipt(): void
    {
        // R23.15 and the owner's own bullet. `sent` already needs an approval, so `received` is the
        // cleaner test of the proof gate on its own.
        [$sent] = $this->sentThread();

        [$nothing, $problems] = $this->threads()->move($sent->fresh(), CorrespondenceVocabulary::RECEIVED, $this->clerk());

        self::assertNull($nothing);
        self::assertSame(['required:proof'], $problems);

        [$received, $none] = $this->threads()->move(
            $sent->fresh(),
            CorrespondenceVocabulary::RECEIVED,
            $this->clerk(),
            ['proof_reference' => 'MOF/REC/5521', 'proof_party' => 'Receiving counter 3', 'proof_received_on' => '2027-02-02'],
        );

        self::assertSame([], $none);
        self::assertInstanceOf(LegalCorrespondence::class, $received);
        self::assertSame(CorrespondenceVocabulary::RECEIVED, (string) $received->state);
    }

    #[Test]
    public function a_partial_receipt_is_not_a_receipt(): void
    {
        // A reference with no receiving party and no date is a string somebody typed. All three or
        // a stored document; the schema says the same thing from underneath.
        [$sent] = $this->sentThread();

        [$row, $problems] = $this->threads()->move(
            $sent->fresh(),
            CorrespondenceVocabulary::RECEIVED,
            $this->clerk(),
            ['proof_reference' => 'MOF/REC/5521'],
        );

        self::assertNull($row);
        self::assertSame(['required:proof'], $problems);
    }

    #[Test]
    public function the_database_refuses_an_external_claim_with_nothing_behind_it(): void
    {
        /*
         * The service gate and the schema gate are both here deliberately. A direct insert — a
         * seeder, a console command, a future importer — would otherwise be able to record that an
         * authority accepted a filing it never saw.
         */
        [$thread] = $this->threads()->open($this->notice($this->proof()), $this->clerk());

        $this->expectExceptionMessageMatches('/legal_correspondence_events_external_states_carry_proof/');

        DB::table('legal_correspondence_events')->insert([
            'legal_correspondence_id' => $thread->id,
            'legal_entity_id' => $thread->legal_entity_id,
            'from_state' => CorrespondenceVocabulary::SENT,
            'to_state' => CorrespondenceVocabulary::ACCEPTED,
            'acted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function a_receipt_belonging_to_another_legal_person_is_not_a_receipt(): void
    {
        // The isolation case. Without the entity comparison a clerk holding both entities could
        // prove one company's filing with another company's receipt, and the document would then
        // appear on both trails.
        [$sent] = $this->sentThread();

        /** @var LegalDocument $theirs */
        $theirs = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->otherEntity()->id,
            'classification' => DocumentCategory::GOVERNMENT_CORRESPONDENCE,
            'title' => 'Somebody else\'s receipt',
            'title_ar' => 'إيصال شخص آخر',
        ]);

        [$row, $problems] = $this->threads()->move(
            $sent->fresh(),
            CorrespondenceVocabulary::RECEIVED,
            $this->clerk(),
            ['proof_document_id' => (int) $theirs->id],
        );

        self::assertNull($row);
        self::assertSame(['unknown:proof_document'], $problems);
    }

    #[Test]
    public function a_send_with_no_approval_is_refused(): void
    {
        // The owner's one hard prohibition: 'عدم إرسال الردود الرسمية دون اعتماد'.
        [$approved] = $this->approvedDraft();

        [$row, $problems] = $this->threads()->move(
            $approved->fresh(),
            CorrespondenceVocabulary::SENT,
            $this->clerk(),
            $this->proof(),
        );

        self::assertNull($row);
        self::assertSame(['required:approval'], $problems);
        self::assertSame(CorrespondenceVocabulary::APPROVED, (string) $approved->fresh()->state);
    }

    #[Test]
    public function editing_the_draft_after_approval_invalidates_the_approval(): void
    {
        /*
         * R23.16's second half, and the reason the binding is a digest rather than a flag. The
         * approver approved a reply saying one thing; the clerk then changed what it says. Nothing
         * had to remember to clear anything — the payload hashes differently, and `consume()`
         * refuses.
         */
        [$thread, $approvalId] = $this->approvedDraft();

        $thread->forceFill([
            'requested_action' => 'Produce the 2026 audited statements and the shareholder register.',
        ])->save();

        [$row, $problems] = $this->threads()->move(
            $thread->fresh(),
            CorrespondenceVocabulary::SENT,
            $this->clerk(),
            $this->proof(),
            $approvalId,
        );

        self::assertNull($row);
        self::assertSame(['approval:digest_mismatch'], $problems);
        self::assertSame(
            CorrespondenceVocabulary::APPROVED,
            (string) $thread->fresh()->state,
            'the thread did not move',
        );
        self::assertNull(Approval::query()->withoutGlobalScopes()->findOrFail($approvalId)->consumed_at);
    }

    #[Test]
    public function an_unedited_draft_sends_once_and_the_approval_cannot_be_spent_twice(): void
    {
        /*
         * The happy path and the replay in one case, because the replay is the half that is easy
         * to leave open. `legal.correspondence.send` is single use, so the claim is a conditional
         * UPDATE and a second attempt finds nothing to claim.
         */
        [$thread, $approvalId] = $this->approvedDraft();

        [$sent, $problems] = $this->threads()->move(
            $thread->fresh(),
            CorrespondenceVocabulary::SENT,
            $this->clerk(),
            $this->proof(),
            $approvalId,
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalCorrespondence::class, $sent);
        self::assertSame(CorrespondenceVocabulary::SENT, (string) $sent->state);

        $move = $sent->events()->where('to_state', CorrespondenceVocabulary::SENT)->first();

        self::assertInstanceOf(LegalCorrespondenceEvent::class, $move);
        self::assertSame($approvalId, (int) $move->approval_id, 'the trail names the decision that authorised it');
        self::assertTrue($move->hasProof());

        self::assertNotNull(Approval::query()->withoutGlobalScopes()->findOrFail($approvalId)->consumed_at);
    }

    #[Test]
    public function an_approval_cannot_be_spent_on_a_move_it_did_not_authorise(): void
    {
        // Spending a send approval on a close would make the trail say something untrue about what
        // was authorised.
        [$sent] = $this->sentThread();

        [$row, $problems] = $this->threads()->move(
            $sent->fresh(),
            CorrespondenceVocabulary::CLOSED,
            $this->clerk(),
            [],
            999_999,
        );

        self::assertNull($row);
        self::assertSame(['not_applicable:approval'], $problems);
    }

    #[Test]
    public function a_clerk_cannot_approve_their_own_reply_without_the_approval_grant(): void
    {
        // §4's separation. Preparing a reply is `legal.manage_documents`; letting it go out is
        // `legal.approve_actions`, and holding the first does not imply the second.
        [$draft] = $this->threads()->open($this->reply(), $this->clerk());
        $this->write($draft);
        [$approval] = $this->threads()->requestSendApproval($draft, $this->clerk());

        self::assertInstanceOf(Approval::class, $approval);

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->clerk(),
            (string) $approval->payload_digest,
        );

        self::assertNull($decided);
        self::assertContains('not_permitted', $problems);
    }

    #[Test]
    public function a_letter_that_states_no_deadline_is_unknown_and_not_a_blank(): void
    {
        /*
         * §35: "Unknown is not compliant, missing is not zero." `unknown` means the letter states
         * no deadline; `not_read` means nobody has looked. A platform that merged them would show
         * an owner "no deadline" for a letter nobody opened. Neither may drive anything.
         */
        [$unknown] = $this->threads()->open(
            $this->notice($this->proof(), ['response_due_state' => CorrespondenceVocabulary::DEADLINE_UNKNOWN]),
            $this->clerk(),
        );

        self::assertInstanceOf(LegalCorrespondence::class, $unknown);
        self::assertSame(CorrespondenceVocabulary::DEADLINE_UNKNOWN, (string) $unknown->response_due_state);
        self::assertNull($unknown->response_due_at);
        self::assertFalse($unknown->deadlineIsActionable());

        [$notRead] = $this->threads()->open($this->notice($this->proof()), $this->clerk());

        self::assertSame(CorrespondenceVocabulary::DEADLINE_NOT_READ, (string) $notRead->response_due_state);
        self::assertFalse($notRead->deadlineIsActionable());
        self::assertNotSame((string) $unknown->response_due_state, (string) $notRead->response_due_state);
    }

    #[Test]
    public function a_date_cannot_be_recorded_beside_a_state_that_says_there_is_none(): void
    {
        // Both directions, in the service and again in the schema. A date beside `unknown` would
        // make "the letter states no deadline" carry one.
        [$row, $problems] = $this->threads()->open(
            $this->notice($this->proof(), [
                'response_due_state' => CorrespondenceVocabulary::DEADLINE_UNKNOWN,
                'response_due_at' => '2027-02-20T00:00:00+03:00',
                'response_due_zone' => 'Asia/Kuwait',
            ]),
            $this->clerk(),
        );

        self::assertNull($row);
        self::assertContains('mismatch:response_due_at', $problems);

        [$alsoNothing, $alsoProblems] = $this->threads()->open(
            $this->notice($this->proof(), ['response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED]),
            $this->clerk(),
        );

        self::assertNull($alsoNothing);
        self::assertContains('mismatch:response_due_at', $alsoProblems);
    }

    #[Test]
    public function a_dated_deadline_must_name_the_place_the_date_is_in(): void
    {
        // Kuwait is an hour behind the UAE, so the same date ends at two different moments and a
        // deadline that does not say where it is can be missed by an hour.
        [$row, $problems] = $this->threads()->open(
            $this->notice($this->proof(), [
                'response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED,
                'response_due_at' => '2027-02-20T00:00:00+03:00',
            ]),
            $this->clerk(),
        );

        self::assertNull($row);
        self::assertContains('required:response_due_zone', $problems);
    }

    #[Test]
    public function an_unreviewed_deadline_does_not_make_a_notice_urgent(): void
    {
        /*
         * R23.8's prohibition at the one place it would reach the owner: an unreviewed extracted
         * date driving a `critical` chip in the inbox. The grade is computed from the other two
         * inputs and the stored reason says, in both languages, that there is no reviewed deadline.
         */
        [$thread] = $this->threads()->open(
            $this->notice($this->proof(), [
                'classification' => CorrespondenceVocabulary::PENALTY_NOTICE,
                'response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED,
                'response_due_at' => CarbonImmutable::now()->addDay()->toIso8601String(),
                'response_due_zone' => 'Asia/Kuwait',
                'response_due_citation' => 'page 2, paragraph 4',
                'response_due_confidence' => '0.6600',
            ]),
            $this->clerk(),
        );

        [$graded] = $this->threads()->grade($thread, $this->clerk());

        self::assertInstanceOf(LegalCorrespondence::class, $graded);
        /*
         * `high`, not `medium`. An unconfirmed deadline weighs the same as a distant one: the first
         * version of the grader scored it at zero, which made this penalty notice grade *lower*
         * than the same notice with six months to run. The assertion is here in those terms because
         * that inversion is the bug, not the band.
         */
        self::assertSame(CorrespondenceVocabulary::HIGH, (string) $graded->severity, 'the letter is grave; the clock is not counted');
        self::assertFalse($graded->severity_inputs['deadline_reviewed']);
        self::assertNull($graded->severity_inputs['days_to_deadline']);
        self::assertStringContainsString('no reviewed response deadline', (string) $graded->severity_reason);
        self::assertNotSame('', trim((string) $graded->severity_reason_ar));

        // Once a person confirms the date, the same letter grades higher — and the reason says why.
        [$reviewed] = $this->threads()->reviewExtraction($graded, 'response_due_at', $this->clerk());
        [$regraded] = $this->threads()->grade($reviewed, $this->clerk());

        self::assertSame(CorrespondenceVocabulary::CRITICAL, (string) $regraded->severity);
        self::assertTrue($regraded->severity_inputs['deadline_reviewed']);
        self::assertSame(1, $regraded->severity_inputs['days_to_deadline']);
    }

    #[Test]
    public function two_notices_with_the_same_inputs_grade_identically(): void
    {
        // R23.10's acceptance. Arithmetic over declared weights rather than an opinion, so the
        // grade is reproducible and a change in it can be read against a change in an input.
        $made = [];

        foreach ([0, 1] as $ignored) {
            [$thread] = $this->threads()->open(
                $this->notice($this->proof(), ['classification' => CorrespondenceVocabulary::INSPECTION_NOTICE]),
                $this->clerk(),
            );
            [$graded] = $this->threads()->grade($thread, $this->clerk(), CarbonImmutable::parse('2027-02-01'));
            $made[] = $graded;
        }

        self::assertSame((string) $made[0]->severity, (string) $made[1]->severity);
        self::assertSame($made[0]->severity_inputs, $made[1]->severity_inputs);
        self::assertSame((string) $made[0]->severity_reason, (string) $made[1]->severity_reason);
    }

    #[Test]
    public function an_approval_notice_is_not_graded_as_a_threat(): void
    {
        // The authority saying yes is not a risk, however little time is left. A grader that only
        // scaled urgency would make a granted licence read as critical the day before it issues.
        [$thread] = $this->threads()->open(
            $this->notice($this->proof(), [
                'classification' => CorrespondenceVocabulary::APPROVAL_NOTICE,
                'response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED,
                'response_due_at' => CarbonImmutable::now()->addDay()->toIso8601String(),
                'response_due_zone' => 'Asia/Kuwait',
            ]),
            $this->clerk(),
        );

        $this->threads()->reviewExtraction($thread, 'response_due_at', $this->clerk());
        [$graded] = $this->threads()->grade($thread->fresh(), $this->clerk());

        self::assertSame(CorrespondenceVocabulary::NONE, (string) $graded->severity);
    }

    #[Test]
    public function reviewing_a_field_nobody_filled_in_is_refused(): void
    {
        // Reviewing an absent value would attribute a confirmation to a person who confirmed
        // nothing, which is worse than leaving it unreviewed.
        [$thread] = $this->threads()->open($this->notice($this->proof()), $this->clerk());

        [$row, $problems] = $this->threads()->reviewExtraction($thread, 'requested_action', $this->clerk());

        self::assertNull($row);
        self::assertSame(['nothing_to_review'], $problems);
        self::assertFalse($thread->fresh()->demandIsActionable());
    }

    #[Test]
    public function a_reviewer_looking_at_a_stale_screen_is_refused(): void
    {
        [$thread] = $this->threads()->open(
            $this->notice($this->proof(), ['requested_action' => 'Produce the 2026 audited statements.']),
            $this->clerk(),
        );

        [$row, $problems] = $this->threads()->reviewExtraction(
            $thread,
            'requested_action',
            $this->clerk(),
            'Produce the 2025 audited statements.',
        );

        self::assertNull($row);
        self::assertSame(['stale:requested_action'], $problems);

        [$reviewed, $none] = $this->threads()->reviewExtraction(
            $thread,
            'requested_action',
            $this->clerk(),
            'Produce the 2026 audited statements.',
        );

        self::assertSame([], $none);
        self::assertTrue($reviewed->demandIsActionable());
    }

    #[Test]
    public function the_payload_an_approver_sees_names_everything_a_sender_could_change(): void
    {
        /*
         * The digest is only as good as what goes into it. Each field is changed in turn and the
         * digest must move; `updated_at` is deliberately absent, so a severity re-grade — which is
         * not an edit to what is being sent — does not invalidate a standing approval.
         */
        [$thread] = $this->threads()->open($this->reply(), $this->clerk());

        $before = ApprovalDigest::of($this->threads()->payloadFor($thread));

        foreach ([
            'subject' => 'A different subject',
            'requested_action' => 'Something else entirely',
            'authority_reference' => 'MOF/2027/9999',
        ] as $field => $value) {
            $thread->forceFill([$field => $value])->save();

            self::assertNotSame(
                $before,
                ApprovalDigest::of($this->threads()->payloadFor($thread->fresh())),
                'changing '.$field.' left the digest alone',
            );

            $before = ApprovalDigest::of($this->threads()->payloadFor($thread->fresh()));
        }

        $this->threads()->grade($thread->fresh(), $this->clerk());

        self::assertSame(
            $before,
            ApprovalDigest::of($this->threads()->payloadFor($thread->fresh())),
            'a severity re-grade is not an edit to what is being sent',
        );
    }

    /* ── fixtures ─────────────────────────────────────────────────────────────────────────── */

    private function threads(): CorrespondenceThread
    {
        return app(CorrespondenceThread::class);
    }

    /** Something to approve: a reply with no words in it is not one. */
    private function write(LegalCorrespondence $draft, string $text = 'The 2026 statements are enclosed.'): void
    {
        [$saved, $problems] = app(ReplyDrafts::class)->save(
            $draft,
            [['kind' => StatementSupport::WORDING, 'text' => $text, 'text_ar' => 'مرفق القوائم المالية لعام 2026.']],
            (int) ($draft->latestDraft()->first()?->version ?? 0),
            $this->clerk(),
        );

        self::assertSame([], $problems);
        self::assertNotNull($saved);
    }

    /** @return array{0: LegalCorrespondence, 1: int} an approved draft and its approval id */
    private function approvedDraft(): array
    {
        [$draft] = $this->threads()->open(
            $this->reply(['requested_action' => 'Produce the 2026 audited statements.']),
            $this->clerk(),
        );
        $this->write($draft);

        [$approval] = $this->threads()->requestSendApproval($draft, $this->clerk());

        self::assertInstanceOf(Approval::class, $approval);

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->approver(),
            (string) $approval->payload_digest,
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $decided);

        // Approving the letter is what makes it an approved letter. Nobody says so a second time.
        $moved = $draft->fresh();
        self::assertSame(CorrespondenceVocabulary::APPROVED, (string) $moved->state);

        return [$moved, (int) $approval->id];
    }

    /** @return array{0: LegalCorrespondence, 1: int|null} a letter in that state, and the approval it holds */
    private function letterThatIs(string $state): array
    {
        [$letter, $approval] = match ($state) {
            CorrespondenceVocabulary::APPROVED => $this->approvedDraft(),
            CorrespondenceVocabulary::SENT => $this->sentThread(),
            CorrespondenceVocabulary::INTERNAL_DRAFT, CorrespondenceVocabulary::WITHDRAWN => [
                $this->threads()->open($this->reply(), $this->clerk())[0], null,
            ],
            default => [$this->threads()->open($this->notice($this->proof()), $this->clerk())[0], null],
        };

        if ((string) $letter->state !== $state) {
            [$letter, $problems] = $this->threads()->move($letter, $state, $this->clerk(), $this->proof());
            self::assertSame([], $problems);
        }

        self::assertSame($state, (string) $letter?->state);

        return [$letter, $approval];
    }

    /** @return array{0: LegalCorrespondence, 1: int} */
    private function sentThread(): array
    {
        [$thread, $approvalId] = $this->approvedDraft();

        [$sent] = $this->threads()->move(
            $thread->fresh(),
            CorrespondenceVocabulary::SENT,
            $this->clerk(),
            $this->proof(),
            $approvalId,
        );

        self::assertInstanceOf(LegalCorrespondence::class, $sent);

        return [$sent, $approvalId];
    }

    /** @return array<string, mixed> */
    private function proof(): array
    {
        return [
            'proof_reference' => 'MOF/IN/2027/0041',
            'proof_party' => 'Ministry mail room',
            'proof_received_on' => '2027-01-15',
        ];
    }

    /**
     * @param  array<string, mixed>  $proof
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function notice(array $proof = [], array $overrides = []): array
    {
        return [
            'legal_entity_id' => (int) $this->entity()->id,
            'direction' => CorrespondenceVocabulary::INCOMING,
            'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST,
            'subject' => 'Request for the 2026 audited statements',
            'subject_ar' => 'طلب القوائم المالية المدققة لعام ٢٠٢٦',
            'received_on' => '2027-01-15',
            ...$proof,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function reply(array $overrides = []): array
    {
        return [
            'legal_entity_id' => (int) $this->entity()->id,
            'direction' => CorrespondenceVocabulary::OUTGOING,
            'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST,
            'subject' => 'Reply: 2026 audited statements',
            'subject_ar' => 'رد: القوائم المالية المدققة لعام ٢٠٢٦',
            'issued_on' => '2027-01-20',
            ...$overrides,
        ];
    }

    private function clerk(): User
    {
        return $this->userFor('clerk', [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS]);
    }

    private function approver(): User
    {
        return $this->userFor('approver', [Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]);
    }

    /** @param list<string> $permissions */
    private function userFor(string $key, array $permissions): User
    {
        if (isset($this->users[$key])) {
            return $this->users[$key];
        }

        $this->seedPermissions();

        $user = $this->userWith($permissions);

        UserLegalEntityAccess::query()->create([
            'user_id' => $user->id,
            'legal_entity_id' => $this->entity()->id,
        ]);

        app(LegalEntityContext::class)->resolve($user->fresh());

        return $this->users[$key] = $user;
    }

    private function entity(): LegalEntity
    {
        if ($this->entityRow !== null) {
            return $this->entityRow;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
            'functional_currency' => 'KWD',
        ]);

        return $this->entityRow = $entity;
    }

    private function otherEntity(): LegalEntity
    {
        if ($this->otherEntityRow !== null) {
            return $this->otherEntityRow;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Someone Else Holdings',
            'name_ar' => 'شركة أخرى',
            'country_code' => 'AE',
            'status' => 'active',
        ]);

        return $this->otherEntityRow = $entity;
    }
}
