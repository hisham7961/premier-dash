<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\LegalRule;
use App\Models\LegalRuleMergeReview;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only other way two rules come to ask for the same filing — V4 §15's R15.12.
 *
 * §15 verbatim: "do not treat similar rules as identical without review". There are exactly two
 * ways `legal_rules.obligation_identity` is ever written: a curator typed it when the rule was
 * created, or a reviewer approved a proposal here. Nothing merges on a resemblance, a title match
 * or a model's score, and `RuleMergeBoundaryTest` holds the codebase to that from the other side.
 *
 * ## What a review decides, and what it costs
 *
 * Approving one says two rules are the same question. If they are not, one filing disappears from
 * every entity in the jurisdiction — §4's false clean bill, at scale. So the approval carries a
 * second person and a qualified reviewer, unlike activating a single rule version, which says only
 * what one rule requires.
 *
 * Rejecting one changes nothing and costs no approval: a reviewer declining to merge is a reviewer
 * leaving the law as they found it, and making that expensive would push people towards the
 * decision that has consequences.
 *
 * ## What happens to the obligations already recorded
 *
 * Nothing here touches them, and that is deliberate. The canonical rule's obligations keep the key
 * they have — which is why the review names the canonical rule rather than computing it — and the
 * candidate's are closed by {@see ObligationEngine} the next time
 * each entity is evaluated, one entity at a time, inside the walk already authorised for it.
 *
 * Closing them from here would mean writing to every entity's obligations at once, on a permission
 * about curating rules rather than about reading entities. An approval that reached across every
 * legal person in the jurisdiction would be a second kind of authority wearing the same name, and
 * the lazy path gives the same answer with none of it: a superseded obligation is closed with a
 * reason naming the merge, a filed one is left exactly as it is, and nothing is deleted or re-keyed.
 */
final class RuleMergeReviews
{
    public function __construct(private readonly ApprovalGate $approvals) {}

