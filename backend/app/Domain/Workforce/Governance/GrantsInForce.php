<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\RightsOfEmployees;
use App\Models\User;
use App\Models\WorkforceGrant;
use App\Models\WorkforceOffice;

/**
 * What was lent to an employee and counts now. It is asked at each use whether its time is over, whether it is for
 * this piece of work, and whether whoever gave it could still give it: nobody lends what they do not hold.
 */
final readonly class GrantsInForce implements Grants
{
    public function __construct(private AuthorityCeiling $ceiling) {}

    public function besideTheCeiling(ActingFor $acting, ?string $act = null): array
    {
        // Lent for some kinds of data alone, it opens nothing to whoever cannot leave the others out.
        return array_keys(array_filter($this->fields($acting, $act), is_null(...)));
    }

    /**
     * @param  string|null  $act  what was lent for certain acts is lent for no other, and for none that is not named
     * @return list<string>
     */
    public function lent(ActingFor $acting, ?string $act = null): array
    {
        return array_keys($this->fields($acting, $act));
    }

    public function fields(ActingFor $acting, ?string $act = null): array
    {
        if ($acting->deployment === null) {
            return [];
        }

        $grants = WorkforceGrant::query()->whateverTheOffice()->inForce()->with('giver')
            ->where(['office_id' => $acting->office->id, 'deployment_id' => $acting->deployment->id])
            ->where(static fn ($for) => $for->whereNull('order_id')->orWhere('order_id', $acting->order?->id))
            ->orderBy('id')->get();
        $lent = [];

        foreach ($grants as $grant) {
            if ($grant->acts === [] || ($act !== null && in_array($act, $grant->acts, true))) {
                foreach ($this->stillTheirsToGive($grant, $acting->office) as $permission) {
                    // Lent twice, both count: with all of it once, nothing is held back.
                    $before = array_key_exists($permission, $lent) ? $lent[$permission] : [];
                    $lent[$permission] = $before === null || $grant->fields === [] ? null : array_values(array_unique([...$before, ...$grant->fields]));
                }
            }
        }

        return $lent;
    }

    /** @return list<string> of a grant, what its giver could give today */
    public function stillTheirsToGive(WorkforceGrant $grant, WorkforceOffice $office): array
    {
        return $grant->giver === null ? [] : array_values(array_filter($grant->permissions, fn (string $one): bool => $this->mayLend($grant->giver, $one, $office)));
    }

    /** Whoever governs the office, holds it there themselves, and it is of a kind an employee may hold at all. */
    public function mayLend(User $giver, string $permission, WorkforceOffice $office): bool
    {
        return in_array($permission, RightsOfEmployees::MAY_HOLD, true) && $giver->is_active && OfficesInReach::reaches($giver, $office)
            && $this->ceiling->ofTheirOwn(static fn (): bool => OfficesInReach::holdsFor($giver, Permissions::WORKFORCE_GOVERN, $office) && OfficesInReach::holdsFor($giver, $permission, $office));
    }
}
