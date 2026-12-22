<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Rules\RuleMergeReviews;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPack;
use App\Models\LegalRule;
use App\Models\LegalRuleMergeReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Proposals that two rules ask for the same filing — V4 §15's R15.12.
 *
 * §15: "do not treat similar rules as identical without review". Raising one is a curation act and
 * sits with the rest of pack curation; deciding one is an approval and sits behind
 * `legal.approve_rules` and a password reconfirmation, because approving removes a filing from
 * every entity in the jurisdiction at once.
 *
 * Rejecting needs no reconfirmation and no approval: a reviewer declining to merge leaves the law
 * as they found it, and making that expensive would push people towards the decision that has
 * consequences.
 */
final class RuleMergeReviewController extends Controller
{
    public function __construct(
        private readonly RuleMergeReviews $reviews,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request, int $pack): JsonResponse
    {
        $row = CountryPack::query()->whereKey($pack)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_not_found')], 404);
        }

        $status = (string) $request->query('status', '');

        $reviews = LegalRuleMergeReview::query()
            ->where('country_pack_id', $row->id)
            ->when(
                in_array($status, LegalRuleMergeReview::STATUSES, true),
                fn ($q) => $q->where('status', $status),
            )
            ->with([
                'canonicalRule:id,key,obligation_identity,kind,title,title_ar',
                'candidateRule:id,key,obligation_identity,kind,title,title_ar',
                'raiser:id,name',
                'decider:id,name',
                'approval:id,status',
            ])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $reviews->map(fn (LegalRuleMergeReview $review): array => $this->present($review))->all(),
            'meta' => [
                'statuses' => LegalRuleMergeReview::STATUSES,
                'raised_by_kinds' => LegalRuleMergeReview::RAISED_BY_KINDS,
                // Said on the wire because it is the rule this whole endpoint exists to enforce, and
                // a client that showed a "merge" button beside a resemblance would be reading it
                // the other way round.
                'decision_note' => __('legal.rule_merge_needs_a_review'),
            ],
        ]);
    }

    public function store(Request $request, int $pack): JsonResponse
    {
        $row = CountryPack::query()->whereKey($pack)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_not_found')], 404);
        }

        $data = $request->validate([
            'canonical_rule_id' => ['required', 'integer'],
            'candidate_rule_id' => ['required', 'integer'],
            'obligation_identity' => ['required', 'string', 'max:96'],
            'basis' => ['required', 'string', 'max:4000'],
            // A client may say a model noticed the pair. It changes who is recorded as raising it
            // and changes nothing about who may decide it.
            'raised_by_kind' => ['sometimes', 'string', 'max:16'],
        ]);

        [$review, $problems] = $this->reviews()->raise($row, $data, $request->user());

        if ($review === null) {
            return response()->json(
                ['message' => __('legal.rule_merge_review_rejected'), 'problems' => $problems, 'details' => Refusal::sentences($problems, 'legal_rules')],
                422,
            );
        }

        $this->audit->log('legal.rule_merge_review.raised', $review, [], [
            'country_pack_id' => (int) $review->country_pack_id,
            'canonical_rule_id' => (int) $review->canonical_rule_id,
            'candidate_rule_id' => (int) $review->candidate_rule_id,
            'raised_by_kind' => $review->raised_by_kind,
        ], $request->user());

        return response()->json(['data' => $this->present($review->fresh() ?? $review)], 201);
    }

    public function requestDecision(Request $request, int $pack, int $review): JsonResponse
    {
        $row = $this->reviewIn($pack, $review);

        if ($row === null) {
            return response()->json(['message' => __('legal.rule_merge_review_not_found')], 404);
        }

        [$approval, $problems] = $this->reviews()->requestDecision($row, $request->user());

        if ($approval === null) {
            return response()->json(
                ['message' => __('legal.rule_merge_review_rejected'), 'problems' => $problems, 'details' => Refusal::sentences($problems, 'legal_rules')],
                422,
            );
        }

        return response()->json(['data' => ['approval_id' => (int) $approval->id]], 202);
    }

    public function approve(Request $request, int $pack, int $review): JsonResponse
    {
        $row = $this->reviewIn($pack, $review);

        if ($row === null) {
            return response()->json(['message' => __('legal.rule_merge_review_not_found')], 404);
        }

        $data = $request->validate([
            'approval_id' => ['required', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$merged, $problems, $notices] = $this->reviews()->approve(
            $row,
            $request->user(),
            (int) $data['approval_id'],
            $data['note'] ?? null,
        );

        if ($merged === null) {
            return response()->json(
                ['message' => __('legal.rule_merge_review_rejected'), 'problems' => $problems, 'details' => Refusal::sentences($problems, 'legal_rules')],
                422,
            );
        }

        $this->audit->log('legal.rule_merge_review.approved', $merged, [], [
            'canonical_rule_id' => (int) $merged->canonical_rule_id,
            'candidate_rule_id' => (int) $merged->candidate_rule_id,
            'obligation_identity' => $merged->obligation_identity,
        ], $request->user());

        return response()->json([
            'data' => $this->present($merged),
            'meta' => [
                'notices' => $notices,
                // The obligations already recorded under the superseded key are closed by the next
                // evaluation of each entity, one entity at a time. Said here so a reader does not
                // expect the list to change the moment they approve.
                'closes_on_next_evaluation' => true,
            ],
        ]);
    }

    public function reject(Request $request, int $pack, int $review): JsonResponse
    {
        $row = $this->reviewIn($pack, $review);

        if ($row === null) {
            return response()->json(['message' => __('legal.rule_merge_review_not_found')], 404);
        }

        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);

        [$rejected, $problems] = $this->reviews()->reject($row, $request->user(), (string) $data['note']);

        if ($rejected === null) {
            return response()->json(
                ['message' => __('legal.rule_merge_review_rejected'), 'problems' => $problems, 'details' => Refusal::sentences($problems, 'legal_rules')],
                422,
            );
        }

        $this->audit->log('legal.rule_merge_review.rejected', $rejected, [], [], $request->user());

        return response()->json(['data' => $this->present($rejected)]);
    }

    public function withdraw(Request $request, int $pack, int $review): JsonResponse
    {
        $row = $this->reviewIn($pack, $review);

        if ($row === null) {
            return response()->json(['message' => __('legal.rule_merge_review_not_found')], 404);
        }

        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']]);

        [$withdrawn, $problems] = $this->reviews()->withdraw($row, $request->user(), $data['note'] ?? null);

        if ($withdrawn === null) {
            return response()->json(
                ['message' => __('legal.rule_merge_review_rejected'), 'problems' => $problems, 'details' => Refusal::sentences($problems, 'legal_rules')],
                422,
            );
        }

        $this->audit->log('legal.rule_merge_review.withdrawn', $withdrawn, [], [], $request->user());

        return response()->json(['data' => $this->present($withdrawn)]);
    }

    private function reviews(): RuleMergeReviews
    {
        return $this->reviews;
    }

    private function reviewIn(int $pack, int $review): ?LegalRuleMergeReview
    {
        return LegalRuleMergeReview::query()
            ->where('country_pack_id', $pack)
            ->whereKey($review)
            ->first();
    }

    /** @return array<string, mixed> */
    private function present(LegalRuleMergeReview $review): array
    {
        return [
            'id' => (int) $review->id,
            'country_pack_id' => (int) $review->country_pack_id,
            'canonical_rule' => $this->presentRule($review->canonicalRule),
            'candidate_rule' => $this->presentRule($review->candidateRule),
            'obligation_identity' => $review->obligation_identity,
            'basis' => $review->basis,
            'raised_by_kind' => $review->raised_by_kind,
            // Null for a model's proposal, and deliberately not the reader who was looking at the
            // time: §7 keeps a proposal apart from a decision.
            'raised_by' => $review->raiser?->name,
            'status' => $review->status,
            'approval_id' => $review->approval_id === null ? null : (int) $review->approval_id,
            'approval' => $review->approval?->only(['id', 'status']),
            'decided_by' => $review->decider?->name,
            'decided_at' => $review->decided_at?->toJSON(),
            'decision_note' => $review->decision_note,
        ];
    }

    /** @return array<string, mixed>|null */
    private function presentRule(?LegalRule $rule): ?array
    {
        return $rule === null ? null : [
            'id' => (int) $rule->id,
            'key' => $rule->key,
            'obligation_identity' => $rule->obligation_identity,
            'kind' => $rule->kind,
            'title' => $rule->title,
            'title_ar' => $rule->title_ar,
        ];
    }
}
