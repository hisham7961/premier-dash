<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\CompanyContext;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who may prepare, review and approve the close of each company, and who was given that by whom,
 * for how long.
 *
 * An owner approves until they say who else does. What they give stands for the companies they name
 * and the days they name, and it is given and taken back where every permission for one company is:
 * {@see CompanyAuthorityDesk}. Nothing here gives anything.
 */
final readonly class ClosingAuthority
{
    /** How somebody comes to hold a part of it. */
    public const AS_OWNER = 'owner';

    public const BY_ROLE = 'role';

    public const DELEGATED = 'delegated';

    public function __construct(private CompanyContext $companies, private CompanyAuthorityDesk $desk) {}

    /**
     * Everything that was ever given about the closes of the companies in view, the newest first.
     *
     * @return Collection<int, UserCompanyPermission>
     */
    public function delegations(): Collection
    {
        return UserCompanyPermission::query()
            // With what the person holds besides, because a permission that refines another opens
            // nothing where that one is not held.
            ->with(['permission', 'company', 'grantedBy:id,name', 'revokedBy:id,name', 'user.role.permissions', 'user.permissionOverrides'])
            ->whereIn('company_id', $this->companies->ids())
            ->whereRelation('permission', static fn (Builder $which) => $which->whereIn('key', array_values(ClosingPeople::PERMISSION)))
            ->orderByDesc('id')
            ->get();
    }

    /**
     * The companies in view that are not on Odoo and may be closed: formed, and with no confirmed company.
     *
     * @return Collection<int, LegalEntity>
     */
    public function ownBooks(): Collection
    {
        return LegalEntity::query()->registered()->withoutAnOdooCompany()->orderBy('name')->orderBy('id')->get();
    }

    /**
     * Who may take each part for one set of books today, by name and by how they come to hold it.
     *
     * @return array<string, list<array{name: string, how: string}>> by part
     */
    public function holders(Book $book): array
    {
        return array_map(static fn (string $permission): array => array_values(CompanyAuthority::peopleHoldingAt($permission, $book)
            ->map(static fn (User $person): array => ['name' => (string) $person->name, 'how' => match (true) {
                (bool) $person->is_owner => self::AS_OWNER,
                in_array($permission, $person->grantedPermissionKeys(), true) => self::BY_ROLE,
                default => self::DELEGATED,
            }])->all()), ClosingPeople::PERMISSION);
    }

    /**
     * To whom this person may give a part of it, and for which of the companies in view.
     *
     * @return list<array{person: User, for: array<string, list<int>>}> company ids by permission
     */
    public function mayGive(User $by): array
    {
        $inView = $this->companies->ids();
        $found = [];

        // Nobody but an owner hands these out, so nobody else is told who there is to choose from.
        $people = $by->actsAsOwner() ? User::query()
            ->where('is_active', true)
            ->where('is_owner', false)
            ->whereHas('companyAccess', static fn (Builder $access) => $access->whereIn('company_id', $inView))
            ->with(['role.permissions', 'permissionOverrides', 'companyAccess'])
            ->orderBy('name')
            ->orderBy('id')
            ->get() : [];

        foreach ($people as $person) {
            $offers = array_filter(array_map(
                static fn (array $companies): array => array_values(array_intersect($companies, $inView)),
                array_intersect_key($this->desk->mayGive($by, $person), array_flip(ClosingPeople::PERMISSION)),
            ));

            if ($offers !== []) {
                $found[] = ['person' => $person, 'for' => $offers];
            }
        }

        return $found;
    }
}
