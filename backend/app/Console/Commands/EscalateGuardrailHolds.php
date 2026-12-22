<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Guardrails\DecisionDesk;
use App\Jobs\EscalateGuardrailHold;
use Illuminate\Console\Command;

/**
 * Find the held operations nobody has answered in the time their policy gives, and queue one
 * escalation each.
 *
 * It releases nothing and refuses nothing. An operation goes on waiting; more people know.
 */
final class EscalateGuardrailHolds extends Command
{
    protected $signature = 'premier:escalate-guardrail-holds {--dry-run : Count them and queue nothing}';

    protected $description = 'Put held operations nobody has answered in front of more people';

    public function handle(DecisionDesk $desk, CompanyContext $context): int
    {
        // A schedule has no reader, so under the scope there would be nothing to find.
        $waiting = $context->runUnscoped(static fn (): array => $desk->waitingTooLong());

        if (! $this->option('dry-run')) {
            foreach ($waiting as $hold) {
                EscalateGuardrailHold::dispatch($hold['id'], $hold['company_id'], $hold['legal_entity_id']);
            }
        }

        $this->info(sprintf($this->option('dry-run') ? '%d held operations have waited too long.' : '%d held operations queued for escalation.', count($waiting)));

        return self::SUCCESS;
    }
}
