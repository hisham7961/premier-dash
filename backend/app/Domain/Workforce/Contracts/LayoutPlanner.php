<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Models\WorkforceOffice;

/**
 * The rooms and seats of an office, as the engine of the web takes them: kept where somebody arranged them, else
 * laid out from its departments. Answered by `office`; until then there is no layout.
 */
interface LayoutPlanner
{
    /** @return array<string, mixed>|null */
    public function plan(WorkforceOffice $office): ?array;
}
