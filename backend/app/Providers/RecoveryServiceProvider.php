<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Access\Recovery\RecoveryNews;
use App\Domain\Access\Recovery\SecondPerson;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Approvals\OnItsOwnPage;
use App\Providers\Access\RecoveryApproval;
use App\Providers\Access\RecoveryDecision;
use App\Providers\Access\RecoveryNotices;
use Illuminate\Support\ServiceProvider;

/** What letting somebody back into their account asks of the approvals and of the notices, which it may not import. */
class RecoveryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One for the whole process: the scope on the approvals asks for the same one that was opened.
        $this->app->singleton(OnItsOwnPage::class);
        $this->app->bind(SecondPerson::class, RecoveryApproval::class);
        $this->app->bind(RecoveryNews::class, RecoveryNotices::class);

        $this->app->afterResolving(
            DecisionRules::class,
            static fn (DecisionRules $rules) => $rules->register(ApprovalOperation::ACCOUNT_RECOVER, RecoveryDecision::class),
        );
    }
}
