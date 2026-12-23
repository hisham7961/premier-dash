<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\ScopeSelection;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * Work off a queue on the authority of one person, looked up again at the moment it is used.
 *
 * What they could reach when the work was put in the queue is not remembered anywhere. Whoever was
 * switched off since, or taken off the entity, is somebody on whose authority nothing is done.
 */
final class OnBehalfOf
{
    /** They are not here any more, or may not sign in. */
    public const GONE = 'whoever_allowed_it_is_gone';

    /** They no longer reach the entity. */
    public const OUT_OF_REACH = 'entity_out_of_their_reach';

    public const NOT_PERMITTED = 'not_permitted_any_more';

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
        private readonly ScopeSelection $selection,
        private readonly AuthorityInView $authority,
    ) {}

    /**
     * Do something with one legal entity as one person, and leave no trace of them in the scope after.
     *
     * @template T
     *
     * @param  list<string>  $permissions  each of which they must still hold for that entity
     * @param  callable(User, LegalEntity): T  $work
     * @return array{0: T|null, 1: ?string} what came of it, or why nothing was done
     */
    public function run(?int $userId, int $legalEntityId, array $permissions, callable $work): array
    {
        $user = $userId === null ? null : User::query()->find($userId);

        if (! $user instanceof User || ! $user->is_active) {
            return [null, self::GONE];
        }

        foreach ($permissions as $permission) {
            if (! CompanyAuthority::holdsSomewhere($user, $permission)) {
                return [null, self::NOT_PERMITTED];
            }
        }

        // Held to the one entity from the outside too, so that whatever was in scope before comes back.
        return $this->companies->preserving(fn (): array => $this->entities->runOnly($legalEntityId, function () use ($user, $legalEntityId, $permissions, $work): array {
            // The same two steps a request takes. One company where they may not see several at once.
            $this->companies->resolve($user, $this->selectionOf($user));
            $this->entities->resolve($user, [$legalEntityId]);
            $entity = $this->entities->isGranted($legalEntityId) ? LegalEntity::query()->find($legalEntityId) : null;

            if (! $entity instanceof LegalEntity) {
                return [null, self::OUT_OF_REACH];
            }

            foreach ($permissions as $permission) {
                if (! CompanyAuthority::holdsForEntity($user, $permission, $legalEntityId)) {
                    return [null, self::NOT_PERMITTED];
                }
            }

            // Whatever else is asked of them in there is asked about this entity, whichever companies
            // they have chosen on their screen.
            return [$this->authority->about(CompanyAuthority::companiesBehind($legalEntityId), static fn (): mixed => $work($user, $entity)), null];
        }));
    }

    /** The books of one company alone, inside work that is already somebody's. Never two at once. */
    public function company(User $user, int $companyId, callable $work): mixed
    {
        return $this->companies->preserving(function () use ($user, $companyId, $work): mixed {
            $this->companies->resolve($user, [$companyId]);

            return $this->companies->isGranted($companyId) ? $work() : null;
        });
    }

    /** @return list<int>|null */
    private function selectionOf(User $user): ?array
    {
        try {
            return $this->selection->resolve($user, null);
        } catch (CombinedScopeNotPermitted) {
            return array_slice($this->companies->resolve($user)->grantedIds(), 0, 1);
        }
    }
}
