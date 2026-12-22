<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Status\EvidenceRegister;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForAnObligation;
use App\Http\Controllers\Controller;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Deciding on a piece of evidence, and holding it.
 *
 * The decision goes through the approval gate and the status follows it. Nothing here takes a
 * status: a caller says what the evidence is worth, and what that makes the duty is worked out.
 */
final class ObligationEvidenceController extends Controller
{
    use AnswersForAnObligation;

    public function __construct(private readonly EvidenceRegister $register) {}

    public function accept(Request $request, int $obligation, int $evidence): JsonResponse
    {
        $note = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']])['note'] ?? null;

        return $this->decide($request, $obligation, $evidence, fn (LegalObligationEvidence $row, User $by): array => $this->register->accept($row, $by, $note));
    }

    public function reject(Request $request, int $obligation, int $evidence): JsonResponse
    {
        $reason = $this->reason($request);

        return $this->decide($request, $obligation, $evidence, fn (LegalObligationEvidence $row, User $by): array => $this->register->reject($row, $by, $reason));
    }

    public function withdraw(Request $request, int $obligation, int $evidence): JsonResponse
    {
        $reason = $this->reason($request);

        return $this->decide($request, $obligation, $evidence, fn (LegalObligationEvidence $row, User $by): array => $this->register->withdraw($row, $by, $reason));
    }

    public function hold(Request $request, int $obligation, int $evidence): JsonResponse
    {
        $reason = $this->reason($request);

        return $this->decide($request, $obligation, $evidence, fn (LegalObligationEvidence $row, User $by): array => $this->register->hold($row, $by, true, $reason));
    }

    public function release(Request $request, int $obligation, int $evidence): JsonResponse
    {
        $reason = $this->reason($request);

        return $this->decide($request, $obligation, $evidence, fn (LegalObligationEvidence $row, User $by): array => $this->register->hold($row, $by, false, $reason));
    }

    /** @param  Closure(LegalObligationEvidence, User): array{0: ?LegalObligationEvidence, 1: list<string>}  $act */
    private function decide(Request $request, int $obligation, int $evidence, Closure $act): JsonResponse
    {
        $row = $this->obligation($obligation)?->evidence()->whereKey($evidence)->first();

        if (! $row instanceof LegalObligationEvidence) {
            return $this->notThere();
        }

        /** @var User $by */
        $by = $request->user();
        [$decided, $problems] = $act($row, $by);

        return $decided instanceof LegalObligationEvidence
            ? response()->json(['data' => ['evidence_id' => (int) $decided->id, 'review_state' => $decided->review_state, 'legal_hold' => $decided->legal_hold] + $this->standing($obligation)])
            : $this->refused($problems);
    }

    private function reason(Request $request): string
    {
        return (string) $request->validate(['reason' => ['required', 'string', 'min:3', 'max:2000']])['reason'];
    }
}
