<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Budgeting\Versions\OnTheBudgetsPage;
use App\Models\BudgetVersion;
use Illuminate\Console\Command;

/**
 * Puts what was approved back onto the page of budgets, where a release that knows no versions let one person write over it.
 * Every night, and when this release is brought up again.
 */
final class LookAtBudgets extends Command
{
    protected $signature = 'premier:budgets-look';

    protected $description = 'Write the approved version of each budget onto the page of budgets again, where somebody changed it with an older release';

    public function handle(LegalEntityContext $entities): int
    {
        $changed = 0;

        foreach ($entities->runUnscoped(static fn () => BudgetVersion::query()->where('state', BudgetVersion::APPROVED)->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id')) as $company) {
            $changed += $entities->runOnly((int) $company, static fn (): int => BudgetVersion::query()->whereIn('state', [BudgetVersion::APPROVED, BudgetVersion::REPLACED])->with('periods')->orderBy('number')->get()
                ->groupBy('series')->sum(static fn ($versions): int => OnTheBudgetsPage::write($versions)));
        }

        $this->info('Budgets written again as they were approved: '.$changed.'.');

        return self::SUCCESS;
    }
}
