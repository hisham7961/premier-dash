<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Approval;

use App\Models\Approval;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** For an {@see ApprovedRecord} that waits for its answer, and has to go on where the question is taken back or replaced. */
interface HearsItIsNotAskedAnyMore
{
    /** In the transaction in which the request ends. */
    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void;
}
