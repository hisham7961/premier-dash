<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Risk\ConditionWords;
use App\Domain\Legal\Risk\RiskConditions;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Risk\RiskRegister;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Which approved rule a risk breaks, and whether each of its conditions is met.
 *
 * Nobody sends a condition or what it came to. Both come from the rule and from what is on record
 * about the company, so that what no one has recorded cannot arrive here as settled.
 */
final class LegalRiskRuleController extends Controller
{
    public function __construct(
        private readonly RiskConditions $conditions,
        private readonly RiskRegister $register,
        private readonly ConditionWords $words,
    ) {}

    /** The approved rules of the risk's place on the day it happened, and what each asks a person. */
    public function index(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'happened_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        return response()->json([
            'data' => $this->conditions->rulesFor(
                $risk,
                isset($data['jurisdiction_id']) ? (int) $data['jurisdiction_id'] : null,
                $data['happened_on'] ?? null,
            ),
            'meta' => ['legal_risk_id' => (int) $risk->id],
        ]);
    }

    /** Name the rule, or look again at the one it names. */
    public function update(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        $data = $request->validate([
            'legal_rule_version_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'happened_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'answers' => ['sometimes', 'nullable', 'array', 'max:60'],
        ]);

        [$named, $problems] = $this->register->nameRule($risk, $data, $this->user($request));

        if ($named === null) {
            return response()->json([
                'error' => 'unprocessable',
                'problems' => $problems,
                'details' => RiskProblems::explain($problems),
            ], 422);
        }

        return response()->json([
            'data' => RiskConditions::shown($named, RiskDisclosure::visibleTo($this->user($request)), $this->words),
        ]);
    }

    private function belongsTo(LegalRisk $risk, LegalEntity $entity): void
    {
        abort_unless((int) $risk->legal_entity_id === (int) $entity->id, 404);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
