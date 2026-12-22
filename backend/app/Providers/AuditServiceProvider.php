<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Intelligence\Audit\DeductionRules;
use App\Domain\Intelligence\Audit\NoDeductionRules;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Providers\Audit\RecordedRelatedParties;
use Illuminate\Support\ServiceProvider;

/** What the books audit asks of the legal module, which it may not import. */
class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RelatedParties::class, RecordedRelatedParties::class);

        // The rule register has no kind for a deductible cost. When it has one, an adapter over
        // the rules in force takes this line, and the check starts to list candidates.
        $this->app->bind(DeductionRules::class, NoDeductionRules::class);
    }
}
