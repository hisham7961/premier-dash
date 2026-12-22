<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A suspicion, a finding and a determination are three different claims — V4 §21.
 *
 * The register exists to keep them apart. Merged into one table with a flag, they become one
 * claim with a label somebody can type — and the whole value of saying "an authority determined
 * this" is that nobody in this platform could have written it without the document.
 *
 * Three rules run through every case here:
 *
 * - **§35**: a potential penalty is not an imposed one, and never sums with one.
 * - **§33**: AI reviewer roles are not human legal sign-off, so a model's proposal stays a
 *   proposal whatever else is attached to it.
 * - **R21.17**: severity, likelihood and confidence are three independent values, and nothing
 *   computes one from another.
 */
final class RiskRegisterTest extends TestCase
{
    use RefreshDatabase;

    private ?User $reviewer = null;

    private ?LegalEntity $entity = null;

    private ?int $citedVersion = null;

    #[Test]
    public function a_risk_starts_as_a_suspicion_whoever_writes_it(): void
    {
        // Not settable by the caller. A risk arrives as a suspicion and is promoted by acts that
        // cost evidence and a name; letting a writer type `established` would make the class mean
        // "whatever was in the request".
        [$risk, $problems] = $this->register()->record($this->attributes([
            'determination' => RiskVocabulary::DETERMINED,
        ]), $this->reviewer());

        self::assertSame([], $problems);
        self::assertSame(RiskVocabulary::POSSIBLE, $risk?->determination);
        self::assertSame(RiskVocabulary::OPEN, $risk?->remediation_state);
    }

    #[Test]
    public function a_promotion_costs_evidence_and_a_named_reviewer(): void
    {
        // R21.8. Without this the class is a word anybody can write, and the register reads as
        // reviewed when nobody has looked at it.
        $risk = $this->risk();

        [$refused, $problems] = $this->register()->promote($risk, RiskVocabulary::ESTABLISHED, $this->reviewer());

        self::assertNull($refused);
        self::assertSame(['nothing_evidences_this_risk'], $problems);

        $this->register()->attachEvidence($risk, [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'provenance' => 'the authority portal',
        ], $this->reviewer());

        [$promoted, $none] = $this->register()->promote($risk->fresh() ?? $risk, RiskVocabulary::ESTABLISHED, $this->reviewer());

        self::assertSame([], $none);
        self::assertSame(RiskVocabulary::ESTABLISHED, $promoted?->determination);
        self::assertSame($this->reviewer()->id, $promoted?->attested_by);
        self::assertNotNull($promoted?->attested_at);
    }

    #[Test]
    public function a_promotion_is_one_step_and_never_two(): void
    {
        /*
         * Going straight from a suspicion to a determination would skip the attestation that
         * makes `established` mean anything — a person looking at the evidence and saying so.
         */
        $risk = $this->evidencedRisk();

        [$refused, $problems] = $this->register()->promote(
            $risk,
            RiskVocabulary::DETERMINED,
            $this->reviewer(),
            'Assessment 2026/114.',
        );

        self::assertNull($refused);
        self::assertSame(['cannot_promote:possible:determined'], $problems);
    }

    #[Test]
    public function a_determination_cites_the_authoritys_own_document(): void
    {
        $risk = $this->evidencedRisk();

        $this->register()->promote($risk, RiskVocabulary::ESTABLISHED, $this->reviewer());

        [$refused, $problems] = $this->register()->promote(
            $risk->fresh() ?? $risk,
            RiskVocabulary::DETERMINED,
            $this->reviewer(),
        );

        self::assertNull($refused);
        self::assertSame(['missing:determining_document'], $problems);

        [$determined] = $this->register()->promote(
            $risk->fresh() ?? $risk,
            RiskVocabulary::DETERMINED,
            $this->reviewer(),
            'Assessment 2026/114, served 3 November.',
        );

        self::assertSame(RiskVocabulary::DETERMINED, $determined?->determination);
        self::assertStringContainsString('2026/114', (string) $determined?->determining_document);
    }

