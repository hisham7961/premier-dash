<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;
use App\Models\User;

/**
 * What a module adds to a decision about its own records.
 *
 * The gate knows who may decide and that they saw what was asked. Only the module that raised the
 * request knows whether the thing is still as it was described, and what has to happen when somebody
 * says yes. It says so here, so that a decision taken on the approvals page and one taken on the
 * module's own page follow the same rule.
 */
interface DecisionRule
{
    /**
     * Whether this person was named to decide this one request.
     *
     * For somebody without the operation's permission. A person who holds it is not asked about.
     */
    public function entrusts(Approval $request, User $by): bool;

    /**
     * Why it cannot be decided this way now, or nothing.
     *
     * Asked too of whoever takes back what somebody else asked for. There only `not_permitted` counts,
     * which says that the record behind it is kept from them.
     *
     * @param  string  $decision  one of `Approval::DECIDED`
     * @return list<string>
     */
    public function objections(Approval $request, User $by, string $decision): array;

    /** What follows from the decision. Runs in the same transaction: both are written, or neither. */
    public function decided(Approval $decided, User $by): void;
}
