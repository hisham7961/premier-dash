<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Filings\SubmissionGate;
use App\Jobs\AskAboutFiling;
use App\Models\LegalFilingSubmission;
use Illuminate\Console\Command;

/**
 * Have an authority's system asked about every filing that was sent to it from here, has no answer on
 * record and has waited long enough since it was last asked about.
 *
 * It reads ids and queues a job each. Whether there is anybody to ask is looked at there.
 */
final class AskAboutFilings extends Command
{
    protected $signature = 'premier:ask-about-filings';

    protected $description = 'Ask the authorities what became of the filings that were sent to them from here';

    public function handle(CompanyContext $companies, LegalEntityContext $entities, CapabilityStates $parts): int
    {
        if (! SubmissionGate::isOpen()) {
            $this->info('Sending from this platform is off, so there is nobody to ask.');

            return self::SUCCESS;
        }

        $due = $companies->runUnscoped(static fn (): array => $entities->runUnscoped(static fn (): array => LegalFilingSubmission::query()
            ->whereNull('outcome')
            ->where('ask_again_at', '<=', now())
            ->orderBy('ask_again_at')->orderBy('id')
            ->get(['id', 'company_id', 'legal_entity_id'])
            ->map(static fn (LegalFilingSubmission $row): array => [(int) $row->id, $row->book()->companyId, (int) $row->legal_entity_id])
            ->all()));
        $on = $parts->awake(CapabilityRegister::FILINGS, array_values(array_unique(array_column($due, 2))));
        $due = array_filter($due, static fn (array $row): bool => in_array($row[2], $on, true));

        foreach ($due as [$submission, $company, $entity]) {
            AskAboutFiling::dispatch($submission, $company, $entity);
        }

        $this->info(count($due).' filings to ask about.');

        return self::SUCCESS;
    }
}
