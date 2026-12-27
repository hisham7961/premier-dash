<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Reconcile\Reconciling;
use App\Jobs\Enterprise\TieWhatFollows;
use App\Models\ConnectSource;
use Illuminate\Console\Command;

final class TieFacts extends Command
{
    protected $signature = 'premier:ties-work {--company= : Only this legal entity, by its number} {--all : Everything of the last '.Reconciling::NIGHTLY_DAYS.' days, not only what came in since the last look}';

    protected $description = 'Tie orders, payments, payouts and movements of the bank inside each company, and say where they do not agree';

    public function handle(LegalEntityContext $entities, EnterpriseSwitch $center): int
    {
        $only = $this->option('company');
        $companies = $entities->runUnscoped(static fn () => ConnectSource::query()->where('state', ConnectSource::GIVEN)
            ->when($only !== null, static fn ($query) => $query->where('legal_entity_id', (int) $only))->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id'));
        $asked = 0;

        foreach ($companies as $company) {
            if ($center->worksFor((int) $company)) {
                TieWhatFollows::dispatch((int) $company, $this->option('all') === true ? Reconciling::NIGHTLY_DAYS : null);
                $asked++;
            }
        }

        $this->info($asked.' companies are looked at.');

        return self::SUCCESS;
    }
}
