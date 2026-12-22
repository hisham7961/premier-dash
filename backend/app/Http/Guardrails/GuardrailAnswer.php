<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Guardrails\GuardrailOutcome;
use App\Models\Approval;
use App\Models\LegalGuardrailDecision;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the person at the other end is told.
 *
 * A stop is not a 403. Nothing is wrong with who they are: a policy spoke, and it is named, with the
 * rule it rests on and whether anybody has been asked. What was found on record is not in here. It
 * is behind the decision, for people who may read the registers.
 */
final class GuardrailAnswer
{
    public const HELD = 'guardrail_held';

    public const BLOCKED = 'guardrail_blocked';

    public const HEADER_EFFECT = 'X-Guardrail-Effect';

    public const HEADER_DECISION = 'X-Guardrail-Decision';

    /** Percent-encoded: a header holds no Arabic of its own. */
    public const HEADER_MESSAGE = 'X-Guardrail-Message';

    public static function stopped(GuardrailOutcome $outcome, ?User $reader): JsonResponse
    {
        /** @var LegalGuardrailDecision $decision */
        $decision = $outcome->governing();
        $approval = $outcome->approval();
        $held = $decision->effect === LegalGuardrailDecision::HELD;
        $policy = $decision->trace['policy'] ?? [];

        $reason = ['en' => (string) $decision->reason_en, 'ar' => (string) $decision->reason_ar];

        if ($approval?->status === Approval::REJECTED) {
            foreach ($reason as $locale => $sentence) {
                $reason[$locale] = $sentence.' '.__('guardrails.release_turned_down', [], $locale);
            }
        }

        return response()->json([
            'error' => $held ? self::HELD : self::BLOCKED,
            'message' => $reason[app()->getLocale() === 'ar' ? 'ar' : 'en'],
            'guardrail' => [
                'decision_id' => (int) $decision->id,
                'effect' => (string) $decision->effect,
                'operation' => (string) $decision->operation,
                'reason_en' => $reason['en'],
                'reason_ar' => $reason['ar'],
                'policy' => [
                    'title' => $policy['title'] ?? null,
                    'title_ar' => $policy['title_ar'] ?? null,
                    'version_number' => $policy['version_number'] ?? null,
                ],
                'rule_version' => $decision->trace['rule_version']['label'] ?? null,
                'release' => $approval === null ? null : [
                    'approval_id' => (int) $approval->id,
                    'state' => $approval->status === Approval::PENDING ? 'waiting' : 'turned_down',
                    'asked_at' => $approval->requested_at?->toIso8601String(),
                    'decided_at' => $approval->decided_at?->toIso8601String(),
                ],
                // Whether a link to the decision would open for them.
                'may_open' => $reader?->hasPermission(Permissions::LEGAL_VIEW) ?? false,
            ],
        ], $held ? Response::HTTP_CONFLICT : Response::HTTP_LOCKED);
    }

    /** Advice travels beside the answer, because the answer belongs to whoever wrote it. */
    public static function advise(Response $response, GuardrailOutcome $outcome): Response
    {
        $decision = $outcome->governing();

        if ($outcome->warned() && $decision !== null) {
            $response->headers->set(self::HEADER_EFFECT, (string) $decision->effect);
            $response->headers->set(self::HEADER_DECISION, (string) $decision->id);
            $response->headers->set(self::HEADER_MESSAGE, rawurlencode(
                (string) (app()->getLocale() === 'ar' ? $decision->reason_ar : $decision->reason_en),
            ));
        }

        return $response;
    }
}
