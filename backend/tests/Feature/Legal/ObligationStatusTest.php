<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Status\EvaluationReplay;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Domain\Legal\Status\EvidenceStanding;
use App\Domain\Legal\Status\ObligationJudge;
use App\Domain\Legal\Status\RuleStanding;
use App\Domain\Legal\Status\StatusBasis;
use App\Domain\Legal\Status\StatusJudgement;
use App\Domain\Legal\Status\StatusOverrides;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\CountryPackVersion;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalRuleHarness;
use Tests\TestCase;

/**
 * What a compliance status rests on, when it stops resting on it, and whether the same answer can be
 * reached again from what was kept.
 */
class ObligationStatusTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;

    // ── the judgement itself ────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $basis */
    private static function basis(array $basis = []): StatusBasis
    {
        return StatusBasis::fromArray([
            'applicability' => 'yes',
            'rule' => RuleStanding::IN_FORCE,
            'today' => '2027-03-10',
            'due_on' => '2027-06-30',
            'evidence' => [],
            'indication' => null,
            'near_days' => 14,
            ...$basis,
        ]);
    }

    /** @return array<string, mixed> */
    private static function proof(
        string $standing = EvidenceStanding::STANDS,
        string $shows = LegalObligationEvidence::FULFILMENT,
        string $on = '2027-03-01',
        int $id = 1,
    ): array {
        return ['id' => $id, 'version' => 1, 'shows' => $shows, 'standing' => $standing, 'on' => $on];
    }

    #[Test]
    #[DataProvider('proofAndRule')]
    public function compliant_requires_both_accepted_evidence_and_an_approved_effective_rule(
        bool $accepted,
        string $rule,
        string $status,
        string $because,
    ): void {
        $judged = StatusJudgement::of(self::basis([
            'rule' => $rule,
            'evidence' => $accepted ? [self::proof()] : [],
        ]));

        self::assertSame($status, $judged->status);
        self::assertSame($because, $judged->because);

        $said = StatusJudgement::explain($because);
        self::assertStringNotContainsString('monitoring.', $said['en']);
        self::assertStringNotContainsString('monitoring.', $said['ar']);
    }

    /** @return iterable<string, array{0: bool, 1: string, 2: string, 3: string}> */
    public static function proofAndRule(): iterable
    {
        yield 'both' => [true, RuleStanding::IN_FORCE, LegalObligation::COMPLIANT, StatusJudgement::FULFILMENT_SHOWN];
        yield 'evidence only' => [true, RuleStanding::NOT_APPROVED, LegalObligation::UNDER_REVIEW, StatusJudgement::RULE_NOT_APPROVED];
        yield 'rule only' => [false, RuleStanding::IN_FORCE, LegalObligation::PENDING, StatusJudgement::NOTHING_YET];
        yield 'neither' => [false, RuleStanding::NOT_APPROVED, LegalObligation::UNDER_REVIEW, StatusJudgement::RULE_NOT_APPROVED];
        yield 'a rule outside its dates' => [true, RuleStanding::OUTSIDE_ITS_DATES, LegalObligation::UNDER_REVIEW, StatusJudgement::RULE_OUT_OF_DATE];
        yield 'a withdrawn rule' => [true, RuleStanding::WITHDRAWN, LegalObligation::UNDER_REVIEW, StatusJudgement::RULE_WITHDRAWN];
        yield 'recorded by hand' => [true, RuleStanding::STATED_BY_HAND, LegalObligation::COMPLIANT, StatusJudgement::FULFILMENT_SHOWN];
    }

    /** @param  array<string, mixed>  $basis */
    #[Test]
    #[DataProvider('risksAndBreaches')]
    public function a_possible_breach_is_at_risk_and_only_an_evidenced_failure_is_non_compliant(
        array $basis,
        string $status,
        string $because,
    ): void {
        $judged = StatusJudgement::of(self::basis($basis));

        self::assertSame($status, $judged->status);
        self::assertSame($because, $judged->because);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}> */
    public static function risksAndBreaches(): iterable
    {
        yield 'a deadline coming up' => [['due_on' => '2027-03-20'], LegalObligation::AT_RISK, StatusJudgement::DATE_NEAR];
        yield 'on the day itself' => [['due_on' => '2027-03-10'], LegalObligation::AT_RISK, StatusJudgement::DATE_NEAR];
        yield 'a missed deadline with nothing recorded' => [['due_on' => '2027-03-09'], LegalObligation::AT_RISK, StatusJudgement::DATE_PASSED];
        yield 'a threshold the forecast crosses' => [
            ['applicability' => 'no', 'indication' => LegalObligation::THRESHOLD_FORECAST],
            LegalObligation::AT_RISK, StatusJudgement::FORECAST,
        ];
        yield 'a missed deadline with accepted evidence of it' => [
            ['due_on' => '2027-03-09', 'evidence' => [self::proof(shows: LegalObligationEvidence::FAILURE)]],
            LegalObligation::NON_COMPLIANT, StatusJudgement::FAILURE_SHOWN,
        ];
        yield 'the same evidence, not accepted yet' => [
            ['due_on' => '2027-03-09', 'evidence' => [self::proof(EvidenceStanding::AWAITING, LegalObligationEvidence::FAILURE)]],
            LegalObligation::UNDER_REVIEW, StatusJudgement::AWAITING_REVIEW,
        ];
        yield 'filed late, after the notice' => [
            ['due_on' => '2027-03-01', 'evidence' => [
                self::proof(shows: LegalObligationEvidence::FAILURE, on: '2027-03-02', id: 1),
                self::proof(on: '2027-03-05', id: 2),
            ]],
            LegalObligation::COMPLIANT, StatusJudgement::FULFILMENT_SHOWN,
        ];
        yield 'both on one day' => [
            ['evidence' => [
                self::proof(on: '2027-03-05', id: 2),
                self::proof(shows: LegalObligationEvidence::FAILURE, on: '2027-03-05', id: 1),
            ]],
            LegalObligation::NON_COMPLIANT, StatusJudgement::FAILURE_SHOWN,
        ];
        yield 'nobody can tell whether it applies' => [
            ['applicability' => 'unknown', 'due_on' => '2027-03-01'], LegalObligation::UNKNOWN, StatusJudgement::UNDECIDED,
        ];
    }

    #[Test]
    public function evidence_that_lapsed_proves_nothing_and_says_which_way_it_lapsed(): void
    {
        foreach ([
            EvidenceStanding::EXPIRED => StatusJudgement::EVIDENCE_EXPIRED,
            EvidenceStanding::RULE_CHANGED => StatusJudgement::EVIDENCE_RULE_CHANGED,
            EvidenceStanding::FILE_CHANGED => StatusJudgement::EVIDENCE_FILE_CHANGED,
            EvidenceStanding::FILE_GONE => StatusJudgement::EVIDENCE_FILE_CHANGED,
        ] as $standing => $because) {
            $judged = StatusJudgement::of(self::basis(['evidence' => [self::proof($standing)]]));

            self::assertSame(LegalObligation::PENDING, $judged->status, $standing);
            self::assertSame($because, $judged->because, $standing);
        }

        foreach ([EvidenceStanding::REJECTED, EvidenceStanding::REPLACED, EvidenceStanding::WITHDRAWN] as $settled) {
            self::assertSame(
                StatusJudgement::NOTHING_YET,
                StatusJudgement::of(self::basis(['evidence' => [self::proof($settled)]]))->because,
                $settled,
            );
        }
    }

    #[Test]
    public function every_reason_and_every_standing_is_written_in_both_languages(): void
    {
        foreach (StatusJudgement::REASONS as $reason) {
            foreach (['en', 'ar'] as $language) {
                self::assertStringNotContainsString('monitoring.', StatusJudgement::explain($reason)[$language], $reason);
            }
        }

        foreach (RuleStanding::ALL as $standing) {
            foreach (['en', 'ar'] as $language) {
                self::assertStringNotContainsString('monitoring.', RuleStanding::describe($standing)[$language], $standing);
            }
        }

        foreach (EvidenceStanding::ALL as $standing) {
            foreach (['en', 'ar'] as $language) {
                self::assertStringNotContainsString('monitoring.', EvidenceStanding::describe($standing)[$language], $standing);
            }
        }
    }

    // ── an obligation, end to end ───────────────────────────────────────────────────────────────

    /** An obligation that applies, under an active rule, with nothing recorded against it. */
    private function owed(): LegalObligation
    {
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        return $this->only();
    }

    /** @param  array<string, mixed>  $attributes */
    private function evidence(LegalObligation $obligation, array $attributes = [], ?User $by = null): LegalObligationEvidence
    {
        [$evidence, $problems] = app(ObligationRegistry::class)->recordEvidence($obligation, [
            'kind' => LegalObligationEvidence::FILING_RECEIPT,
            'reference' => 'RCPT-0001',
            'occurred_on' => '2026-12-18',
            ...$attributes,
        ], $by ?? $this->manager());

        self::assertSame([], $problems);

        return $evidence;
    }

    /** @param  array<string, mixed>  $attributes */
    private function accepted(LegalObligation $obligation, array $attributes = []): LegalObligationEvidence
    {
        [$accepted, $problems] = app(EvidenceRegister::class)->accept($this->evidence($obligation, $attributes), $this->manager());

        self::assertSame([], $problems);

        return $accepted;
    }

    #[Test]
    public function evidence_awaiting_approval_holds_the_obligation_at_under_review(): void
    {
        $obligation = $this->owed();
        $evidence = $this->evidence($obligation);

        self::assertSame(LegalObligation::UNDER_REVIEW, $this->only()->compliance_status);
        self::assertSame(StatusJudgement::AWAITING_REVIEW, $this->only()->status_because);

        [$rejected, $problems] = app(EvidenceRegister::class)->reject($evidence, $this->manager(), 'It is another period.');

        self::assertSame([], $problems);
        self::assertSame(LegalObligationEvidence::REJECTED, $rejected?->review_state);
        self::assertSame(LegalObligation::PENDING, $this->only()->compliance_status);

        $this->accepted($this->only(), ['reference' => 'RCPT-0002']);

        self::assertSame(LegalObligation::COMPLIANT, $this->only()->compliance_status);
        self::assertNotNull($this->only()->status_since);
    }

    #[Test]
    public function accepting_evidence_spends_an_approval_bound_to_exactly_what_was_read(): void
    {
        $obligation = $this->owed();
        $evidence = $this->evidence($obligation);

        [$asked] = app(EvidenceRegister::class)->ask($evidence, $this->curator());
        self::assertInstanceOf(Approval::class, $asked);
        self::assertStringNotContainsString('RCPT-0001', (string) json_encode($asked->payload), 'the reference is evidence and an approvals list is not');

        // Somebody corrects the row while the request waits. What was put forward no longer exists.
        $evidence->forceFill(['valid_until' => '2027-12-31'])->save();
        [, $problems] = app(EvidenceRegister::class)->accept($evidence, $this->manager());
        self::assertSame(['the_evidence_changed_since_it_was_put_forward'], $problems);

        $evidence->forceFill(['valid_until' => null])->save();
        [$accepted, $problems] = app(EvidenceRegister::class)->accept($evidence, $this->manager());

        self::assertSame([], $problems);
        self::assertSame((int) $asked->id, (int) $accepted?->approval_id);
        self::assertTrue($asked->fresh()?->wasConsumed());
    }

    #[Test]
    public function a_business_may_ask_for_a_second_person_and_may_not_ask_for_less(): void
    {
        self::assertFalse(ApprovalOperation::needsASecondPerson(ApprovalOperation::EVIDENCE_ACCEPT));

        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [ApprovalOperation::EVIDENCE_ACCEPT], 'legal');

        $evidence = $this->evidence($this->owed());
        [, $problems] = app(EvidenceRegister::class)->accept($evidence, $this->manager());
        self::assertSame(['needs_a_second_person'], $problems);

        // The request is still there for somebody else, and a colleague may take it.
        $colleague = $this->userWith(['legal.view', 'legal.manage_obligations']);
        $this->opened($this->entity(), $colleague);
        [$accepted, $problems] = app(EvidenceRegister::class)->accept($evidence, $colleague);
        self::assertSame([], $problems);
        self::assertFalse($accepted?->wasAcceptedByItsRecorder());

        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [], 'legal');
        self::assertTrue(ApprovalOperation::needsASecondPerson(ApprovalOperation::RULE_MERGE), 'the catalogue is the least that is asked');
    }

    #[Test]
    public function evidence_that_expires_takes_the_status_with_it(): void
    {
        $this->travelTo('2026-12-20 09:00:00');
        $obligation = $this->owed();
        $this->accepted($obligation, ['valid_until' => '2027-01-31']);
        self::assertSame(LegalObligation::COMPLIANT, $this->only()->compliance_status);

        $judge = app(ObligationJudge::class);

        $onTheLastDay = $judge->judge($this->only(), LegalObligationEvaluation::SCHEDULED, on: '2027-01-31');
        self::assertSame(LegalObligation::COMPLIANT, $onTheLastDay->compliance_status);

        $after = $judge->judge($this->only(), LegalObligationEvaluation::SCHEDULED, on: '2027-02-01');
        self::assertNotSame(LegalObligation::COMPLIANT, $after->compliance_status);
        self::assertSame(StatusJudgement::EVIDENCE_EXPIRED, $after->status_because);
    }

    #[Test]
    public function a_duty_the_nightly_walk_does_not_come_to_is_still_judged_that_day(): void
    {
        $this->travelTo('2026-09-15 09:00:00');
        $this->activeFilingRule(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]]);
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->engine()->evaluateEntity($this->entity());
        $earlier = $this->only();
        $this->accepted($earlier, ['occurred_on' => '2026-09-15', 'valid_until' => '2026-10-31']);
        self::assertSame(LegalObligation::COMPLIANT, $this->only()->compliance_status);

        // The next quarter's return is the one the walk is about. The last one's proof ran out.
        $this->travelTo('2026-12-20 09:00:00');
        $walk = $this->engine()->evaluateEntity($this->entity());
        self::assertSame(1, $walk['recorded']);
        self::assertSame(1, $walk['judged_again']);
        self::assertSame(StatusJudgement::EVIDENCE_EXPIRED, $earlier->refresh()->status_because);

        // The same night again finds nothing new to say.
        self::assertSame(0, $this->engine()->evaluateEntity($this->entity())['judged_again']);

        // A walk for a day that has gone is about that day's period and leaves the others alone.
        self::assertSame(0, $this->engine()->evaluateEntity($this->entity(), CarbonImmutable::parse('2026-10-15'))['judged_again']);

        [, $problems] = app(CountryPackRegistry::class)->withdrawVersion($this->pack()->versions()->sole(), $this->manager(), 'The text was misread.');
        self::assertSame([], $problems);
        $this->engine()->evaluateEntity($this->entity());

        self::assertSame(
            [StatusJudgement::RULE_WITHDRAWN, StatusJudgement::RULE_WITHDRAWN],
            $this->obligations()->orderBy('id')->pluck('status_because')->all(),
        );
    }

    #[Test]
    public function a_rule_that_changed_since_takes_the_status_with_it_and_a_restated_one_does_not(): void
    {
        $obligation = $this->owed();
        $evidence = $this->accepted($obligation);
        $now = LegalRuleVersion::query()->findOrFail($obligation->determined_rule_version_id);

        // The pack is republished and the rule is restated word for word: not a change of law.
        $restated = $now->replicate()->forceFill(['version_label' => 'restated']);

        $row = $this->only();
        $row->setRelation('determinedByVersion', $restated);
        self::assertSame(EvidenceStanding::STANDS, EvidenceStanding::of($evidence, $row, '2026-12-20'));

        $restated->forceFill(['expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 2]]]);
        self::assertSame(EvidenceStanding::RULE_CHANGED, EvidenceStanding::of($evidence, $row, '2026-12-20'));
    }

    #[Test]
    public function a_draft_rule_cannot_produce_a_compliant_status(): void
    {
        $obligation = $this->owed();
        $version = LegalRuleVersion::query()->findOrFail($obligation->determined_rule_version_id);

        foreach ([LegalRuleVersion::DRAFT, LegalRuleVersion::REVIEWED, LegalRuleVersion::RESEARCHED] as $state) {
            // Around the model, because the platform itself has no way back from active to draft.
            DB::table('legal_rule_versions')->where('id', $version->id)->update(['status' => $state]);

            [$marked, $problems] = app(ObligationRegistry::class)->markCompliant($this->only(), $this->manager(), $this->evidence($this->only()));

            self::assertFalse($marked, $state);
            self::assertSame(['compliance_needs_an_approved_rule:'.RuleStanding::NOT_APPROVED], $problems, $state);
            self::assertSame(LegalObligation::UNDER_REVIEW, $this->only()->compliance_status, $state);
        }

        DB::table('legal_rule_versions')->where('id', $version->id)->update(['status' => LegalRuleVersion::ACTIVE]);
        CountryPackVersion::query()->whereKey($version->country_pack_version_id)
            ->update(['withdrawn_at' => now(), 'withdrawal_reason' => 'The source was misread.']);

        [, $problems] = app(ObligationRegistry::class)->markCompliant($this->only(), $this->manager());
        self::assertSame(['compliance_needs_an_approved_rule:'.RuleStanding::WITHDRAWN], $problems);
    }

    #[Test]
    public function decided_evidence_is_corrected_by_a_new_version_and_never_edited(): void
    {
        $obligation = $this->owed();
        $first = $this->accepted($obligation);

        self::assertStringContainsString('new version', (string) $this->refused(
            fn () => LegalObligationEvidence::query()->withoutLegalEntityScope()->whereKey($first->id)->update(['reference' => 'RCPT-9999']),
        ));

        $second = $this->evidence($this->only(), ['reference' => 'RCPT-0001-A', 'replaces_id' => $first->id]);
        self::assertSame(2, $second->version);
        self::assertSame(LegalObligation::COMPLIANT, $this->only()->compliance_status, 'the first still stands while the second waits');

        [, $again] = app(ObligationRegistry::class)->recordEvidence($this->only(), [
            'kind' => LegalObligationEvidence::DOCUMENT, 'reference' => 'x', 'replaces_id' => $first->id,
        ], $this->manager());
        self::assertSame(['a_later_version_already_replaces_it'], $again);

        [, $problems] = app(EvidenceRegister::class)->accept($second, $this->manager());
        self::assertSame([], $problems);
        self::assertSame(LegalObligationEvidence::REPLACED, $first->fresh()?->review_state);
        self::assertSame(LegalObligation::COMPLIANT, $this->only()->compliance_status);

        [, $problems] = app(EvidenceRegister::class)->withdraw($second->fresh(), $this->manager(), 'The authority reversed it.');
        self::assertSame([], $problems);
        self::assertSame(LegalObligation::PENDING, $this->only()->compliance_status);

        self::assertStringContainsString('stays that way', (string) $this->refused(
            fn () => LegalObligationEvidence::query()->withoutLegalEntityScope()->whereKey($second->id)->update(['review_state' => 'accepted']),
        ));
    }

    #[Test]
    public function evidence_under_legal_hold_survives_a_parent_delete(): void
    {
        $obligation = $this->owed();
        $evidence = $this->evidence($obligation);
        $register = app(EvidenceRegister::class);

        [, $problems] = $register->hold($evidence, $this->manager(), true, '  ');
        self::assertSame(['a_hold_says_why'], $problems);

        [, $problems] = $register->hold($evidence, $this->manager(), true, 'A dispute over this return is open.');
        self::assertSame([], $problems);

        // Through the obligation, which cascades, and never passes through any service.
        self::assertStringContainsString('legal hold', (string) $this->refused(
            fn () => DB::table('legal_obligations')->where('id', $obligation->id)->delete(),
        ));
        self::assertSame(1, LegalObligationEvidence::query()->withoutLegalEntityScope()->whereKey($evidence->id)->count());

        [, $problems] = $register->hold($evidence->fresh(), $this->manager(), false, 'The dispute was settled.');
        self::assertSame([], $problems);
        DB::table('legal_obligations')->where('id', $obligation->id)->delete();
        self::assertSame(0, LegalObligationEvidence::query()->withoutLegalEntityScope()->whereKey($evidence->id)->count());
    }

    // ── overrides ───────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_override_takes_a_reason_and_an_approval_and_falls_away_when_the_answer_moves(): void
    {
        $obligation = $this->owed();
        $overrides = app(StatusOverrides::class);

        foreach ([
            [LegalObligation::AT_RISK, '  ', 'an_override_says_why'],
            [LegalObligation::COMPLIANT, 'I am sure it was filed.', 'an_override_cannot_say:compliant'],
            [LegalObligation::NOT_APPLICABLE, 'It does not concern us.', 'an_override_cannot_say:not_applicable'],
            [LegalObligation::PENDING, 'No change.', 'the_status_already_says_that'],
        ] as [$status, $reason, $problem]) {
            [$none, $problems] = $overrides->request($obligation, $status, $reason, $this->manager());
            self::assertNull($none);
            self::assertContains($problem, $problems);
        }

        [$override] = $overrides->request($obligation, LegalObligation::NON_COMPLIANT, 'The accountant confirmed nobody filed it.', $this->manager());
        self::assertSame(LegalObligation::PENDING, $this->only()->compliance_status, 'asking changes nothing');

        [, $problems] = $overrides->approve($override, $this->curator());
        self::assertSame(['not_permitted'], $problems);

        [$standing, $problems] = $overrides->approve($override, $this->manager());
        self::assertSame([], $problems);
        self::assertSame(LegalObligation::PENDING, $standing?->overridden_from);
        self::assertSame((int) $this->manager()->id, (int) $standing->overridden_by_user_id);

        $row = $this->only();
        self::assertSame(LegalObligation::NON_COMPLIANT, $row->compliance_status);
        self::assertSame(LegalObligation::PENDING, $row->computed_status, 'what was worked out is still there to read');

        // Evidence that it was filed after all moves the worked-out answer, and the opinion goes.
        $this->accepted($row);
        self::assertSame(LegalObligation::COMPLIANT, $this->only()->compliance_status);
        self::assertSame(LegalObligationOverride::ENDED, $standing->fresh()?->state);
        self::assertSame(LegalObligationOverride::STATUS_MOVED, $standing->fresh()?->ended_because);
    }

    #[Test]
    public function the_database_refuses_an_override_that_grants_a_clean_bill(): void
    {
        $obligation = $this->owed();

        foreach ([LegalObligation::COMPLIANT, LegalObligation::NOT_APPLICABLE] as $clean) {
            self::assertNotNull($this->refused(fn () => DB::table('legal_obligation_overrides')->insert([
                'legal_obligation_id' => $obligation->id, 'legal_entity_id' => $obligation->legal_entity_id,
                'overridden_from' => 'pending', 'status' => $clean, 'override_reason' => 'Because.', 'permission_held' => 'x',
            ])), $clean);
        }

        self::assertNotNull($this->refused(fn () => DB::table('legal_obligation_overrides')->insert([
            'legal_obligation_id' => $obligation->id, 'legal_entity_id' => $obligation->legal_entity_id,
            'overridden_from' => 'pending', 'status' => 'at_risk', 'override_reason' => '   ', 'permission_held' => 'x',
        ])), 'an override was saved with no reason');
    }

    // ── history and replay ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function every_status_change_writes_an_audit_row_naming_the_actor_and_the_reason(): void
    {
        $obligation = $this->owed();
        $rows = fn () => AuditLog::query()->where('action', 'obligation.status_changed')->orderBy('id')->get();

        self::assertCount(0, $rows(), 'being recorded for the first time is not a change');

        $evidence = $this->evidence($obligation);
        [, $problems] = app(EvidenceRegister::class)->accept($evidence, $this->manager(), 'Checked against the portal.');
        self::assertSame([], $problems);
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        $changes = $rows();
        self::assertSame(
            [['pending', 'under_review'], ['under_review', 'compliant']],
            $changes->map(static fn (AuditLog $row): array => [
                $row->changes['compliance_status']['from'], $row->changes['compliance_status']['to'],
            ])->all(),
        );

        $last = $changes->last();
        self::assertSame((int) $this->manager()->id, (int) $last->user_id);
        self::assertSame('Checked against the portal.', $last->context['reason']);
        self::assertSame((int) $obligation->legal_entity_id, $last->context['legal_entity_id']);
        self::assertStringNotContainsString('RCPT-0001', (string) json_encode([$last->changes, $last->context]));
    }

    #[Test]
    public function replaying_a_stored_evaluation_returns_the_same_status(): void
    {
        $obligation = $this->owed();
        $this->accepted($obligation);

        $kept = LegalObligationEvaluation::query()->withoutLegalEntityScope()->orderBy('sequence')->get();

        self::assertSame(['pending', 'under_review', 'compliant'], $kept->pluck('compliance_status')->all());
        self::assertSame([1, 2, 3], $kept->pluck('sequence')->all());

        // The facts move on, so nothing current could reproduce the old answers.
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 0], from: '2026-12-01');

        foreach ($kept as $evaluation) {
            $again = app(EvaluationReplay::class)->replay($evaluation);

            self::assertSame(EvaluationReplay::SAME, $again['verdict'], json_encode($again));
            self::assertSame($evaluation->computed_status, $again['status']);
        }

        $first = $kept->first();
        self::assertSame(LegalFactKey::EMPLOYEE_COUNT, $first->basis['rules'][0]['facts_read'][0]['fact_key']);
        self::assertNotSame([], $first->basis['rules'][0]['facts_read'][0]['fact_ids']);
        self::assertSame((int) $obligation->determined_rule_version_id, (int) $first->rule_version_id);
        self::assertArrayNotHasKey('inputs_sealed', $first->toArray());
        self::assertStringNotContainsString('staff', (string) $first->getRawOriginal('inputs_sealed'));
    }

    #[Test]
    public function an_evaluation_is_never_rewritten_and_a_tampered_rule_is_reported(): void
    {
        $obligation = $this->owed();
        $kept = LegalObligationEvaluation::query()->withoutLegalEntityScope()->firstOrFail();

        self::assertStringContainsString('never changed', (string) $this->refused(
            fn () => DB::table('legal_obligation_evaluations')->where('id', $kept->id)->update(['compliance_status' => 'compliant']),
        ));

        try {
            $kept->delete();
            self::fail('an evaluation was deleted on its own');
        } catch (LogicException $refused) {
            self::assertStringContainsString('kept', $refused->getMessage());
        }

        // Past the trigger that freezes an active rule, which is the only way its text can move.
        DB::statement('alter table legal_rule_versions disable trigger user');
        DB::table('legal_rule_versions')->where('id', $obligation->determined_rule_version_id)
            ->update(['expression' => json_encode(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1000]])]);
        DB::statement('alter table legal_rule_versions enable trigger user');

        $again = app(EvaluationReplay::class)->replay($kept->fresh());
        self::assertSame(EvaluationReplay::CANNOT_TELL, $again['verdict']);
        self::assertSame(['the_text_of_a_rule_version_changed'], $again['problems']);
    }

    #[Test]
    public function the_lifecycle_and_the_status_are_two_columns_with_no_mapping_between_them(): void
    {
        $obligation = $this->owed();
        $this->accepted($obligation);

        foreach (LegalObligation::LIFECYCLE_STATES as $lifecycle) {
            DB::table('legal_obligations')->where('id', $obligation->id)->update([
                'lifecycle_state' => $lifecycle,
                'closure_reason' => $lifecycle === LegalObligation::CLOSED ? 'Nobody tracks it any more.' : null,
            ]);

            $row = app(ObligationJudge::class)->judge($this->only(), LegalObligationEvaluation::SCHEDULED, on: '2026-12-20');

            self::assertSame(LegalObligation::COMPLIANT, $row->compliance_status, $lifecycle);
            self::assertSame($lifecycle, $row->lifecycle_state);
        }

        self::assertSame([], array_intersect(LegalObligation::STATUSES, LegalObligation::LIFECYCLE_STATES));
    }

    #[Test]
    public function a_duty_with_no_date_says_so_and_a_filed_one_keeps_what_it_rested_on(): void
    {
        self::assertSame(StatusJudgement::NO_DATE, $this->owed()->status_because);

        $this->accepted($this->only());
        $this->obligations()->whereKey($this->only()->id)->update(['lifecycle_state' => LegalObligation::SUBMITTED]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 0], from: '2026-12-01');
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame('yes', $this->only()->applicability);
        self::assertSame(LegalObligation::COMPLIANT, $this->only()->compliance_status);
    }
}
