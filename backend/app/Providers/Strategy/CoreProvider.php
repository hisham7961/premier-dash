<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Parties\HearsOfParties;
use App\Domain\Strategy\Scoring\ChangeOfWeights;
use Illuminate\Support\ServiceProvider;

/** What the ground of the center adds to its own common surfaces. */
final class CoreProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(ApprovedRecords::class, static fn (ApprovedRecords $records) => $records->register(
            ApprovalOperation::STRATEGY_SCORE_MODEL_CHANGE, ChangeOfWeights::class,
        ));
        // The parts are told in the order they are named, and every one of them reads the parties.
        $this->app->tag([HearsOfParties::class], HearsOfAChange::class);
    }
}
