<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Jobs\RecheckFiling;
use App\Models\LegalFiling;
use Illuminate\Console\Command;

/**
 * Look again at every filing somebody reviewed or approved and nobody has handed in yet.
 *
 * It reads ids and queues a job each. What becomes of a filing is decided there, under the filing's
 * own company and entity and nobody else's.
 */
final class RecheckFilings extends Command
{
    protected $signature = 'premier:recheck-filings';

    protected $description = 'Return a reviewed or approved filing to draft where what it rests on has moved since';

    public function handle(CompanyContext $companies, LegalEntityContext $entities, CapabilityStates $parts): int
    {
        $waiting = $companies->runUnscoped(static fn (): array => $entities->runUnscoped(static fn (): array => LegalFiling::query()
            ->whereIn('status', [LegalFiling::IN_REVIEW, LegalFiling::APPROVED])
            ->orderBy('id')
            ->get(['id', 'company_id', 'legal_entity_id'])
            ->map(static fn (LegalFiling $filing): array => [(int) $filing->id, $filing->book()->companyId, (int) $filing->legal_entity_id])
            ->all()));
        $on = $parts->awake(CapabilityRegister::FILINGS, array_values(array_unique(array_column($waiting, 2))));
        $waiting = array_filter($waiting, static fn (array $filing): bool => in_array($filing[2], $on, true));

        foreach ($waiting as [$filing, $company, $entity]) {
            RecheckFiling::dispatch($filing, $company, $entity);
        }

        $this->info(count($waiting).' filings queued for a second look.');

        return self::SUCCESS;
    }
}
