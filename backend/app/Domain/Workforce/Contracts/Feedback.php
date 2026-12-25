<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Academy\Remark;
use App\Domain\Workforce\ActingFor;

/**
 * Takes in what a person says of a result. It changes no employee by itself: a lesson is proposed, tested and
 * adopted. Answered by `academy`; until then nothing is kept, with `feedback_is_not_there`.
 */
interface Feedback
{
    /** @return array{0: int|null, 1: list<string>} its number, or what stood in the way */
    public function give(ActingFor $by, Remark $remark): array;
}
