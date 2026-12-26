<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;

/**
 * Asks somebody who neither made a result nor answers for it to look at it. Answered by `quality`; until then
 * nobody can be asked, with `reviews_are_not_there`.
 */
interface ReviewDesk
{
    /**
     * @param  int  $deliverable  a number of `workforce_deliverables` in the office in scope
     * @param  string  $kind  `person` or `qualified`
     * @return array{0: int|null, 1: list<string>} the number of the review, or what stood in the way
     */
    public function ask(int $deliverable, ActingFor $by, string $kind = 'person'): array;

    /**
     * Results that count for nothing any more: nobody is asked to look at them, from that moment on.
     *
     * @param  list<int>  $deliverables
     */
    public function withdraw(array $deliverables): int;
}