    #[Test]
    public function a_model_proposal_is_never_promoted(): void
    {
        /*
         * §33: "AI reviewer roles are not human legal sign-off." A model may read a document and
         * raise a suspicion; it may not produce a finding. The way past this is for a person to
         * record the risk themselves — which changes the provenance, because it changes who is
         * saying it.
         */
        $risk = $this->evidencedRisk(['provenance' => 'ai_proposed']);

        [$refused, $problems] = $this->register()->promote($risk, RiskVocabulary::ESTABLISHED, $this->reviewer());

        self::assertNull($refused);
        self::assertSame(['a_proposal_is_never_promoted'], $problems);
        self::assertSame(RiskVocabulary::POSSIBLE, $risk->fresh()?->determination);
    }

    #[Test]
    public function the_database_refuses_a_promoted_proposal_too(): void
    {
        // The registry is the only writer, and the CHECK is the floor under that: a row written
        // around it — by a repair, by an import — cannot say a model's proposal was established.
        $risk = $this->evidencedRisk(['provenance' => 'ai_proposed']);

        $this->expectException(QueryException::class);

        LegalRisk::query()->withoutLegalEntityScope()->whereKey($risk->id)->update([
            'determination' => RiskVocabulary::ESTABLISHED,
            'attested_by' => $this->reviewer()->id,
            'attested_at' => now(),
        ]);
    }

