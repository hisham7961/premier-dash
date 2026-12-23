<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\LegalEntityCompany;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * For which companies somebody holds a permission.
 *
 * What a role gives counts for every company its holder reaches. A permission given for a named
 * company counts for that company and for no other, while the grant stands and while its holder has
 * the company at all. An owner holds everything everywhere. Somebody from outside holds what an
 * engagement opens at the legal entity it is for, and nothing given here reaches them.
 *
 * Whoever decides about a record, or asks about somebody who is not the reader of this request, asks
 * here with the company or the legal entity the record is about. {@see User::hasPermission()}
 * answers for the reader of a request, by what the request is about: {@see AuthorityInView}.
 */
final class CompanyAuthority
{
    public const TABLE = 'user_company_permissions';

    public static function holds(User $user, string $permission, int $companyId): bool
    {
        return match (true) {
            (bool) $user->is_owner => true,
            $user->isFromOutside() => in_array($companyId, app(EngagementInForce::class)->companyIdsWith($user, $permission), true),
            in_array($permission, $user->grantedPermissionKeys(), true) => $user->canAccessCompany($companyId),
            default => in_array($companyId, $user->companyPermissions()[$permission] ?? [], true),
        };
    }

    /**
     * @param  list<int>  $companyIds
     * @return bool whether it is held for every one of them, and never for none at all
     */
    public static function holdsForAll(User $user, string $permission, array $companyIds): bool
    {
        foreach ($companyIds as $companyId) {
            if (! self::holds($user, $permission, $companyId)) {
                return false;
            }
        }

        return $companyIds !== [] || (bool) $user->is_owner;
    }

    /**
     * The companies this person holds a permission for, among those they can open.
     *
     * @return list<int>
     */
    public static function companyIdsHolding(User $user, string $permission): array
    {
        $open = CompanyContext::openTo($user);

        return match (true) {
            $user->isFromOutside() => array_values(array_intersect($open, app(EngagementInForce::class)->companyIdsWith($user, $permission))),
            $user->is_owner, in_array($permission, $user->grantedPermissionKeys(), true) => $open,
            default => array_values(array_intersect($open, $user->companyPermissions()[$permission] ?? [])),
        };
    }

    /**
     * Everybody who holds a permission for one company now, by name: an owner, whoever has it with
     * their role, and whoever was given it for this company. Nobody from outside, because what an
     * engagement opens is not a place among the people of the business.
     *
     * @return Collection<int, User>
     */
    public static function peopleHolding(string $permission, int $companyId): Collection
    {
        // Asked for in one go, so that a list of names does not ask about every person in the business.
        $given = StandingGrant::only(DB::table(self::TABLE), self::TABLE)
            ->join('permissions as p', 'p.id', '=', self::TABLE.'.permission_id')
            ->where('p.key', $permission)
            ->where(self::TABLE.'.company_id', $companyId)
            ->pluck(self::TABLE.'.user_id')
            ->map(intval(...))
            ->all();

        return User::query()
            ->where('is_active', true)
            ->where(static fn (Builder $theirs) => $theirs
                ->where('is_owner', true)
                ->orWhereHas('companyAccess', static fn (Builder $access) => $access->where('company_id', $companyId)))
            ->with(['role.permissions', 'permissionOverrides'])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(static fn (User $person): bool => ! $person->isFromOutside() && ($person->is_owner
                || in_array($permission, $person->grantedPermissionKeys(), true)
                || (in_array((int) $person->id, $given, true) && self::holds($person, $permission, $companyId))))
            ->values();
    }

    /**
     * Whether it is held for one legal entity, which is for every company behind it.
     *
     * One company of two is not the legal person: its tax, its closing and its duties are drawn from
     * both. An entity with no company at all is nobody's by company.
     */
    public static function holdsForEntity(User $user, string $permission, int $legalEntityId): bool
    {
        return match (true) {
            (bool) $user->is_owner => true,
            $user->isFromOutside() => app(EngagementInForce::class)->opensAt($user, $permission, $legalEntityId),
            in_array($permission, $user->grantedPermissionKeys(), true) => in_array($legalEntityId, LegalEntityContext::grantedTo($user), true),
            default => self::coversEntity($user, $permission, $legalEntityId),
        };
    }

    /**
     * Whether it is held for these books: the company's where they are a company's, and those of the
     * legal entity itself where they are its own.
     *
     * What was given for named companies does not reach the second kind. No company stands behind it,
     * so it is held with a role, by an owner, or by whoever an engagement lets in.
     */
    public static function holdsAt(User $user, string $permission, Book $book): bool
    {
        return $book->companyId !== null
            ? self::holds($user, $permission, $book->companyId)
            : self::holdsForEntity($user, $permission, (int) $book->entityId);
    }

