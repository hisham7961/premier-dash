<?php

declare(strict_types=1);

namespace App\Domain\Consolidation;

use App\Domain\Access\CompanyContext;
use App\Models\ConsolidationGroup;

/**
 * Whether whoever is asking holds the companies a thing is about.
 *
 * What was given to them, and not which company they are looking at: the companies of a group are kept
 * in several Odoo accounts, and no selection reaches over two.
 */
final readonly class Holding
{
    public function __construct(private CompanyContext $companies) {}

    /** @param  list<int>  $companyIds */
    public function all(array $companyIds): bool
    {
        return $companyIds !== [] && array_diff($companyIds, $this->companies->heldIds()) === [];
    }

    /** Nothing is prepared or decided for a group by somebody who may not see all of it. */
    public function whole(ConsolidationGroup $group): bool
    {
        return $this->all($group->companyIds());
    }

    /**
     * Why nothing in a group can be changed by whoever is asking, or nothing.
     *
     * Somebody who holds one of its companies is shown that there is a group. Its name, what is on its
     * list and what its dealings count for are for whoever holds all of them, and a group that was put
     * away is only read.
     *
     * @return list<string>
     */
    public function stopsChanging(ConsolidationGroup $group): array
    {
        return match (true) {
            ! $this->whole($group) => ['unknown:consolidation_group'],
            $group->archived_at !== null => ['group_is_put_away'],
            default => [],
        };
    }

    /** @return list<int> the companies of a group this reader holds */
    public function of(ConsolidationGroup $group): array
    {
        return array_values(array_intersect($group->companyIds(), $this->companies->heldIds()));
    }
}
