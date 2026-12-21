<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleMergeReviews;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\LegalRuleMergeReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalRuleHarness;
use Tests\TestCase;

/**
 * Two rules that look alike wait for somebody to decide — V4 §15's R15.12.
 *
 * §15 verbatim: "do not treat similar rules as identical without review". R15.12's acceptance asks
 * for exactly this shape: "two near-identical rules produces two obligations plus one pending review
 * item; approving the review collapses them into one carrying both provenances, rejecting it leaves
 * two".
 *
 * The two mistakes are symmetrical and both expensive. Merging two rules that are not the same
 * filing hides one of them, which is §4's false clean bill. Leaving two that are the same duplicates
 * the filing, both due on the same day, and filing one leaves the other overdue for ever. A
 * resemblance cannot tell which, so the pair is recorded and a person decides.
 *
 * `RuleMergeBoundaryTest` holds the other half: nothing anywhere merges on a score.
 */
final class RuleMergeReviewTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;

    #[Test]
    public function two_look_alike_rules_produce_two_obligations_and_one_pending_review(): void
    {
        [$general, $sector] = $this->twoLookAlikeRules();

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // Two obligations, because nobody has said they are the same filing. That is the honest
        // starting point: the duplicate is visible, which is what gets it reviewed.
        self::assertSame(
            ['value_added_tax:vat.return.general', 'value_added_tax:vat.return.sector'],
            $this->obligations()->pluck('obligation_key')->sort()->values()->all(),
        );

        [$review, $problems] = $this->reviews()->raise($this->pack(), [
            'canonical_rule_id' => $general->legal_rule_id,
            'candidate_rule_id' => $sector->legal_rule_id,
            'obligation_identity' => 'vat.return.general',
            'basis' => 'Both require the quarterly VAT return; the sector rule restates article 19.',
        ], $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalRuleMergeReview::class, $review);
        self::assertTrue($review->isPending());
        self::assertSame(LegalRuleMergeReview::PERSON, $review->raised_by_kind);

        // And nothing has merged yet. A pending review is a question, not an answer.
        self::assertSame(2, $this->obligations()->count());
    }

    #[Test]
    public function approving_the_review_collapses_them_into_one_carrying_both_provenances(): void
    {
        [$general, $sector] = $this->twoLookAlikeRules();

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
        self::assertSame(2, $this->obligations()->count());

        $review = $this->raised($general, $sector);
        $this->approveMerge($review);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // One open obligation, carrying a line for each rule that asked for it.
        $open = $this->obligations()
            ->where('lifecycle_state', '!=', LegalObligation::CLOSED)
            ->get();

        self::assertCount(1, $open);
        self::assertSame('value_added_tax:vat.return.general', $open[0]->obligation_key);
        self::assertSame(
            [(int) $general->legal_rule_id, (int) $sector->legal_rule_id],
            $open[0]->contributions()->pluck('legal_rule_id')->sort()->values()->all(),
        );

        /*
         * And the obligation recorded under the superseded key is closed with a reason naming the
         * merge — not deleted, and not re-keyed. §9 provides for closure and requires the status to
         * be reproducible; a deleted row reproduces nothing, and re-keying one would say it had
         * always belonged to the other rule.
         */
        $closed = $this->obligations()->where('lifecycle_state', LegalObligation::CLOSED)->get();

        self::assertCount(1, $closed);
        self::assertSame('value_added_tax:vat.return.sector', $closed[0]->obligation_key);
        self::assertStringContainsString('vat.return.general', (string) $closed[0]->closure_reason);
    }

    #[Test]
    public function rejecting_the_review_leaves_two(): void
    {
        [$general, $sector] = $this->twoLookAlikeRules();

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        [$review] = $this->reviews()->raise($this->pack(), [
            'canonical_rule_id' => $general->legal_rule_id,
            'candidate_rule_id' => $sector->legal_rule_id,
            'obligation_identity' => 'vat.return.general',
            'basis' => 'The titles are nearly the same.',
        ], $this->curator());

        self::assertInstanceOf(LegalRuleMergeReview::class, $review);

        [$rejected, $problems] = $this->reviews()->reject(
            $review,
            $this->approver(),
            'The sector return covers a different period and is filed with a different authority.',
        );

        self::assertSame([], $problems);
        self::assertSame(LegalRuleMergeReview::REJECTED, $rejected?->status);

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        // Both filings stand, and neither rule's identity was touched.
        self::assertSame(2, $this->obligations()->count());
        self::assertNull(LegalRule::query()->whereKey($sector->legal_rule_id)->value('obligation_identity'));
    }

    #[Test]
    public function a_rejection_says_why_so_the_next_person_does_not_raise_it_again(): void
    {
        [$general, $sector] = $this->twoLookAlikeRules();
        $review = $this->raised($general, $sector, decide: false);

        [$nothing, $problems] = $this->reviews()->reject($review, $this->approver(), '   ');

        self::assertNull($nothing);
        self::assertSame(['missing:decision_note'], $problems);
        self::assertTrue($review->fresh()?->isPending());
    }

    #[Test]
    public function a_model_may_raise_the_pair_and_is_not_recorded_as_a_person(): void
    {
        // §35: "an AI suggestion is not law". The proposal is welcome and is a proposal — and it
        // must not borrow the signed-in reader's name, which would erase the distinction §7 draws.
        [$general, $sector] = $this->twoLookAlikeRules();

        [$review] = $this->reviews()->raise($this->pack(), [
            'canonical_rule_id' => $general->legal_rule_id,
            'candidate_rule_id' => $sector->legal_rule_id,
            'obligation_identity' => 'vat.return.general',
            'basis' => 'Extracted from both texts: the same form and the same article.',
            'raised_by_kind' => LegalRuleMergeReview::AI_PROPOSED,
        ], $this->curator());

        self::assertInstanceOf(LegalRuleMergeReview::class, $review);
        self::assertTrue($review->wasProposedByAModel());
        self::assertNull($review->raised_by, 'a model names no person');
        self::assertTrue($review->isPending(), 'and decides nothing');
    }

    #[Test]
    public function approving_without_consuming_an_approval_is_refused(): void
    {
        // The whole point of the review. Without the approval there is no second person and no
        // qualified reviewer, and a merge removes a filing from every entity in the jurisdiction.
        [$general, $sector] = $this->twoLookAlikeRules();
        $review = $this->raised($general, $sector, decide: false);

        [$nothing, $problems] = $this->reviews()->approve($review, $this->approver(), 0);

        self::assertNull($nothing);
        self::assertSame(['unknown:approval'], $problems);
        self::assertTrue($review->fresh()?->isPending());
    }

    #[Test]
    public function a_second_review_of_the_same_pair_is_refused_while_one_is_pending(): void
    {
        // Two reviewers reaching opposite decisions about the same pair is worse than one of them
        // being told to wait. Either way round, because the same pair with the roles swapped is the
        // same question.
        [$general, $sector] = $this->twoLookAlikeRules();
        $this->raised($general, $sector, decide: false);

        [$nothing, $problems] = $this->reviews()->raise($this->pack(), [
            'canonical_rule_id' => $sector->legal_rule_id,
            'candidate_rule_id' => $general->legal_rule_id,
            'obligation_identity' => 'vat.return.sector',
            'basis' => 'The same resemblance, noticed again.',
        ], $this->curator());

        self::assertNull($nothing);
        self::assertSame(['a_review_of_this_pair_is_already_pending'], $problems);
    }

    #[Test]
    public function a_rule_is_not_merged_into_itself_and_two_kinds_are_not_one_filing(): void
    {
        [$general] = $this->twoLookAlikeRules();

        [, $itself] = $this->reviews()->raise($this->pack(), [
            'canonical_rule_id' => $general->legal_rule_id,
            'candidate_rule_id' => $general->legal_rule_id,
            'obligation_identity' => 'vat.return.general',
            'basis' => 'It is very like itself.',
        ], $this->curator());

        self::assertContains('a_rule_is_not_merged_into_itself', $itself);

    }

    #[Test]
    public function two_kinds_are_not_one_filing(): void
    {
        /*
         * A filing requirement and a record-keeping duty both produce obligations and are different
         * acts, whatever their titles look like. Merging them would make one vanish into the
         * other's key — and because both are duties, the loss would show as an entity that files on
         * time and keeps no records.
         */
        [$return, $ledger] = $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'title' => 'Quarterly VAT return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => [
                    'key' => 'vat.records',
                    'kind' => RuleOutcome::RECORD_KEEPING,
                    'title' => 'Keep the VAT records',
                ],
                'outcome' => ['years' => 5],
            ],
        ]);

        [$nothing, $problems] = $this->reviews()->raise($this->pack(), [
            'canonical_rule_id' => $return->legal_rule_id,
            'candidate_rule_id' => $ledger->legal_rule_id,
            'obligation_identity' => 'vat.return.general',
            'basis' => 'Both are about the VAT return.',
        ], $this->curator());

        self::assertNull($nothing);
        self::assertSame(['two_kinds_are_not_one_filing'], $problems);
    }

    #[Test]
    public function a_proposal_with_no_basis_is_refused(): void
    {
        // A reviewer being asked to guess is not a review.
        [$general, $sector] = $this->twoLookAlikeRules();

        [, $problems] = $this->reviews()->raise($this->pack(), [
            'canonical_rule_id' => $general->legal_rule_id,
            'candidate_rule_id' => $sector->legal_rule_id,
            'obligation_identity' => 'vat.return.general',
            'basis' => '  ',
        ], $this->curator());

        self::assertContains('missing:basis', $problems);
    }

    #[Test]
    public function a_decided_review_cannot_be_decided_again(): void
    {
        [$general, $sector] = $this->twoLookAlikeRules();
        $review = $this->raised($general, $sector);
        $this->approveMerge($review);

        [$nothing, $problems] = $this->reviews()->reject($review->fresh() ?? $review, $this->approver(), 'Changed my mind.');

        self::assertNull($nothing);
        self::assertSame(['not_pending:'.LegalRuleMergeReview::APPROVED], $problems);
    }

    // -------------------------------------------------------------- on the wire

    #[Test]
    public function raising_a_review_is_refused_without_the_curation_permission(): void
    {
        [$general, $sector] = $this->twoLookAlikeRules();

        $reader = $this->userWith([Permissions::LEGAL_VIEW]);
        app(ScopeSelection::class);
        app(LegalEntityContext::class)->resolve($reader);

        $this->actingAs($reader)
            ->postJson('/api/v1/legal/packs/'.$this->pack()->id.'/merge-reviews', [
                'canonical_rule_id' => $general->legal_rule_id,
                'candidate_rule_id' => $sector->legal_rule_id,
                'obligation_identity' => 'vat.return.general',
                'basis' => 'They look alike.',
            ])
            ->assertForbidden();

        self::assertSame(0, LegalRuleMergeReview::query()->count());
    }

    #[Test]
    public function the_list_says_what_decides_a_merge_and_what_does_not(): void
    {
        [$general, $sector] = $this->twoLookAlikeRules();
        $this->raised($general, $sector, decide: false);

        $reader = $this->userWith([Permissions::LEGAL_VIEW]);
        app(ScopeSelection::class);
        app(LegalEntityContext::class)->resolve($reader);

        $body = $this->actingAs($reader)
            ->getJson('/api/v1/legal/packs/'.$this->pack()->id.'/merge-reviews')
            ->assertOk();

        self::assertCount(1, $body->json('data'));
        self::assertSame(LegalRuleMergeReview::PENDING, $body->json('data.0.status'));
        self::assertSame('vat.return.general', $body->json('data.0.obligation_identity'));
        self::assertNotNull($body->json('data.0.canonical_rule.key'));

        // Said on the wire because it is the rule the endpoint exists to enforce, and a client that
        // showed a merge button beside a resemblance would be reading it the other way round.
        self::assertStringContainsString('reviewer', (string) $body->json('meta.decision_note'));
    }

    #[Test]
    public function the_payload_never_names_a_person_for_a_models_proposal(): void
    {
        [$general, $sector] = $this->twoLookAlikeRules();

        $curator = $this->curator();

        $this->actingAs($curator)
            ->postJson('/api/v1/legal/packs/'.$this->pack()->id.'/merge-reviews', [
                'canonical_rule_id' => $general->legal_rule_id,
                'candidate_rule_id' => $sector->legal_rule_id,
                'obligation_identity' => 'vat.return.general',
                'basis' => 'Extracted from both texts: the same form and the same article.',
                'raised_by_kind' => LegalRuleMergeReview::AI_PROPOSED,
            ])
            ->assertCreated()
            ->assertJsonPath('data.raised_by', null)
            ->assertJsonPath('data.raised_by_kind', LegalRuleMergeReview::AI_PROPOSED);
    }

    // ---------------------------------------------------------------- fixture

    private function reviews(): RuleMergeReviews
    {
        return app(RuleMergeReviews::class);
    }

    /** The pair R15.12 is about: a general VAT return rule and a sector one that restates it. */
    private function twoLookAlikeRules(): array
    {
        $rules = $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'title' => 'Quarterly VAT return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.sector', 'title' => 'Quarterly VAT return (sector)'],
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);

        return $rules;
    }

    /** Raise the review, and optionally leave it pending. */
    private function raised($general, $sector, bool $decide = true): LegalRuleMergeReview
    {
        [$review] = $this->reviews()->raise($this->pack(), [
            'canonical_rule_id' => $general->legal_rule_id,
            'candidate_rule_id' => $sector->legal_rule_id,
            'obligation_identity' => 'vat.return.general',
            'basis' => 'Both require the quarterly VAT return; the sector rule restates article 19.',
        ], $this->curator());

        self::assertInstanceOf(LegalRuleMergeReview::class, $review);

        return $review;
    }

    /**
     * Ask for the decision, approve it, and consume it.
     *
     * Named apart from the harness's own `decide(Approval)`, which approves an approval. This one
     * approves a review, through one.
     */
    private function approveMerge(LegalRuleMergeReview $review): void
    {
        [$approval, $problems] = $this->reviews()->requestDecision($review, $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);

        [$merged, $mergeProblems] = $this->reviews()->approve(
            $review,
            $this->approver(),
            (int) $this->approved($approval)->id,
            'Both restate article 19(1).',
        );

        self::assertSame([], $mergeProblems);
        self::assertSame(LegalRuleMergeReview::APPROVED, $merged?->status);
    }
}
