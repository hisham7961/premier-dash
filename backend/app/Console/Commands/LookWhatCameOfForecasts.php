<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Jobs\Enterprise\LookWhatCame;
use App\Models\LegalEntity;
use Illuminate\Console\Command;

final class LookWhatCameOfForecasts extends Command
{
    protected $signature = 'premier:whatif-look {--company= : Only this legal entity, by its number}';

    protected $description = 'Say what may come in the week or month that begins, and put beside older forecasts what came';

    public function handle(LegalEntityContext $entities, EnterpriseSwitch $center): int
    {
        $only = $this->option('company');
        $companies = $entities->runUnscoped(static fn (): array => LegalEntity::query()->when($only !== null, static fn ($query) => $query->whereKey((int) $only))->orderBy('id')->pluck('id')->all());
        $asked = 0;

        foreach ($companies as $company) {
            if ($center->worksFor((int) $company)) {
                LookWhatCame::dispatch((int) $company);
                $asked++;
            }
        }

        $this->info($asked.' companies are looked at.');

        return self::SUCCESS;
    }
}
