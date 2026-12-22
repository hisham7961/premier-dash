<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Guardrails\DecisionDesk;
use App\Domain\Legal\Guardrails\GuardrailVocabulary;
use App\Http\Controllers\Controller;
use App\Http\Guardrails\GuardrailPresenter;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailRelease;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What somebody with the authority may do about an operation that was stopped, beyond agreeing to
 * it once.
 *
 * Agreeing once is an ordinary approval and is given where every other approval is. These are the
 * three that last: an override, a correction and an emergency release. Each takes a written reason
 * and an end, and none of them edits the decision.
 */
final class GuardrailReleaseController extends Controller
{
    public function __construct(
        private readonly DecisionDesk $desk,
        private readonly GuardrailPresenter $present,
    ) {}

    /** The decision was right, and this person may go ahead anyway until a stated time. */
    public function override(Request $request, LegalGuardrailDecision $decision): JsonResponse
    {
        [$reason, $until] = $this->said($request);

        [$release, $problems] = $this->desk->override($decision, $request->user(), $reason, $until);

        return $release === null ? $this->refused($problems) : response()->json($this->given($release), 201);
    }

    /** The decision was wrong. Everybody may go ahead, and the record behind it goes on somebody's list. */
    public function correct(Request $request, LegalGuardrailDecision $decision): JsonResponse
    {
        [$reason, $until] = $this->said($request);

        [$release, $problems, $task] = $this->desk->correct($decision, $request->user(), $reason, $until);

        return $release === null
            ? $this->refused($problems)
            : response()->json($this->given($release) + ['task_id' => $task === null ? null : (int) $task->id], 201);
    }

    /** The check could not be made, and somebody has looked by hand. */
    public function releaseInAnEmergency(Request $request, LegalGuardrailDecision $decision): JsonResponse
    {
        [$reason, $until] = $this->said($request);

        [$release, $problems] = $this->desk->releaseInAnEmergency($decision, $request->user(), $reason, $until);

        return $release === null ? $this->refused($problems) : response()->json($this->given($release), 201);
    }

    /** End a release before its time. */
    public function revoke(Request $request, LegalGuardrailRelease $release): JsonResponse
    {
        $asked = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        [$ended, $problems] = $this->desk->revoke($release, $request->user(), $asked['reason']);

        return $ended === null ? $this->refused($problems) : response()->json($this->given($ended));
    }

    /** Put a hold nobody has answered in front of more people. */
    public function escalate(Request $request, LegalGuardrailDecision $decision): JsonResponse
    {
        [$task, $problems] = $this->desk->escalate($decision, $request->user());

        return $task === null
            ? $this->refused($problems)
            : response()->json(['data' => ['decision_id' => (int) $decision->id, 'task_id' => (int) $task->id]]);
    }

    /**
     * The reason in somebody's own words, and when it ends.
     *
     * In hours from now and not as a date: the person deciding thinks "until tomorrow", and a clock
     * time crosses three time zones here before it reaches the record.
     *
     * @return array{0: string, 1: CarbonImmutable}
     */
    private function said(Request $request): array
    {
        $asked = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'hours' => ['required', 'integer', 'min:1', 'max:8760'],
        ]);

        return [(string) $asked['reason'], CarbonImmutable::now()->addHours((int) $asked['hours'])];
    }

    /** @return array<string, mixed> */
    private function given(LegalGuardrailRelease $release): array
    {
        $release->load(['granter:id,name', 'holder:id,name', 'revoker:id,name']);

        return ['data' => $this->present->release($release) + ['decision_id' => (int) $release->legal_guardrail_decision_id]];
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'error' => 'unprocessable',
            'message' => GuardrailVocabulary::problemsInWords($problems, app()->getLocale()) ?: __('guardrails.release_rejected'),
            'problems' => $problems,
            'explanations' => array_map(static fn (string $problem): array => ['key' => $problem] + GuardrailVocabulary::problem($problem), $problems),
        ], 422);
    }
}
