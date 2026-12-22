<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Guardrails\DecisionDesk;
use App\Models\LegalGuardrailDecision;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Put one unanswered hold on somebody's list.
 *
 * Asks again whether it has been answered: it may have been between the list being made and this
 * running, and work opened for something already decided is worse than none.
 */
final class EscalateGuardrailHold implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $decisionId,
        public readonly ?int $legalEntityId,
    ) {
        $this->onQueue('default');
    }

    public function handle(DecisionDesk $desk, CompanyContext $context): void
    {
        // The queue runs as nobody. What is read and written here is one decision, the answers to
        // it and the task about it, and the decision must still be about the entity it was queued for.
        $context->runUnscoped(function () use ($desk): void {
            $decision = LegalGuardrailDecision::query()
                ->whereKey($this->decisionId)
                ->where('legal_entity_id', $this->legalEntityId)
                ->first();

            if ($decision !== null) {
                $desk->escalate($decision);
            }
        });
    }
}
