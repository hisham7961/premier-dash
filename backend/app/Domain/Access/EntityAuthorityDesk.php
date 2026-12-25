<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserEntityPermission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gives a permission on the books a legal entity keeps here to one person, for that entity alone, and
 * takes it back.
 *
 * The same terms as for a named company ({@see CompanyAuthorityDesk}): nobody hands on more than they
 * have there, for longer than they have it, or to themselves, and what approves is handed out by an owner
 * alone. Who can open the entity at all is decided where access to it is given.
 */
final class EntityAuthorityDesk
{
    public const SHOWN_WITH = ['user:id,name', 'permission:id,key', 'grantedBy:id,name', 'revokedBy:id,name'];

    private const LEAST_PURPOSE = 10;

    /**
     * Where one stands there already this one takes its place, and the old one is kept beside it.
     *
     * @return array{0: UserEntityPermission|null, 1: list<string>}
     */
    public function give(User $by, User $to, string $permission, LegalEntity $entity, string $purpose, ?CarbonImmutable $until): array
    {
        $problems = [
            ...array_keys(array_filter([
                'not_a_permission_on_books:permission' => ! in_array($permission, Permissions::givenByEntity(), true),
                'purpose_too_short:purpose' => mb_strlen(trim($purpose)) < self::LEAST_PURPOSE,
                'end_has_passed:until' => $until !== null && ! $until->isFuture(),
            ])),
            ...$this->problemsWithTheReceiver($by, $to, $permission, $entity),
        ];
        $problems = $problems === [] ? $this->problemsWithTheGiver($by, $permission, $entity, $until) : $problems;

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($by, $to, $permission, $entity, $purpose, $until): array {
            // Two people giving the same thing at once meet here and not at the constraint.
            $held = User::query()->whereKey($to->id)->lockForUpdate()->first();

            if ($held?->recovering_since !== null) {
                return [null, ['is_being_let_back_in:user_id']];
            }

            $now = CarbonImmutable::now();
            $permissionId = (int) Permission::query()->where('key', $permission)->valueOrFail('id');
            $before = $this->open(UserEntityPermission::query())
                ->where('user_id', $to->id)->where('permission_id', $permissionId)->where('legal_entity_id', $entity->id)->first();
            $before?->update(['revoked_at' => $now, 'revoked_by' => $by->id, 'revoked_reason' => trim($purpose)]);

            return [UserEntityPermission::query()->create([
                'user_id' => $to->id, 'permission_id' => $permissionId, 'legal_entity_id' => $entity->id,
                'granted_by' => $by->id, 'purpose' => trim($purpose), 'starts_at' => $now, 'expires_at' => $until,
                'replaces_id' => $before?->id,
            ]), []];
        });
    }

    /**
     * End one now. Closing a door is never the dangerous half, so whoever may give permissions here may do
     * it to any of them.
     *
     * @return array{0: UserEntityPermission|null, 1: list<string>}
     */
    public function takeBack(User $by, UserEntityPermission $grant, string $reason): array
    {
        return DB::transaction(function () use ($by, $grant, $reason): array {
            /** @var UserEntityPermission $row */
            $row = UserEntityPermission::query()->whereKey($grant->id)->lockForUpdate()->firstOrFail();

            if (trim($reason) === '') {
                return [null, ['missing:reason']];
            }

            if ($row->revoked_at !== null || ($row->expires_at !== null && ! $row->expires_at->isFuture())) {
                return [null, ['already_ended:grant']];
            }

            $row->update(['revoked_at' => now(), 'revoked_by' => $by->id, 'revoked_reason' => trim($reason)]);

            return [$row, []];
        });
    }

    /** @return Collection<int, UserEntityPermission> everything ever given on these books, the newest first */
    public function grants(LegalEntity $entity): Collection
    {
        return UserEntityPermission::query()->with(self::SHOWN_WITH)->where('legal_entity_id', $entity->id)->orderByDesc('id')->limit(200)->get();
    }

    /** @return list<string> what this person may hand to others on these books */
    public function mayGive(User $by, LegalEntity $entity): array
    {
        return array_values(array_filter(
            Permissions::givenByEntity(),
            fn (string $permission): bool => $this->problemsWithWhoGives($by, $permission, $entity) === [],
        ));
    }

    /** @return list<string> */
    private function problemsWithTheReceiver(User $by, User $to, string $permission, LegalEntity $entity): array
    {
        return match (true) {
            (bool) $to->is_owner => ['an_owner_holds_everything:user_id'],
            $to->is($by) => ['your_own_authority:user_id'],
            ! $to->is_active => ['account_is_switched_off:user_id'],
            // What an outside account may do is said by its engagement, which also says for what.
            $to->isFromOutside() => ['engaged_and_not_given_authority:user_id'],
            ! in_array((int) $entity->id, LegalEntityContext::grantedTo($to), true) => ['cannot_open_this_company:user_id'],
            in_array($permission, $to->grantedPermissionKeys(), true) => ['held_for_every_company_already:permission'],
            default => [],
        };
    }

    /** @return list<string> */
    private function problemsWithWhoGives(User $by, string $permission, LegalEntity $entity): array
    {
        return match (true) {
            $by->actsAsOwner() => [],
            in_array($permission, Permissions::givenByAnOwnerOnly(), true) => ['only_an_owner_gives_this:permission'],
            ! $by->hasPermission(Permissions::ADMIN_MANAGE_USERS),
            ! CompanyAuthority::holdsForEntity($by, $permission, (int) $entity->id) => ['not_yours_to_give:permission'],
            default => [],
        };
    }

    /** @return list<string> */
    private function problemsWithTheGiver(User $by, string $permission, LegalEntity $entity, ?CarbonImmutable $until): array
    {
        $problems = $this->problemsWithWhoGives($by, $permission, $entity);

        if ($problems !== [] || $by->actsAsOwner() || in_array($permission, $by->grantedPermissionKeys(), true)) {
            return $problems;
        }

        $own = $this->open(UserEntityPermission::query())
            ->where('user_id', $by->id)->where('legal_entity_id', $entity->id)
            ->whereRelation('permission', 'key', $permission)->min('expires_at');

        return $own !== null && ($until === null || $until->greaterThan(CarbonImmutable::parse($own))) ? ['longer_than_your_own:until'] : [];
    }

    /**
     * @param  Builder<UserEntityPermission>  $query
     * @return Builder<UserEntityPermission>
     */
    private function open(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where(static fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
