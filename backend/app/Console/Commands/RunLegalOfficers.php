<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Officer\OfficerMandates;
use App\Jobs\RunLegalOfficer;
use App\Models\LegalOfficerMandate;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Queue the legal officer's turn for each entity whose hour has come, on that entity's own clock.
 *
 * It only chooses. Whether the leave still stands and whether whoever gave it still may is asked by the
 * job at each step, and so is whether somebody else already has the turn.
 */
final class RunLegalOfficers extends Command
{
    protected $signature = 'premier:run-legal-officer {--entity= : only this legal entity}';

    protected $description = 'Queue the legal officer for every legal entity whose turn has come';

    public function handle(LegalEntityContext $context, OfficerMandates $mandates, CapabilityStates $parts): int
    {
        $now = CarbonImmutable::now();
        $only = $this->option('entity');

        /** @var array<int, string> $due the turn of each entity, by its id */
        $due = $context->runUnscoped(static fn (): array => LegalOfficerMandate::query()
            ->where('enabled', true)
            ->when($only !== null, static fn ($query) => $query->where('legal_entity_id', (int) $only))
            ->with('legalEntity')
            ->orderBy('id')
            ->get()
            ->filter(static fn (LegalOfficerMandate $row): bool => $row->legalEntity !== null && $mandates->isDue($row, $row->legalEntity, $now))
            ->mapWithKeys(static fn (LegalOfficerMandate $row): array => [(int) $row->legal_entity_id => $mandates->slotOf($row, $row->legalEntity, $now)])
            ->all());

        $due = array_intersect_key($due, array_flip($parts->awake(CapabilityRegister::OFFICER, array_keys($due))));

        foreach ($due as $legalEntityId => $slot) {
            RunLegalOfficer::dispatch($legalEntityId, $slot);
        }

        $this->info(count($due).' turns of the legal officer queued.');

        return self::SUCCESS;
    }
}
