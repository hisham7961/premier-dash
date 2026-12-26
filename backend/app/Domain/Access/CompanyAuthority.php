<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\ReadOnce;
use App\Models\LegalEntityCompany;
use App\Models\User;
use App\Models\UserCompanyPermission;
use App\Models\UserEntityPermission;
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
            ! app(AuthorityCeiling::class)->allows($permission) => false,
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

        return $companyIds !== [] || $user->actsAsOwner();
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
            ! app(AuthorityCeiling::class)->allows($permission) => [],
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
        if (! app(AuthorityCeiling::class)->allows($permission)) {
            return (new User)->newCollection();
        }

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

    /** Between a permission and the one company it was held for, where it is written down with an answer. */
    public const FOR_ONE = '@';

    /**
     * Which of these permissions opened something of what this reader is being shown about these companies.
     *
     * For whoever keeps the answer: it closes with the first of them that is taken back. One held for all of
     * the companies is written as it is. One held for some of them opened their part and no other, so it is
     * written with each of those companies, `finance.view_tax_journals@12`, and asked again for that one. One
     * that opened nothing is not in the answer, or it would be closed to the very person it was given to.
     *
     * @param  iterable<string>  $permissions
     * @param  list<int>  $companyIds
     * @return list<string>
     */
    public static function whatOpened(User $user, iterable $permissions, array $companyIds): array
    {
        $opened = [];

        foreach ($permissions as $permission) {
            if ($user->mayReadFiguresOf($permission)) {
                $opened[] = $permission;

                continue;
            }

            foreach ($companyIds as $company) {
                if (array_filter(Permissions::figuresNeed($permission), static fn (string $one): bool => ! self::holds($user, $one, $company)) === []) {
                    $opened[] = $permission.self::FOR_ONE.$company;
                }
            }
        }

        return array_values(array_unique($opened));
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
            ! app(AuthorityCeiling::class)->allows($permission) => false,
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
     * What was given for named companies does not reach the second kind, because no company stands behind
     * it. It is held with a role, by an owner, by whoever an engagement lets in, or where it was given for
     * that entity.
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

        if (! app(AuthorityCeiling::class)->allows($permission)) {
            return (new User)->newCollection();
        }

        return self::peopleReaching($book)
            ->filter(static fn (User $person): bool => $person->is_owner || in_array($permission, $person->grantedPermissionKeys(), true)
                || self::coversEntity($person, $permission, (int) $book->entityId))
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
        return app(AuthorityCeiling::class)->allows($permission) && ($user->is_owner
            || in_array($permission, $user->grantedPermissionKeys(), true)
            || ($user->companyPermissions()[$permission] ?? []) !== []
            || ($user->entityPermissions()[$permission] ?? []) !== []);
    }

    /**
     * Whether what was given to this person by name covers this legal entity: it was given for the entity
     * itself, or for every company behind it.
     */
    public static function coversEntity(User $user, string $permission, int $legalEntityId): bool
    {
        if (in_array($legalEntityId, $user->entityPermissions()[$permission] ?? [], true)) {
            return true;
        }

        $given = $user->companyPermissions()[$permission] ?? [];

        if ($given === []) {
            return false;
        }

        $behind = self::companiesBehind($legalEntityId);

        return $behind !== [] && array_diff($behind, $given) === [];
    }

    /**
     * Whether what this right opens is about a company as one, whatever number of books it keeps.
     *
     * What the strategy center concludes is drawn from all of them, so it is open to nobody who holds a part.
     */
    public static function isAboutTheWhole(?string $permission): bool
    {
        return $permission !== null && str_starts_with($permission, 'strategy.');
    }

    /** Whether they were given this legal entity and every set of books of it. Nobody from outside was. */
    public static function holdsTheWhole(User $user, int $legalEntityId): bool
    {
        return ! $user->isFromOutside() && in_array($legalEntityId, LegalEntityContext::grantedTo($user), true)
            && CompanyContext::heldBy($user, $books = self::companiesBehind($legalEntityId)) === $books;
    }

    /**
     * @return list<int> the legal entities the strategy center is open to them for, asked once for a page
     */
    public static function whereStrategyIsOpen(User $user): array
    {
        return ReadOnce::of('entities whose strategy is open to '.$user->id, static function () use ($user): array {
            $entities = $user->isFromOutside() ? [] : array_values(array_filter(
                LegalEntityContext::grantedTo($user),
                static fn (int $id): bool => self::holdsForEntity($user, Permissions::STRATEGY_VIEW, $id),
            ));

            return self::withAllTheirBooks($user, $entities);
        });
    }

    /** @return list<int> the legal entities whose office of the workforce this person may enter, asked once for a page */
    public static function whereTheWorkforceIsOpen(User $user): array
    {
        return ReadOnce::of('entities whose office is open to '.$user->id, static fn (): array => self::withAllTheirBooks($user, $user->isFromOutside() ? [] : array_values(array_filter(
            LegalEntityContext::grantedTo($user),
            static fn (int $id): bool => self::holdsForEntity($user, Permissions::WORKFORCE_VIEW, $id),
        ))));
    }

    /**
     * Whether somebody holds a permission for the office of a group: for each of its companies, with every book of
     * each, and with the right to see several of them together.
     */
    public static function holdsForAnOffice(User $user, string $permission, int $officeId): bool
    {
        $companies = ReadOnce::of('companies of the office '.$officeId, static fn (): array => DB::table('workforce_office_members')->where('office_id', $officeId)->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all());

        return $companies !== [] && ! $user->isFromOutside() && self::withAllTheirBooks($user, $companies) === $companies
            && array_all([Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_VIEW_GROUP, Permissions::REPORTS_VIEW_COMBINED, $permission],
                static fn (string $each): bool => array_all($companies, static fn (int $company): bool => in_array($company, LegalEntityContext::grantedTo($user), true) && self::holdsForEntity($user, $each, $company)));
    }

    /**
     * Where work of the strategy center may be read in what is being asked now. Null is wherever the work
     * reaches: it is done for nobody, and no ceiling keeps it from the center.
     *
     * @return list<int>|null
     */
    public static function whereStrategyIsRead(?User $reader): ?array
    {
        return match (true) {
            $reader !== null => self::whereStrategyIsOpen($reader),
            app(AuthorityCeiling::class)->allows(Permissions::STRATEGY_VIEW) => null,
            default => [],
        };
    }

    /**
     * The same for an office of the workforce.
     *
     * @return list<int>|null
     */
    public static function whereTheWorkforceIsRead(?User $reader): ?array
    {
        return match (true) {
            $reader !== null => self::whereTheWorkforceIsOpen($reader),
            app(AuthorityCeiling::class)->allows(Permissions::WORKFORCE_VIEW) => null,
            default => [],
        };
    }

    /**
     * Those of these legal entities of which this person has every set of books, asked once for all of them.
     *
     * @param  list<int>  $entities
     * @return list<int>
     */
    public static function withAllTheirBooks(User $user, array $entities): array
    {
        $behind = $entities === [] ? collect() : ReadOnce::of('books of '.implode(',', $entities), static fn (): Collection => DB::table('legal_entity_companies')->whereIn('legal_entity_id', $entities)
            ->where('link_state', LegalEntityCompany::VERIFIED)->distinct()->get(['legal_entity_id', 'company_id']));
        $held = CompanyContext::heldBy($user, $behind->pluck('company_id')->map(intval(...))->unique()->values()->all());
        $inPart = $behind->reject(static fn (object $link): bool => in_array((int) $link->company_id, $held, true))->pluck('legal_entity_id')->map(intval(...))->all();

        return array_values(array_diff($entities, $inPart));
    }

    /**
     * A list of requests asks it again with each of them, and a page that only reads is told once.
     *
     * @return list<int> every company this legal entity is known to be, whoever is asking
     */
    public static function companiesBehind(int $legalEntityId): array
    {
        return ReadOnce::of('companies behind '.$legalEntityId, static fn (): array => DB::table('legal_entity_companies')
            ->where('legal_entity_id', $legalEntityId)
            ->where('link_state', LegalEntityCompany::VERIFIED)
            ->distinct()
            ->orderBy('company_id')
            ->pluck('company_id')
            ->map(intval(...))
            ->all());
    }

    /**
     * Asks of all of these people at once what is asked of each of them afterwards: which companies and entities they
     * were given, and what they may do there. A page that names everybody who may do something begins with this.
     *
     * @param  iterable<User|null>  $people
     */
    public static function ahead(iterable $people): void
    {
        if (! ReadOnce::isGoingOn()) {
            return;
        }

        $all = array_filter([...$people], static fn (?User $one): bool => $one !== null && ! $one->is_owner && ! $one->isFromOutside());
        $all = array_values(array_unique(array_map(static fn (User $one): int => (int) $one->id, $all)));

        CompanyContext::namedFor($all);
        LegalEntityContext::ahead($all);
        self::grantsAtCompanies($all);
        self::grantsAtEntities($all);
    }

    /**
     * @param  list<int>  $people
     * @return array<int, list<object>|null>
     */
    private static function grantsAtCompanies(array $people): array
    {
        return ReadOnce::among('granted for companies ', $people, static fn (array $of): array => StandingGrant::only(DB::table(self::TABLE), self::TABLE)
            ->join('permissions as p', 'p.id', '=', self::TABLE.'.permission_id')
            // Once the company is taken from its holder there is nothing left to hold it for.
            ->join('user_company_access as a', static fn ($join) => $join
                ->on('a.user_id', '=', self::TABLE.'.user_id')
                ->on('a.company_id', '=', self::TABLE.'.company_id'))
            ->whereIn(self::TABLE.'.user_id', $of)
            ->whereIn('p.key', Permissions::givenByCompany())
            ->orderBy('p.key')
            ->orderBy(self::TABLE.'.company_id')
            ->get([self::TABLE.'.user_id', 'p.key', self::TABLE.'.company_id'])
            ->groupBy('user_id')->map(static fn (Collection $its): array => $its->all())->all());
    }

    /**
     * @param  list<int>  $people
     * @return array<int, list<object>|null>
     */
    private static function grantsAtEntities(array $people): array
    {
        return ReadOnce::among('granted at entities ', $people, static fn (array $of): array => StandingGrant::only(DB::table(UserEntityPermission::TABLE), UserEntityPermission::TABLE)
            ->join('permissions as p', 'p.id', '=', UserEntityPermission::TABLE.'.permission_id')
            ->whereIn(UserEntityPermission::TABLE.'.user_id', $of)
            ->whereIn('p.key', Permissions::givenByEntity())
            ->orderBy('p.key')
            ->orderBy(UserEntityPermission::TABLE.'.legal_entity_id')
            ->get([UserEntityPermission::TABLE.'.user_id', 'p.key', UserEntityPermission::TABLE.'.legal_entity_id'])
            ->groupBy('user_id')->map(static fn (Collection $its): array => $its->all())->all());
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
        $rows = self::grantsAtCompanies([(int) $user->id])[(int) $user->id] ?? [];

        $given = [];

        foreach ($rows as $row) {
            $given[(string) $row->key][] = (int) $row->company_id;
        }

        $everywhere = array_flip($user->keysThatOpen());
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

    /**
     * What one person was given for named legal entities and what of it opens something now, on the same
     * terms: the entity has to be open to them, and so does the permission it refines.
     *
     * @return array<string, list<int>> legal entity ids by permission
     */
    public static function standingAtEntities(User $user): array
    {
        $rows = self::grantsAtEntities([(int) $user->id])[(int) $user->id] ?? [];

        if ($rows === []) {
            return [];
        }

        $held = array_flip($user->keysThatOpen());
        $open = array_flip(LegalEntityContext::grantedTo($user));
        $live = [];

        foreach ($rows as $row) {
            if (isset($open[(int) $row->legal_entity_id]) && Permissions::opensWith((string) $row->key, $held)) {
                $live[(string) $row->key][] = (int) $row->legal_entity_id;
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
