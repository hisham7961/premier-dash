<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Jobs\Enterprise\LookForWhatDisagrees;
use App\Models\ConnectSource;
use Illuminate\Console\Command;

/** Chooses the companies whose sources tell something and queues the work; nothing is looked at here. */
final class LookAtTrust extends Command
{
    protected $signature = 'premier:trust-look {--company= : Only this legal entity, by its number}';

    protected $description = 'Find what the sources of each company contradict, what changed its shape and what is far from usual';

    public function handle(LegalEntityContext $entities, EnterpriseSwitch $center): int
    {
        $only = $this->option('company');
        $companies = $entities->runUnscoped(static fn () => ConnectSource::query()->where('state', ConnectSource::GIVEN)
            ->when($only !== null, static fn ($query) => $query->where('legal_entity_id', (int) $only))->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id'));
        $asked = 0;

        foreach ($companies as $company) {
            if ($center->worksFor((int) $company)) {
                LookForWhatDisagrees::dispatch((int) $company);
                $asked++;
            }
        }

        $this->info($asked.' companies are looked at.');

        return self::SUCCESS;
    }
}