    /**
     * What is wrong with this proposal, or an empty list.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function problemsWith(CountryPack $pack, array $attributes): array
    {
        $problems = [];

        $canonical = $this->ruleIn($pack, $attributes['canonical_rule_id'] ?? null);
        $candidate = $this->ruleIn($pack, $attributes['candidate_rule_id'] ?? null);

        if ($canonical === null) {
            $problems[] = 'unknown:canonical_rule_id';
        }

        if ($candidate === null) {
            $problems[] = 'unknown:candidate_rule_id';
        }

        if ($canonical !== null && $candidate !== null) {
            if ((int) $canonical->id === (int) $candidate->id) {
                // A rule is not alike itself, and "approving" such a review would look like a
                // decision while changing nothing.
                $problems[] = 'a_rule_is_not_merged_into_itself';
            }

            if ($canonical->kind !== $candidate->kind) {
                /*
                 * Two rules of different kinds are not the same filing whatever they look like. A
                 * filing requirement and a record-keeping duty both produce obligations and are
                 * different acts; merging them would make one of them vanish into the other's key.
                 */
                $problems[] = 'two_kinds_are_not_one_filing';
            }
        }

        $identity = $attributes['obligation_identity'] ?? null;

        if (! is_string($identity) || preg_match(RuleOutcome::KEY_SHAPE, $identity) !== 1 || mb_strlen($identity) > 96) {
            $problems[] = 'malformed:obligation_identity';
        }

        $basis = $attributes['basis'] ?? null;

        if (! is_string($basis) || trim($basis) === '') {
            // A proposal with no basis is a reviewer being asked to guess.
            $problems[] = 'missing:basis';
        }

        $kind = $attributes['raised_by_kind'] ?? LegalRuleMergeReview::PERSON;

        if (! is_string($kind) || ! in_array($kind, LegalRuleMergeReview::RAISED_BY_KINDS, true)) {
            $problems[] = 'unknown:raised_by_kind';
        }

        if ($canonical !== null && $candidate !== null && $this->pendingFor($canonical, $candidate) !== null) {
            // Two reviewers reaching opposite decisions about the same pair is worse than one of
            // them being told to wait.
            $problems[] = 'a_review_of_this_pair_is_already_pending';
        }

        return array_values(array_unique($problems));
    }

    /**
     * Raise a proposal that two rules ask for the same filing.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalRuleMergeReview|null, 1: list<string>}
     */
    public function raise(CountryPack $pack, array $attributes, ?User $by): array
    {
        $problems = $this->problemsWith($pack, $attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $kind = (string) ($attributes['raised_by_kind'] ?? LegalRuleMergeReview::PERSON);

        /** @var LegalRuleMergeReview $review */
        $review = LegalRuleMergeReview::query()->create([
            'country_pack_id' => $pack->id,
            'canonical_rule_id' => (int) $attributes['canonical_rule_id'],
            'candidate_rule_id' => (int) $attributes['candidate_rule_id'],
            'obligation_identity' => (string) $attributes['obligation_identity'],
            'basis' => trim((string) $attributes['basis']),
            'raised_by_kind' => $kind,
            // A model's proposal names no person, and must not borrow the signed-in reader's name:
            // §7 keeps a proposal apart from a decision, and a row attributing a model's guess to
            // whoever happened to be looking would erase that distinction.
            'raised_by' => $kind === LegalRuleMergeReview::PERSON ? $by?->id : null,
            'status' => LegalRuleMergeReview::PENDING,
        ]);

        return [$review, []];
    }

    /**
     * What the reviewer is signing: the pair, the identity, and the versions in force.
     *
     * The versions are in the payload because a reviewer approves two rules *as they stand*. An
     * amendment to either between the request and the decision changes what is being merged, and
     * the digest makes that a refusal rather than a surprise.
     *
     * @return array<string, mixed>
     */
    public function payload(LegalRuleMergeReview $review): array
    {
        return [
            'operation' => ApprovalOperation::RULE_MERGE,
            'review_id' => (int) $review->id,
            'country_pack_id' => (int) $review->country_pack_id,
            'canonical_rule_id' => (int) $review->canonical_rule_id,
            'candidate_rule_id' => (int) $review->candidate_rule_id,
            'obligation_identity' => $review->obligation_identity,
            'canonical_version_id' => $this->liveVersionId((int) $review->canonical_rule_id),
            'candidate_version_id' => $this->liveVersionId((int) $review->candidate_rule_id),
        ];
    }

    /**
     * Ask for the decision.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function requestDecision(LegalRuleMergeReview $review, User $by): array
    {
        if (! $review->isPending()) {
            return [null, ['not_pending:'.$review->status]];
        }

        return $this->approvals->request(
            ApprovalOperation::RULE_MERGE,
            $by,
            $this->payload($review),
            jurisdictionId: (int) ($review->pack?->jurisdiction_id ?? 0) ?: null,
            subjectType: LegalRuleMergeReview::class,
            subjectId: (int) $review->id,
            note: $review->basis,
        );
    }

    /**
     * Approve the merge: both rules carry the identity, and the candidate's open obligations close.
     *
     * @return array{0: LegalRuleMergeReview|null, 1: list<string>, 2: list<string>} the review, any
     *                                                                               problems, and
     *                                                                               anything worth
     *                                                                               saying about it
     */
    public function approve(LegalRuleMergeReview $review, User $by, int $approvalId, ?string $note = null): array
    {
        if (! $review->isPending()) {
            return [null, ['not_pending:'.$review->status], []];
        }

        [$consumed, $approvalProblems] = $this->approvals->consume(
            ApprovalOperation::RULE_MERGE,
            $approvalId,
            $by,
            $this->payload($review),
            reference: 'rule_merge_review:'.$review->id,
        );

        if ($consumed === null) {
            return [null, $approvalProblems, []];
        }

        $notices = [];

        DB::transaction(function () use ($review, $by, $consumed, $note, &$notices): void {
            $canonical = $review->canonicalRule;
            $candidate = $review->candidateRule;

            if (! $canonical instanceof LegalRule || ! $candidate instanceof LegalRule) {
                // Checked inside the transaction, because `problemsWith` ran when the review was
                // raised and a rule can be removed between then and the decision.
                $notices[] = 'a_rule_named_by_this_review_is_no_longer_on_record';

                return;
            }

            /*
             * The one write of `obligation_identity` outside a curator's own hand. Both rules carry
             * it: the canonical rule may have had none, in which case its obligations were keyed
             * under its own key and the identity is chosen to match, and the candidate's change is
             * what makes the merge.
             */
            foreach ([$canonical, $candidate] as $rule) {
                if ($rule->obligation_identity !== $review->obligation_identity) {
                    $rule->forceFill(['obligation_identity' => $review->obligation_identity])->save();
                }
            }

            $review->forceFill([
                'status' => LegalRuleMergeReview::APPROVED,
                'approval_id' => $consumed->id,
                'decided_by' => $by->id,
                'decided_at' => CarbonImmutable::now(),
                'decision_note' => $note,
            ])->save();
        });

        return [$review->fresh(), [], $notices];
    }

    /**
     * Reject the merge. Nothing changes, and that is the point.
     *
     * No approval: a reviewer declining to merge is leaving the law as they found it, and making
     * that cost dual control would push people towards the decision that has consequences.
     *
     * @return array{0: LegalRuleMergeReview|null, 1: list<string>}
     */
    public function reject(LegalRuleMergeReview $review, User $by, string $note): array
    {
        if (! $review->isPending()) {
            return [null, ['not_pending:'.$review->status]];
        }

        if (trim($note) === '') {
            // Why two rules are *not* the same filing is the most useful thing in this table: the
            // next person to notice the resemblance reads it instead of raising the pair again.
            return [null, ['missing:decision_note']];
        }

        $review->forceFill([
            'status' => LegalRuleMergeReview::REJECTED,
            'decided_by' => $by->id,
            'decided_at' => CarbonImmutable::now(),
            'decision_note' => trim($note),
        ])->save();

        return [$review->fresh(), []];
    }

    /**
     * Withdraw a proposal nobody has decided — a curator taking back their own suggestion.
     *
     * @return array{0: LegalRuleMergeReview|null, 1: list<string>}
     */
    public function withdraw(LegalRuleMergeReview $review, User $by, ?string $note = null): array
    {
        if (! $review->isPending()) {
            return [null, ['not_pending:'.$review->status]];
        }

        $review->forceFill([
            'status' => LegalRuleMergeReview::WITHDRAWN,
            'decided_by' => $by->id,
            'decided_at' => CarbonImmutable::now(),
            'decision_note' => $note,
        ])->save();

        return [$review->fresh(), []];
    }

    private function ruleIn(CountryPack $pack, mixed $id): ?LegalRule
    {
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return null;
        }

        return LegalRule::query()
            ->where('country_pack_id', $pack->id)
            ->whereKey((int) $id)
            ->first();
    }

    private function pendingFor(LegalRule $canonical, LegalRule $candidate): ?LegalRuleMergeReview
    {
        return LegalRuleMergeReview::query()
            ->where('status', LegalRuleMergeReview::PENDING)
            ->where(function ($query) use ($canonical, $candidate): void {
                $query
                    ->where(fn ($q) => $q
                        ->where('canonical_rule_id', $canonical->id)
                        ->where('candidate_rule_id', $candidate->id))
                    // Either way round: the same pair proposed with the roles swapped is the same
                    // question, and letting both stand is how two reviewers disagree about it.
                    ->orWhere(fn ($q) => $q
                        ->where('canonical_rule_id', $candidate->id)
                        ->where('candidate_rule_id', $canonical->id));
            })
            ->first();
    }

    private function liveVersionId(int $ruleId): ?int
    {
        $id = LegalRuleVersion::query()
            ->where('legal_rule_id', $ruleId)
            ->where('status', LegalRuleVersion::ACTIVE)
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
