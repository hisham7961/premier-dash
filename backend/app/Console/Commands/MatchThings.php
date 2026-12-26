<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Jobs\Enterprise\LookForWhatIsOne;
use App\Models\ConnectSource;
use Illuminate\Console\Command;

/** Chooses the companies whose sources told something and queues the work; nothing is looked at here. */
final class MatchThings extends Command
{
    protected $signature = 'premier:things-match {--company= : Only this legal entity, by its number} {--new : Only orders and customers that came in during the last two hours}';

    protected $description = 'Find which things of the sources are one inside each company, and ask about what is not certain';

    public function handle(LegalEntityContext $entities, EnterpriseSwitch $center): int
    {
        $only = $this->option('company');
        $companies = $entities->runUnscoped(static fn () => ConnectSource::query()->where('state', ConnectSource::GIVEN)
            ->when($only !== null, static fn ($query) => $query->where('legal_entity_id', (int) $only))->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id'));
        $asked = 0;

        foreach ($companies as $company) {
            if ($center->worksFor((int) $company)) {
                $this->option('new') === true
                    ? LookForWhatIsOne::dispatch((int) $company, ['order', 'customer'], now()->subHours(2)->toIso8601String())
                    : LookForWhatIsOne::dispatch((int) $company);
                $asked++;
            }
        }

        $this->info($asked.' companies are looked at.');

        return self::SUCCESS;
    }
}
