<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which engagement somebody from outside is acting under, and therefore everything they may do.
 *
 * An adviser can be engaged by two of the owner's businesses, and what one of them opened is not
 * open in the other. So a request is held to one engagement before anything asks what its reader may
 * see, and their permissions, their companies and their legal entity all come from that one row.
 *
 * Nothing here is remembered between two questions. The row is read again each time, so that an
 * engagement ended by somebody else stops the very next thing that asks: an open session, a queued
 * job, a link that was sent yesterday.
 *
 * Outside a request there is nothing to hold to, and what every standing engagement opens is the
 * most that can be said of the person: a notice about one entity may not rest on what another opened.
 */
final class EngagementInForce
{
    /** The engagement this request is held to, by id, and whose it is. */
    private ?int $held = null;

    private ?int $holder = null;

    /** Hold this request to one engagement, or to none. */
    public function hold(User $user, ?UserLegalEntityAccess $engagement): void
    {
        $this->holder = (int) $user->id;
        $this->held = $engagement === null ? null : (int) $engagement->id;
    }

    public function release(): void
    {
        $this->holder = null;
        $this->held = null;
    }

    public function isHeld(User $user): bool
    {
        return $this->holder !== null && $this->holder === (int) $user->id;
    }

    /** The engagement this request is held to, while it still stands. */
    public function current(User $user): ?UserLegalEntityAccess
    {
        return $this->isHeld($user) && $this->held !== null
            ? $this->standing($user)->firstWhere('id', $this->held)
            : null;
    }

    /**
     * The engagements this person may act under now.
     *
     * @return Collection<int, UserLegalEntityAccess>
     */
    public function standing(User $user): Collection
    {
        return StandingGrant::only(self::ofPerson($user))->get();
    }

    /**
     * Every engagement this person was ever given, the newest first.
     *
     * @return Collection<int, UserLegalEntityAccess>
     */
    public function ever(User $user): Collection
    {
        return self::ofPerson($user)->reorder()->orderByDesc('id')->get();
    }

    /**
     * The engagement that decides about one legal entity: the one that stands, or the last there was.
     *
     * An ended one is given back as well, so that whoever it was can be told that it ended. Nobody
     * else is: for a person never engaged there, the entity is one they have never heard of.
     */
    public function forEntity(User $user, int $legalEntityId): ?UserLegalEntityAccess
    {
        $rows = $this->ever($user)->where('legal_entity_id', $legalEntityId);

        return $rows->first(static fn (UserLegalEntityAccess $row): bool => $row->stands()) ?? $rows->first();
    }

    /**
     * The legal entities this person reaches: the one they are held to, or all they are engaged for.
     *
     * @return list<int>
     */
    public function entityIds(User $user): array
    {
        $rows = $this->isHeld($user) ? array_filter([$this->current($user)]) : $this->standing($user)->all();

        return array_values(array_unique(array_map(static fn (UserLegalEntityAccess $row): int => (int) $row->legal_entity_id, $rows)));
    }

    /**
     * What this person may do now.
     *
     * Only what the engagement names. What is ticked on the role or on the account itself is not
     * added, and a permission taken away from the account stays away.
     *
     * @return list<string>
     */
    public function keysOf(User $user): array
    {
        $rows = $this->isHeld($user) ? array_filter([$this->current($user)]) : $this->standing($user)->all();

        if ($rows === []) {
            return [];
        }

        $opened = array_map(Engagement::keysOf(...), array_values($rows));
        $common = count($opened) === 1 ? $opened[0] : array_values(array_intersect(...$opened));

        return array_values(array_diff($common, $this->takenAway($user)));
    }

    /**
     * The companies whose books this person may read: every verified company of the entities whose
     * accounts were opened to them, and none otherwise.
     *
     * Worked out from the engagement and never written down as company access, which would go on
     * standing after it.
     *
     * @return list<int>
     */
    public function companyIds(User $user): array
    {
        $rows = $this->isHeld($user) ? array_filter([$this->current($user)]) : $this->standing($user)->all();
        $entities = [];

        foreach ($rows as $row) {
            if ($row->opens_accounting) {
                $entities[] = (int) $row->legal_entity_id;
            }
        }

        return $entities === [] ? [] : DB::table('legal_entity_companies')
            ->whereIn('legal_entity_id', $entities)
            ->where('link_state', 'verified')
            ->distinct()
            ->orderBy('company_id')
            ->pluck('company_id')
            ->map(intval(...))
            ->all();
    }

    /** @return Builder<UserLegalEntityAccess> */
    private static function ofPerson(User $user): Builder
    {
        return UserLegalEntityAccess::query()
            ->where('user_id', $user->id)
            ->where('kind', UserLegalEntityAccess::ADVISOR)
            ->whereNotNull('discipline')
            ->orderBy('legal_entity_id')
            ->orderBy('id');
    }

    /** @return list<string> */
    private function takenAway(User $user): array
    {
        return DB::table('permission_user as o')
            ->join('permissions as p', 'p.id', '=', 'o.permission_id')
            ->where('o.user_id', $user->id)
            ->where('o.granted', false)
            ->pluck('p.key')
            ->all();
    }
}
