<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Models\LegalGuardrailDecision;
use Closure;

/**
 * The compliance guardrails, asked before the assistant reads anything for somebody.
 *
 * What a release covers is one use of one tool by one person. The arguments are not part of it: the
 * model writes them afresh each time, so a release bound to them could never be used.
 *
 * The model is told that a policy stopped it and nothing about which. A policy's title is the
 * owner's own words, and the reason belongs to the reader, who finds it with the decision.
 */
final class GuardrailToolGuard implements ToolGuard
{
    public function __construct(private readonly GuardrailGate $gate) {}

    public function around(string $tool, ToolContext $context, array $legalEntityIds, Closure $lookup): ToolResult
    {
        [$outcome, $result] = $this->gate->run(new GuardrailAttempt(
            operation: GuardedOperation::TOOL_CALL,
            actor: $context->user,
            companyIds: $context->companyIds(),
            legalEntityIds: $legalEntityIds,
            subjectKey: 'tool:'.$tool,
            summary: ['tool' => $tool],
            madeBy: GuardrailAttempt::ASSISTANT,
        ), $lookup);

        if ($result instanceof ToolResult) {
            return $result;
        }

        throw $outcome->effect === LegalGuardrailDecision::HELD ? ToolRefused::held() : ToolRefused::blocked();
    }
}
