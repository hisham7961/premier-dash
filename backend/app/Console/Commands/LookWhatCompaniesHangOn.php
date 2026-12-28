<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Jobs\Enterprise\LookWhatWeHangOn;
use App\Models\EnterpriseProcedure;
use App\Models\LegalEntity;
use Illuminate\Console\Command;

final class LookWhatCompaniesHangOn extends Command
{
    protected $signature = 'premier:keep-look {--company= : Only this legal entity, by its number}';

    protected $description = 'Find what each company hangs on, and take away the words of versions that were kept long enough';

    public function handle(LegalEntityContext $entities, EnterpriseSwitch $center): int
    {
        $only = $this->option('company');
        [$companies, $promised] = $entities->runUnscoped(static fn (): array => [
            LegalEntity::query()->when($only !== null, static fn ($query) => $query->whereKey((int) $only))->orderBy('id')->pluck('id')->all(),
            EnterpriseProcedure::query()->whateverItNeeds()->whereNotNull('keeps_months')->distinct()->pluck('legal_entity_id')->flip()->all(),
        ]);
        $asked = 0;

        foreach ($companies as $company) {
            if (isset($promised[$company]) || $center->worksFor((int) $company)) {
                LookWhatWeHangOn::dispatch((int) $company);
                $asked++;
            }
        }

        $this->info($asked.' companies are looked at.');

        return self::SUCCESS;
    }
}
