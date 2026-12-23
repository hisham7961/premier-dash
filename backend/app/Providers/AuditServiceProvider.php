<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Intelligence\Audit\ArchivedPapers;
use App\Domain\Intelligence\Audit\DeclaredDividends;
use App\Domain\Intelligence\Audit\DeductionRules;
use App\Domain\Intelligence\Audit\LinkedCompanies;
use App\Domain\Intelligence\Audit\ProductPapers;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Domain\Legal\Work\OpenChecks;
use App\Providers\Audit\ApprovedCompanyLinks;
use App\Providers\Audit\ApprovedDeductionRules;
use App\Providers\Audit\ChecksOpenToAReader;
use App\Providers\Audit\PapersGivenForFindings;
use App\Providers\Audit\ProductFilesOnRecord;
use App\Providers\Audit\RecordedDividends;
use App\Providers\Audit\RecordedRelatedParties;
use Illuminate\Support\ServiceProvider;

/** What the books audit asks of the legal module, which it may not import. */
class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RelatedParties::class, RecordedRelatedParties::class);
        $this->app->bind(LinkedCompanies::class, ApprovedCompanyLinks::class);
        $this->app->bind(DeductionRules::class, ApprovedDeductionRules::class);
        $this->app->bind(ArchivedPapers::class, PapersGivenForFindings::class);
        $this->app->bind(ProductPapers::class, ProductFilesOnRecord::class);
        $this->app->bind(OpenChecks::class, ChecksOpenToAReader::class);
        $this->app->bind(DeclaredDividends::class, RecordedDividends::class);
    }
}