    #[Test]
    public function a_model_may_not_write_a_penalty_an_authority_imposed(): void
    {
        /*
         * R21.22: *"generated content can never write a confirmed penalty or a determination."*
         * M6a closed the determination half; this is the half that costs money. Nothing stopped an
         * `ai_proposed` row carrying `penalty_basis = actual` — a figure a model read out of a
         * document, recorded as one an authority imposed. The determination would still read
         * `possible`, so every other guard would hold, while the roll-up's imposed total — the one
         * figure in this module published as a liability — would carry it.
         */
        foreach ([RiskVocabulary::IMPOSED, RiskVocabulary::AGREED] as $basis) {
            [$refused, $problems] = $this->register()->record($this->attributes([
                'provenance' => 'ai_proposed',
                'penalty_amount' => '5000.000',
                'penalty_currency' => 'KWD',
                'penalty_basis' => $basis,
            ]), $this->reviewer());

            self::assertNull($refused, $basis.' was written by a model');
            self::assertContains('a_proposal_is_never_an_imposed_penalty', $problems);
        }

        // And the two bases that say the figure is modelled are accepted.
        [$accepted, $none] = $this->register()->record($this->attributes([
            'provenance' => 'ai_proposed',
            'penalty_amount' => '5000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]), $this->reviewer());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalRisk::class, $accepted);
    }

    #[Test]
    public function the_database_refuses_a_models_imposed_penalty_too(): void
    {
        // The registry is the only writer, and the CHECK is the floor under it: a row written
        // around the registry — by a repair, by an import — cannot say a model recorded a penalty
        // an authority imposed.
        $risk = $this->risk(['provenance' => 'ai_proposed']);

        $this->expectException(QueryException::class);

        LegalRisk::query()->withoutLegalEntityScope()->whereKey($risk->id)->update([
            'penalty_amount' => '5000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::IMPOSED,
        ]);
    }

    #[Test]
    public function a_model_may_not_hand_over_an_authoritys_document(): void
    {
        // A model that read a decision has read a document, not received one. The determining
        // document is the thing nobody in this platform could have written without the authority.
        [$refused, $problems] = $this->register()->record($this->attributes([
            'provenance' => 'ai_proposed',
            'determining_document' => 'Assessment 2026/4471 of the Tax Authority',
        ]), $this->reviewer());

        self::assertNull($refused);
        self::assertContains('a_proposal_cites_no_determining_document', $problems);
    }

    #[Test]
    public function a_models_risk_says_what_it_read_and_a_persons_need_not(): void
    {
        /*
         * R21.22's citation clause. A proposal that cites nothing is a legal claim with no way to
         * check it — the shape §29's guardrails exist to refuse. A person's risk is held to none
         * of this: a compliance officer who knows a return was filed late is not making a claim
         * about a document, and asking for a citation would get a placeholder typed.
         */
        [$refused, $problems] = $this->register()->record([
            ...$this->attributes(),
            'provenance' => 'ai_proposed',
            'legal_rule_version_id' => null,
            'legal_source_version_id' => null,
        ], $this->reviewer());

        self::assertNull($refused);
        self::assertContains('a_proposal_says_what_it_read', $problems);

        // The same risk, recorded by a person, needs no citation at all.
        [$observed, $none] = $this->register()->record($this->attributes(['provenance' => 'observed']), $this->reviewer());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalRisk::class, $observed);
        self::assertNull($observed->legal_rule_version_id);
    }

    #[Test]
    public function a_proposal_is_in_the_register_and_in_no_figure(): void
    {
        /*
         * R21.19: *"a draft or AI-produced narrative … is excluded from authoritative reads"* — and
         * it is still IN the register, because a review queue nobody can open is a queue nothing
         * ever leaves. Two scopes, neither of them a default, so a caller states which question it
         * is asking.
         */
        $observed = $this->risk();
        $proposed = $this->risk(['provenance' => 'ai_proposed']);

        $authoritative = LegalRisk::query()->authoritative()->pluck('id')->all();
        $proposals = LegalRisk::query()->proposals()->pluck('id')->all();

        self::assertSame([(int) $observed->id], array_map(intval(...), $authoritative));
        self::assertSame([(int) $proposed->id], array_map(intval(...), $proposals));
        self::assertSame(2, LegalRisk::query()->count());

        self::assertTrue($proposed->isProposal());
        self::assertFalse($observed->isProposal());
    }

    #[Test]
    public function a_deadline_before_the_detection_is_refused_by_name(): void
    {
        // `legal_risks_dates_are_ordered` refuses it and nothing in front of it said so, so a writer
        // who typed the two dates the wrong way round met a constraint violation and a 500. A
        // register whose dates run backwards is one whose overdue count means nothing — which is
        // why the constraint exists, and the guard is what lets somebody fix it.
        [$refused, $problems] = $this->register()->record($this->attributes([
            'detected_on' => '2026-11-01',
            'statutory_deadline' => '2026-10-01',
        ]), $this->reviewer());

        self::assertNull($refused);
        self::assertContains('dates_are_ordered', $problems);

        [$accepted, $none] = $this->register()->record($this->attributes([
            'detected_on' => '2026-11-01',
            'statutory_deadline' => '2026-12-01',
        ]), $this->reviewer());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalRisk::class, $accepted);
    }

    #[Test]
    public function a_potential_penalty_is_never_an_imposed_one(): void
    {
        /*
         * §35, and the shape the register keeps it in. An amount with a basis of `expected` is
         * what a rule says *would* apply; one with `actual` is what an authority has imposed.
         * `isImposedPenalty()` is what a total filters on, and summing the column instead would
         * put the first figure into something an owner reads as a liability.
         */
        $estimated = $this->risk([
            'penalty_amount' => '4500.000000',
            'penalty_currency' => 'AED',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $imposed = $this->risk([
            'title' => 'A penalty served in November',
            'penalty_amount' => '1000.000000',
            'penalty_currency' => 'AED',
            'penalty_basis' => RiskVocabulary::IMPOSED,
        ]);

        self::assertFalse($estimated->isImposedPenalty());
        self::assertTrue($imposed->isImposedPenalty());

        $total = LegalRisk::query()->get()
            ->filter(static fn (LegalRisk $risk): bool => $risk->isImposedPenalty())
            ->sum(static fn (LegalRisk $risk): float => (float) $risk->penalty_amount);

        self::assertSame(1000.0, $total, 'an estimate must not reach an imposed total');
    }

    #[Test]
    public function an_amount_with_nothing_behind_it_is_refused(): void
    {
        // The exact shape of a potential penalty presented as a liability: a figure with nothing
        // saying what it rests on, which the register cannot tell apart afterwards.
        [$refused, $problems] = $this->register()->record($this->attributes([
            'penalty_amount' => '9000.000000',
            'penalty_currency' => 'AED',
        ]), $this->reviewer());

        self::assertNull($refused);
        self::assertContains('a_penalty_says_what_it_rests_on', $problems);
    }

    #[Test]
    public function a_reason_and_a_figure_are_not_both_recorded(): void
    {
        // R21.9 asks for an unavailable reason *instead of* a zero. A reason beside a figure is a
        // contradiction, and whichever a reader believed would be wrong half the time.
        [$refused, $problems] = $this->register()->record($this->attributes([
            'penalty_amount' => '9000.000000',
            'penalty_currency' => 'AED',
            'penalty_basis' => RiskVocabulary::IMPOSED,
            'amount_unavailable_reason' => 'no_rate_on_the_day',
        ]), $this->reviewer());

        self::assertNull($refused);
        self::assertContains('a_reason_replaces_a_figure', $problems);
    }

    #[Test]
    public function changing_the_likelihood_leaves_the_severity_alone(): void
    {
        /*
         * R21.17. A critical risk that is unlikely is still critical, and a platform that folded
         * the two into one number would be making the owner's judgement for them. The Data
         * Quality Center has followed the same rule since V3, where a severity is never scaled by
         * how many rows a condition matched.
         */
        $risk = $this->risk(['severity' => RiskVocabulary::CRITICAL, 'likelihood' => RiskVocabulary::RARE]);

        $risk->forceFill(['likelihood' => RiskVocabulary::ALMOST_CERTAIN])->save();

        self::assertSame(RiskVocabulary::CRITICAL, $risk->fresh()?->severity);
    }

    #[Test]
    public function remediation_moves_only_along_a_declared_edge(): void
    {
        // R21.12. A risk cannot reach a resolved state by a path nobody wrote down, and the
        // refusal names both ends so an owner is told what they tried.
        $risk = $this->risk();

        [$refused, $problems] = $this->register()->moveRemediation(
            $risk,
            RiskVocabulary::RESOLVED,
            $this->reviewer(),
            'Filed the amended return.',
        );

        self::assertNull($refused);
        self::assertSame(['cannot_move:open:resolved'], $problems);

        $this->register()->moveRemediation($risk, RiskVocabulary::IN_HAND, $this->reviewer());
        $this->register()->moveRemediation($risk->fresh() ?? $risk, RiskVocabulary::AWAITING_REVIEW, $this->reviewer());

        [$resolved, $none] = $this->register()->moveRemediation(
            $risk->fresh() ?? $risk,
            RiskVocabulary::RESOLVED,
            $this->reviewer(),
            'Filed the amended return.',
        );

        self::assertSame([], $none);
        self::assertSame(RiskVocabulary::RESOLVED, $resolved?->remediation_state);
    }

    #[Test]
    public function a_closure_waits_for_every_document_it_said_it_needed(): void
    {
        // R21.13. The list is on the row because it is part of what the reviewer approved, and a
        // closure that skipped it would be a closure against documents nobody has.
        $risk = $this->risk([
            'required_closure_documents' => [LegalRiskEvidence::FILING_RECEIPT, LegalRiskEvidence::CORRESPONDENCE],
        ]);

        $this->register()->moveRemediation($risk, RiskVocabulary::IN_HAND, $this->reviewer());
        $this->register()->moveRemediation($risk->fresh() ?? $risk, RiskVocabulary::AWAITING_REVIEW, $this->reviewer());

        [$refused, $problems] = $this->register()->moveRemediation(
            $risk->fresh() ?? $risk,
            RiskVocabulary::RESOLVED,
            $this->reviewer(),
            'Done.',
        );

        self::assertNull($refused);
        self::assertSame(
            ['missing_document:filing_receipt', 'missing_document:correspondence'],
            $problems,
        );
    }

    #[Test]
    public function a_closure_records_the_evidence_set_it_was_made_against(): void
    {
        /*
         * R21.13's "the evidence they saw". A document quietly replaced afterwards changes its
         * own digest and so changes this one — which is the point: a closure that no longer
         * matches its evidence is a closure worth looking at again.
         */
        $risk = $this->risk(['required_closure_documents' => [LegalRiskEvidence::FILING_RECEIPT]]);

        $this->register()->attachEvidence($risk, [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'content_digest' => str_repeat('a', 64),
            'provenance' => 'the authority portal',
        ], $this->reviewer());

        $this->register()->moveRemediation($risk, RiskVocabulary::IN_HAND, $this->reviewer());
        $this->register()->moveRemediation($risk->fresh() ?? $risk, RiskVocabulary::AWAITING_REVIEW, $this->reviewer());

        [$closed] = $this->register()->moveRemediation(
            $risk->fresh() ?? $risk,
            RiskVocabulary::RESOLVED,
            $this->reviewer(),
            'Filed the amended return.',
        );

        self::assertNotNull($closed?->closure_evidence_digest);
        self::assertSame($this->reviewer()->id, $closed?->closed_by);
        self::assertNotNull($closed?->closed_at);

        // The same set hashes the same way; a changed one does not.
        self::assertSame(
            $closed->closure_evidence_digest,
            $this->register()->evidenceDigest($closed),
        );

        $this->register()->attachEvidence($closed, [
            'kind' => LegalRiskEvidence::CORRESPONDENCE,
            'reference' => 'Letter of 14 December',
            'provenance' => 'the authority',
        ], $this->reviewer());

        self::assertNotSame(
            $closed->closure_evidence_digest,
            $this->register()->evidenceDigest($closed->fresh() ?? $closed),
        );
    }

    #[Test]
    public function a_withdrawal_needs_no_sentence_and_a_resolution_does(): void
    {
        // Why something is resolved is the most useful thing in the row a year later. A
        // withdrawal's reason is the withdrawal — it was never a risk — and demanding a sentence
        // for that gets a full stop typed.
        $risk = $this->risk();

        [$withdrawn, $none] = $this->register()->moveRemediation(
            $risk,
            RiskVocabulary::WITHDRAWN,
            $this->reviewer(),
        );

        self::assertSame([], $none);
        self::assertSame(RiskVocabulary::WITHDRAWN, $withdrawn?->remediation_state);
    }

    #[Test]
    public function a_risk_is_never_deleted(): void
    {
        // §21 asks for a readable history of every change, which is unmeetable against a row that
        // is gone. "It was never a risk" is a state somebody chose, recorded as one.
        self::assertFalse(
            method_exists(RiskRegister::class, 'delete'),
            'the register must offer no way to delete a risk',
        );

        self::assertContains(RiskVocabulary::WITHDRAWN, RiskVocabulary::REMEDIATION_STATES);
    }

    #[Test]
    public function an_overdue_risk_is_computed_rather_than_stored(): void
    {
        // A stored flag is right until midnight and wrong until something rewrites it.
        $risk = $this->risk([
            'detected_on' => '2026-01-01',
            'statutory_deadline' => '2026-06-30',
        ]);

        self::assertTrue($risk->isOverdue(CarbonImmutable::parse('2026-12-21')));
        self::assertFalse($risk->isOverdue(CarbonImmutable::parse('2026-02-01')));

        $this->register()->moveRemediation($risk, RiskVocabulary::WITHDRAWN, $this->reviewer());

        self::assertFalse(
            ($risk->fresh() ?? $risk)->isOverdue(CarbonImmutable::parse('2026-12-21')),
            'a closed risk is not overdue',
        );
    }

    // ---------------------------------------------------------------- fixture

    private function register(): RiskRegister
    {
        return app(RiskRegister::class);
    }

    /** @param array<string, mixed> $overrides */
    private function attributes(array $overrides = []): array
    {
        if (($overrides['provenance'] ?? null) === 'ai_proposed') {
            /*
             * R21.22: a generated sentence carries its sources, so an `ai_proposed` risk has to
             * name the rule version it applied or the text it read. Supplied here rather than in
             * each case, because what those cases are about is what a proposal may not become —
             * and a fixture that cannot be written at all tests nothing.
             */
            $overrides['legal_rule_version_id'] ??= $this->citedRuleVersion();
        }

        return $overrides + [
            'legal_entity_id' => $this->entity()->id,
            'title' => 'The quarterly return was filed late',
            'title_ar' => 'قُدِّم الإقرار الربع سنوي متأخراً',
            'description' => 'The Q3 return was filed eleven days after the statutory date.',
            'description_ar' => 'قُدِّم إقرار الربع الثالث بعد الموعد النظامي بأحد عشر يوماً.',
            'severity' => RiskVocabulary::HIGH,
            'likelihood' => RiskVocabulary::ALMOST_CERTAIN,
            'provenance' => 'observed',
            'detected_on' => '2026-11-01',
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function risk(array $overrides = []): LegalRisk
    {
        [$risk, $problems] = $this->register()->record($this->attributes($overrides), $this->reviewer());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(LegalRisk::class, $risk);

        return $risk;
    }

    /** A risk with one piece of evidence already attached. */
    private function evidencedRisk(array $overrides = []): LegalRisk
    {
        $risk = $this->risk($overrides);

        $this->register()->attachEvidence($risk, [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'provenance' => 'the authority portal',
        ], $this->reviewer());

        return $risk->fresh() ?? $risk;
    }

    /**
     * A rule version a proposal can cite.
     *
     * Built with the query builder and left a draft: what the cases need is a row to point at, and
     * a fixture that published a pack to get one would fail for a dozen reasons that have nothing
     * to do with what a model may write.
     */
    private function citedRuleVersion(): int
    {
        // An instance property, not a `static`: a static survives `RefreshDatabase`, so the second
        // case in the file would point at a rule version whose row had been rolled back under it.
        if ($this->citedVersion !== null) {
            return $this->citedVersion;
        }

        $jurisdiction = DB::table('jurisdictions')->insertGetId([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => 'unknown',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packId = (int) DB::table('country_packs')->insertGetId([
            'jurisdiction_id' => $jurisdiction,
            'topic' => 'penalties',
            'code' => 'AE.vat.penalties',
            'title' => 'Penalties',
            'title_ar' => 'الغرامات',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packVersionId = (int) DB::table('country_pack_versions')->insertGetId([
            'country_pack_id' => $packId,
            'version_label' => '1.0.0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ruleId = (int) DB::table('legal_rules')->insertGetId([
            'country_pack_id' => $packId,
            'key' => 'late_filing_penalty',
            'kind' => 'penalty',
            'title' => 'Penalty for filing late',
            'title_ar' => 'غرامة التأخير',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->citedVersion = (int) DB::table('legal_rule_versions')->insertGetId([
            'legal_rule_id' => $ruleId,
            'country_pack_version_id' => $packVersionId,
            'version_label' => '1.0.0',
            'status' => 'draft',
            'expression' => json_encode(['all' => []]),
            'expression_digest' => hash('sha256', 'late_filing_penalty'),
            'inputs' => json_encode([]),
            'outcome' => json_encode(['penalty' => 'fixed']),
            'provenance' => 'human',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function entity(): LegalEntity
    {
        if ($this->entity !== null) {
            return $this->entity;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'AE',
            'status' => 'active',
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $this->reviewer()->id,
            'legal_entity_id' => $entity->id,
        ]);

        app(LegalEntityContext::class)->resolve($this->reviewer()->fresh());

        return $this->entity = $entity;
    }

    private function reviewer(): User
    {
        if ($this->reviewer !== null) {
            return $this->reviewer;
        }

        $this->seedPermissions();

        return $this->reviewer = $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_OBLIGATIONS,
        ]);
    }
}
