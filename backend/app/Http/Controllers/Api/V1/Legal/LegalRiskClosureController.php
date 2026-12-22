<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Risk\RiskClosure;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Asking for a risk to be closed, and closing it once somebody else has agreed.
 *
 * The agreeing itself is not here. It is an approval like any other, answered through
 * {@see LegalApprovalController} by a person holding its permission who is not the one who asked.
 */
final class LegalRiskClosureController extends Controller
{
    public function __construct(private readonly RiskClosure $closure) {}

    public function ask(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'close_as' => ['required', 'string', 'in:'.implode(',', RiskVocabulary::CLOSED_STATES)],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        [$approval, $problems] = $this->closure->request(
            $risk,
            (string) $data['close_as'],
            isset($data['note']) ? (string) $data['note'] : null,
            $this->user($request),
        );

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->standing($risk, $request)], 201);
    }

    /**
     * Close it on the approval given.
     *
     * 409 where the evidence or the risk has moved since: what was approved is described beside
     * what is there now, so that the reader can see which of the two they are looking at.
     */
    public function close(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        [$closed, $problems, $conflict] = $this->closure->close($risk, (int) $data['approval_id'], $this->user($request));

        if ($conflict !== null) {
            return response()->json([
                'error' => $conflict['moved'].'_moved',
                'problems' => $problems,
                'details' => RiskProblems::explain($problems),
                'approved' => $conflict['approved'],
                'now' => $conflict['now'],
            ], 409);
        }

        if ($closed === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->standing($closed, $request)]);
    }

    /** @return array<string, mixed> */
    private function standing(LegalRisk $risk, Request $request): array
    {
        $reader = $this->user($request);

        return [
            'legal_risk_id' => (int) $risk->id,
            'remediation_state' => (string) $risk->remediation_state,
            'is_closed' => $risk->isClosed(),
            'closed_at' => $risk->closed_at?->toJSON(),
            ...$this->closure->standing($risk, $reader, RiskDisclosure::visibleTo($reader)),
        ];
    }

    private function belongsTo(LegalRisk $risk, LegalEntity $entity): void
    {
        abort_unless((int) $risk->legal_entity_id === (int) $entity->id, 404);
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'error' => 'unprocessable',
            'problems' => $problems,
            'details' => RiskProblems::explain($problems),
        ], 422);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
