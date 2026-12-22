<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Guardrails\DecisionDesk;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalGuardrailDecision;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Put one unanswered hold on somebody's list.
 *
 * Asks again whether it has been answered: it may have been between the list being made and this
 * running, and work opened for something already decided is worse than none.
 */
final class EscalateGuardrailHold implements LegalWork, ShouldQueue
{
    use Queueable;

    /** Asking twice opens one piece of work, so it is tried again. */
    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [60];

    public int $timeout = 60;

    /** A decision is about one company or about one legal entity, and it was queued with that one. */
    public function __construct(
        public readonly int $decisionId,
        public readonly ?int $companyId,
        public readonly ?int $legalEntityId,
    ) {
        $this->onQueue('legal');
    }

    public function handle(DecisionDesk $desk, CompanyContext $companies, LegalEntityContext $entities): void
    {
        $look = function () use ($desk): void {
            $decision = LegalGuardrailDecision::query()->find($this->decisionId);

            if ($decision instanceof LegalGuardrailDecision) {
                $desk->escalate($decision);
            }
        };

        // The queue runs as nobody, and what is read here is only what the decision is about: under
        // no scope at all the approval that answered it would be invisible.
        match (true) {
            $this->legalEntityId !== null => $entities->runOnly($this->legalEntityId, $look),
            $this->companyId !== null => $companies->runOver([$this->companyId], $look),
            default => null,
        };
    }

    /** The hold stands and still waits for an answer. The next hourly look asks for this again. */
    public function failed(?Throwable $e): void
    {
        Log::warning('legal.guardrail_hold_not_passed_on', [
            'legal_guardrail_decision_id' => $this->decisionId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
