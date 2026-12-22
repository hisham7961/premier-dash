<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Jobs\RunBooksAudit;
use App\Models\BooksAuditSweep;
use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Open today's run of the checks on the books for each company, and pick up any that stopped.
 *
 * Which companies: those a legal entity answers for with a verified link, on an Odoo account that is
 * read and has been read once in full, where the financial audit is turned on. What a run finds is shown on the entity's own page, so a
 * company nobody has linked has nowhere to show it. And a run over books that are still arriving
 * would be what every later one is compared with, so all that arrived after it would be news.
 *
 * Running it twice in a day queues what is left of the first run and opens nothing more.
 */
final class AuditBooks extends Command
{
    protected $signature = 'premier:audit-books
        {--company= : Run the checks for one company by id}
        {--dry-run : List the companies that would be looked at, and queue nothing}';

    protected $description = 'Run every check on the books of each company a legal entity answers for';

    public function handle(BooksSweep $sweeps, CapabilityStates $parts): int
    {
        $companies = $this->companies();
        $companies = $companies->whereIn('id', $parts->awakeCompanies(CapabilityRegister::AUDIT, $companies->modelKeys()))->values();

        if ($companies->isEmpty()) {
            $this->line(($this->option('company') === null ? 'No company' : 'That company does not qualify: it')
                .' needs a verified link to a legal entity, an Odoo account that is active and has been read once in full, and the financial audit turned on.');

            return $this->option('company') === null ? self::SUCCESS : self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $companies->each(fn (Company $company) => $this->line($company->id.'  '.$company->displayName()));

            return self::SUCCESS;
        }

        $companies->each(static fn (Company $company): BooksAuditSweep => $sweeps->openRecent((int) $company->id));

        // Yesterday's run over the years as well as today's: whatever is open is carried on.
        $open = $sweeps->unfinished($companies->pluck('id')->map(intval(...))->all());

        foreach ($open as $sweepId) {
            RunBooksAudit::dispatch($sweepId);
        }

        $this->info(sprintf('%d companies, %d runs queued, %d old runs deleted.', $companies->count(), count($open), $sweeps->prune()));

        return self::SUCCESS;
    }

    /** @return Collection<int, Company> */
    private function companies(): Collection
    {
        return Company::query()
            ->whereIn('id', DB::table('legal_entity_companies')->where('link_state', 'verified')->select('company_id'))
            ->whereHas('connection', static fn ($connection) => $connection
                ->where('is_active', true)
                // As the notifications wait: an account with no checkpoint is not one being read,
                // its mirror was filled another way.
                ->where(static fn ($read) => $read
                    ->whereNotNull('initial_sync_completed_at')
                    ->orWhereDoesntHave('checkpoints', static fn ($step) => $step->where('backfill_complete', false))))
            ->when($this->option('company') !== null, fn ($query) => $query->whereKey((int) $this->option('company')))
            ->orderBy('id')
            ->get();
    }
}
