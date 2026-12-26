<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Skills\SkillResult;
use App\Models\WorkforceOrder;

/**
 * The results of orders, in versions. `OrderBoard` completes an order only with the number that `passed` gives.
 * Answered by `work`; until then none is made and none has passed, so nothing is completed.
 */
interface Deliverables
{
    /**
     * @param  list<SkillResult>  $results
     * @return array{0: int|null, 1: list<string>} its number, or what stood in the way
     */
    public function make(WorkforceOrder $order, array $results): array;

    /** The number of the last one, where it passed its gates and the review it needs. */
    public function passed(WorkforceOrder $order): ?int;

    /** Its work was called off, ended, or was given another aim: what has not passed by now is kept, and can count no more. */
    public function calledOff(WorkforceOrder $order): void;
}
