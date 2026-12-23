<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Consolidation\Matching\KnownPartners;
use App\Domain\Consolidation\Papers\PaperDecision;
use App\Domain\Consolidation\Ports\CompanyRegisters;
use App\Domain\Consolidation\Ports\PairsDocuments;
use App\Providers\Consolidation\PairedByTheRegister;
use App\Providers\Consolidation\RegistersOfCompanies;
use Illuminate\Support\ServiceProvider;

/** What a consolidation of a group asks of the rest of the platform, and what it adds to the shared gate. */
final class ConsolidationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CompanyRegisters::class, RegistersOfCompanies::class);
        $this->app->bind(PairsDocuments::class, PairedByTheRegister::class);
        // Asked several times in one request, about the same companies.
        $this->app->scoped(KnownPartners::class);

        // A decision on one of a group's papers is asked the same questions wherever it is made.
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            foreach (ApprovalOperation::FOR_A_GROUP as $operation) {
                $rules->register($operation, PaperDecision::class);
            }
        });
    }
}
