<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Cases somebody should look at (`case.opened`), new ones and those that were closed before, or cases that are closed
 * (`case.settled`), by evidence or by a person. Told once it is written; what each is stands in the case.
 */
final readonly class CaseMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const OPENED = 'case.opened';

    public const SETTLED = 'case.settled';

    /** @param  non-empty-list<int>  $cases */
    public function __construct(public int $company, public string $name, public array $cases) {}
}
