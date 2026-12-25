<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AdvisorInvitation;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which advisers somebody who works here may see.
 *
 * The owner sees them all. Anybody else sees the ones they invited and the ones engaged for an
 * entity they reach themselves, because an adviser's name beside an entity says that the entity
 * takes advice. One they cannot see they can still engage, by the exact name that adviser signs in
 * with.
 */
final class OutsideAdvisers
{
    /** @return Builder<User> */
    public static function visibleTo(User $reader): Builder
    {
        return self::all()->when(! $reader->actsAsOwner(), static fn (Builder $people): Builder => $people->where(
            static fn (Builder $seen): Builder => $seen
                ->whereIn('id', AdvisorInvitation::query()->where('invited_by', $reader->id)->select('user_id'))
                ->orWhereIn('id', self::engagementsReachedBy($reader)->select('user_id')),
        ));
    }

    /** The one named, by number out of those they see or by the name that adviser signs in with. */
    public static function find(User $reader, ?int $id, ?string $signInName): ?User
    {
        if ($id !== null) {
            return self::visibleTo($reader)->find($id);
        }

        $named = $signInName === null ? null : User::findBySignInIdentifier($signInName);

        return $named?->isFromOutside() === true ? $named : null;
    }

    /**
     * The engagements for the entities somebody reaches, whatever has become of them.
     *
     * @return Builder<UserLegalEntityAccess>
     */
    public static function engagementsReachedBy(User $reader): Builder
    {
        return UserLegalEntityAccess::query()
            ->where('kind', UserLegalEntityAccess::ADVISOR)
            ->whereNotNull('discipline')
            ->whereIn('legal_entity_id', LegalEntityContext::grantedTo($reader));
    }

    /**
     * The engagements given for one entity, to one adviser or to anybody, whatever has become of
     * them: the record of who was engaged and when. Whether somebody gets in is another question,
     * and {@see EngagementInForce} answers it.
     *
     * @return Builder<UserLegalEntityAccess>
     */
    public static function engagementsFor(int $legalEntityId, ?int $adviserId = null): Builder
    {
        return UserLegalEntityAccess::query()
            ->where('legal_entity_id', $legalEntityId)
            ->whereNotNull('discipline')
            ->when($adviserId !== null, static fn (Builder $theirs): Builder => $theirs->where('user_id', $adviserId));
    }

    /** @return Builder<User> */
    private static function all(): Builder
    {
        return User::query()->whereHas('role', static fn (Builder $role): Builder => $role->whereIn('key', Roles::OUTSIDE));
    }
}
