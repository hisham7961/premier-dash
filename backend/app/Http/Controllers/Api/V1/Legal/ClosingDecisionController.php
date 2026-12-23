<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingExceptions;
use App\Domain\Legal\Closing\ClosingExplanations;
use App\Domain\Legal\Closing\ClosingProblems;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingReviewers;
use App\Http\Controllers\Controller;
use App\Http\Support\BothDigests;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The part of a close that belongs to whoever puts their name to it: naming the reviewer, answering
 * for what the checks found, asking that something be accepted as missing, recording the review and
 * giving or refusing the final approval.
 *
 * Every decision goes through the shared approval gate with the digest the person was looking at. A
 * period that has moved since answers 409, so the screen can say "this changed" instead of "no".
 */
class ClosingDecisionController extends Controller
{
    /** The decision keys a client sends. */
    private const DECISIONS = ['approve', 'refuse'];

    public function __construct(
        private readonly ClosingReadiness $readiness,
        private readonly ClosingReviewers $reviewers,
        private readonly ClosingExplanations $explanations,
        private readonly ApprovalGate $gate,
    ) {}

    /** Everybody who can read this period's figures, for the person choosing a reviewer. */
    public function reviewers(ClosingPeriod $period): JsonResponse
    {
        return response()->json(['data' => $this->reviewers->candidates($period)]);
    }

    public function assignReviewer(Request $request, ClosingPeriod $period): JsonResponse
    {
        $data = $request->validate(['reviewer_id' => ['present', 'nullable', 'integer']]);

        [$row, $problems] = $this->reviewers->assign(
            $period,
            $data['reviewer_id'] === null ? null : (int) $data['reviewer_id'],
            $this->user($request),
        );

        return $row === null ? $this->refused($problems) : $this->readinessOf($row, $request);
    }

    /** Say why something a check found is right as it stands. */
    public function explain(Request $request, ClosingPeriod $period, string $check): JsonResponse
    {
        $data = $request->validate([
            'finding_digest' => ['required', 'string', 'size:64'],
            'explanation' => ['required', 'string', 'max:4000'],
        ]);

        [$row, $problems] = $this->explanations->explain(
            $period,
            $check,
            (string) $data['finding_digest'],
            (string) $data['explanation'],
            $this->user($request),
        );

        return $row === null ? $this->refused($problems) : $this->readinessOf($period, $request);
    }

    public function withdrawExplanation(Request $request, ClosingPeriod $period, string $check): JsonResponse
    {
        [$done, $problems] = $this->explanations->withdraw($period, $check, $this->user($request));

        return $done ? $this->readinessOf($period, $request) : $this->refused($problems);
    }

    /**
     * Ask two approvers to accept that something is missing. Nothing is lifted until both have.
     *
     * It is answered where every other request is, on the shared approval gate.
     */
    public function askException(Request $request, ClosingPeriod $period, ClosingExceptions $exceptions): JsonResponse
    {
        $data = $request->validate([
            // What the person was looking at, so that nobody asks about something that has changed.
            'hold_digest' => ['required', 'string', 'size:64'],
            'because' => ['required', 'string', 'max:4000'],
            'until' => ['required', 'date_format:Y-m-d'],
        ]);

        [$row, $problems] = $exceptions->ask(
            $period,
            (string) $data['hold_digest'],
            (string) $data['because'],
            CarbonImmutable::parse((string) $data['until']),
            $this->user($request),
        );

        return $row === null ? $this->refused($problems) : $this->readinessOf($period, $request, 201);
    }

    /** Record the accountant's review: the reviewer named on the period, or whoever may review any. */
    public function decideReview(Request $request, ClosingPeriod $period): JsonResponse
    {
        return $this->decide($request, $period, ClosingApproval::REVIEW);
    }

    public function decideApproval(Request $request, ClosingPeriod $period): JsonResponse
    {
        return $this->decide($request, $period, ClosingApproval::APPROVE);
    }

    private function decide(Request $request, ClosingPeriod $period, string $stage): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'string', 'in:'.implode(',', self::DECISIONS)],
            'seen_digest' => ['required', 'string', 'size:64'],
            'qualification' => ['sometimes', 'nullable', 'string', 'max:255'],
            // Whoever gets the work back is owed the reason.
            'note' => ['required_if:decision,refuse', 'nullable', 'string', 'max:2000'],
        ]);

        $waiting = ClosingApproval::waitingOn($period, $stage);

        if (! $waiting instanceof Approval) {
            return $this->refused(['nothing_waiting']);
        }

        [$decided, $problems] = $data['decision'] === 'approve'
            ? $this->gate->approve(
                (int) $waiting->id,
                $this->user($request),
                (string) $data['seen_digest'],
                $data['note'] ?? null,
                $data['qualification'] ?? null,
            )
            : $this->gate->reject((int) $waiting->id, $this->user($request), (string) $data['seen_digest'], $data['note'] ?? null);

        return $decided === null
            ? BothDigests::beside($this->refused($problems), (string) $data['seen_digest'], (string) $waiting->payload_digest)
            : $this->readinessOf($period, $request);
    }

    private function readinessOf(ClosingPeriod $period, Request $request, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->readiness->readFor($period->fresh() ?? $period, $this->user($request))], $status);
    }

    /**
     * 409 where the person was looking at something that has changed: nothing is wrong with what
     * they asked, and the answer is to look again. 403 where it is not theirs to decide.
     *
     * @param  list<string>  $problems
     */
    private function refused(array $problems): JsonResponse
    {
        $said = ['problems' => $problems, 'details' => ClosingProblems::explain($problems)];

        if (in_array('not_permitted', $problems, true)) {
            return response()->json(['error' => 'forbidden', ...$said], 403);
        }

        if (array_intersect($problems, ['digest_mismatch', 'state_moved', 'finding_changed', 'hold_gone']) !== []) {
            return response()->json(['error' => 'conflict', ...$said], 409);
        }

        return response()->json(['error' => 'unprocessable', ...$said], 422);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
