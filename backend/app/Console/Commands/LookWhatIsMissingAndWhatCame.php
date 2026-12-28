<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Jobs\Enterprise\LookWhatCameOfIt;
use App\Models\LegalEntity;
use Illuminate\Console\Command;

/** Asks for each company the center works for. Nothing is billed, nobody is asked for money and nothing is approved. */
final class LookWhatIsMissingAndWhatCame extends Command
{
    protected $signature = 'premier:assure-look {--company= : Only this legal entity, by its number}';

    protected $description = 'Find money that seems to be missing at each company, and read what its improvements brought';

    public function handle(LegalEntityContext $entities, EnterpriseSwitch $center): int
    {
        $only = $this->option('company');
        $companies = array_filter($entities->runUnscoped(static fn (): array => LegalEntity::query()->when($only !== null, static fn ($query) => $query->whereKey((int) $only))->orderBy('id')->pluck('id')->all()), static fn (int $one): bool => $center->worksFor($one));
        array_map(static fn (int $one) => LookWhatCameOfIt::dispatch($one), $companies);
        $this->info(count($companies).' companies are looked at.');

        return self::SUCCESS;
    }
}