    /**
     * Everybody who holds it for these books, by name and on the same terms.
     *
     * @return Collection<int, User>
     */
    public static function peopleHoldingAt(string $permission, Book $book): Collection
    {
        if ($book->companyId !== null) {
            return self::peopleHolding($permission, $book->companyId);
        }

        return self::peopleReaching($book)
            ->filter(static fn (User $person): bool => $person->is_owner || in_array($permission, $person->grantedPermissionKeys(), true))
            ->values();
    }

    /**
     * Everybody of the business who can open these books, by name, whatever they may do in them.
     *
     * @return Collection<int, User>
     */
    public static function peopleReaching(Book $book): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->when($book->companyId !== null, static fn (Builder $all) => $all->where(static fn (Builder $theirs) => $theirs
                ->where('is_owner', true)
                ->orWhereHas('companyAccess', static fn (Builder $access) => $access->where('company_id', $book->companyId))))
            ->with(['role.permissions', 'permissionOverrides'])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(static fn (User $person): bool => ! $person->isFromOutside()
                && ($person->is_owner || self::reaches($person, $book)))
            ->values();
    }

    /** Whether somebody can open these books at all: the company, or the entity whose own they are. */
    public static function reaches(User $user, Book $book): bool
    {
        return $book->companyId !== null
            ? $user->canAccessCompany($book->companyId)
            : in_array((int) $book->entityId, LegalEntityContext::grantedTo($user), true);
    }

    /** Whether it is held at all: for every company, or for one of them. */
    public static function holdsSomewhere(User $user, string $permission): bool
    {
        return $user->is_owner
            || in_array($permission, $user->grantedPermissionKeys(), true)
            || ($user->companyPermissions()[$permission] ?? []) !== [];
    }

    /** Whether what was given for named companies covers every company behind this legal entity. */
    public static function coversEntity(User $user, string $permission, int $legalEntityId): bool
    {
        $given = $user->companyPermissions()[$permission] ?? [];

        if ($given === []) {
            return false;
        }

        $behind = self::companiesBehind($legalEntityId);

        return $behind !== [] && array_diff($behind, $given) === [];
    }

    /** @return list<int> every company this legal entity is known to be, whoever is asking */
    public static function companiesBehind(int $legalEntityId): array
    {
        return DB::table('legal_entity_companies')
            ->where('legal_entity_id', $legalEntityId)
            ->where('link_state', LegalEntityCompany::VERIFIED)
            ->distinct()
            ->orderBy('company_id')
            ->pluck('company_id')
            ->map(intval(...))
            ->all();
    }

    /**
     * What one person was given for named companies and what of it opens something now.
     *
     * Asked through {@see User::companyPermissions()}, which keeps the answer for as long as the
     * person is in hand.
     *
     * @return array<string, list<int>> company ids by permission
     */
    public static function standing(User $user): array
    {
        $rows = StandingGrant::only(DB::table(self::TABLE), self::TABLE)
            ->join('permissions as p', 'p.id', '=', self::TABLE.'.permission_id')
            // Once the company is taken from its holder there is nothing left to hold it for.
            ->join('user_company_access as a', static fn ($join) => $join
                ->on('a.user_id', '=', self::TABLE.'.user_id')
                ->on('a.company_id', '=', self::TABLE.'.company_id'))
            ->where(self::TABLE.'.user_id', $user->id)
            ->whereIn('p.key', Permissions::givenByCompany())
            ->orderBy('p.key')
            ->orderBy(self::TABLE.'.company_id')
            ->get(['p.key', self::TABLE.'.company_id']);

        $given = [];

        foreach ($rows as $row) {
            $given[(string) $row->key][] = (int) $row->company_id;
        }

        $everywhere = array_flip($user->grantedPermissionKeys());
        $live = [];

        foreach ($given as $permission => $companies) {
            foreach ($companies as $companyId) {
                // A refinement of a permission its holder has for this company neither way refines nothing.
                $held = $everywhere + array_filter($given, static fn (array $for): bool => in_array($companyId, $for, true));

                if (Permissions::opensWith($permission, $held)) {
                    $live[$permission][] = $companyId;
                }
            }
        }

        return $live;
    }

    /** Whether a grant opens nothing where it was given, because the permission it refines is not held there. */
    public static function isInert(User $user, UserCompanyPermission $grant): bool
    {
        return $grant->stands()
            && ! in_array((int) $grant->company_id, $user->companyPermissions()[(string) $grant->permission?->key] ?? [], true);
    }
}
