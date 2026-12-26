<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Gates;
use App\Domain\Workforce\Contracts\ReviewDesk;
use App\Domain\Workforce\Quality\Checked;
use App\Models\WorkforceOrder;

/** While nobody checks, nothing passes. */
final readonly class NoGates implements Gates, ReviewDesk
{
    public function before(ActingFor $acting, WorkforceOrder $order): Checked
    {
        return Checked::notMade('gates', 'gates_are_not_there');
    }

    public function after(int $deliverable): Checked
    {
        return Checked::notMade('gates', 'gates_are_not_there');
    }

    public function ask(int $deliverable, ActingFor $by, string $kind = 'person'): array
    {
        return [null, ['reviews_are_not_there']];
    }

    public function withdraw(array $deliverables): int
    {
        return 0;
    }
}
