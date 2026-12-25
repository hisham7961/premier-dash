<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;

/**
 * Permissions given to an employee for one purpose and some days. They widen the ceiling of its version and never
 * the rights of the person on whose behalf it works. Answered by `gov`; until then there are none.
 */
interface Grants
{
    /**
     * @param  string|null  $act  what is about to be done. What was lent for named acts counts for those alone, and without an act only what was lent for any
     * @return list<string> the permissions that stand beside the ceiling now, with everything they open. What was lent for some kinds of data alone is told by `fields`
     */
    public function besideTheCeiling(ActingFor $acting, ?string $act = null): array;

    /**
     * The same permissions, each with the kinds of data that may be read with it.
     *
     * @return array<string, list<string>|null> null: everything the permission opens
     */
    public function fields(ActingFor $acting, ?string $act = null): array;
}
