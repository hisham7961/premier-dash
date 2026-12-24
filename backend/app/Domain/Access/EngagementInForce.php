<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Closure;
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

    private ?User $holder = null;

    /** @var list<string> the kinds of record the page this request is about reads whole */
    private array $readWhole = [];

    /**
     * Hold this request to one engagement, or to none.
     *
     * @param  list<string>  $readWhole  the kinds of record that page works its answer out from, and that
     *                                   are therefore not narrowed to the ones that were given by number
     */
    public function hold(User $user, ?UserLegalEntityAccess $engagement, array $readWhole = []): void
    {
        $this->holder = $user;
        $this->held = $engagement === null ? null : (int) $engagement->id;
        $this->readWhole = $readWhole;
    }

    public function release(): void
    {
        $this->holder = null;
        $this->held = null;
        $this->readWhole = [];
    }

    /**
     * Do something in this request as whoever holds a link would, who is nobody here: what is in a room was
     * chosen for the room, and is not narrowed again by what else its reader was given.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function asAGuest(Closure $callback): mixed
    {
        $before = [$this->holder, $this->held, $this->readWhole];
        $this->release();

        try {
            return $callback();
        } finally {
            [$this->holder, $this->held, $this->readWhole] = $before;
        }
    }

    public function isHeld(User $user): bool
    {
        return $this->holder !== null && (int) $this->holder->id === (int) $user->id;
    }

    /** Whose request this is, where it is held. */
    public function holder(): ?User
    {
        return $this->holder;
    }

    /** The number of the engagement this request is held to. Whether it still stands is asked where it is read. */
    public function heldId(User $user): ?int
    {
        return $this->isHeld($user) ? $this->held : null;
    }

    /** @return list<string> */
    public function readWhole(User $user): array
    {
        return $this->isHeld($user) && $this->held !== null ? $this->readWhole : [];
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
        return array_values(array_unique(array_map(static fn (UserLegalEntityAccess $row): int => (int) $row->legal_entity_id, $this->actedUnder($user))));
    }

    /**
     * The parts of the legal centre open to this person now, by legal entity.
     *
     * @return array<int, list<string>>
     */
    public function areasOf(User $user): array
    {
        $open = [];

        foreach ($this->actedUnder($user) as $row) {
            $entity = (int) $row->legal_entity_id;
            $open[$entity] = array_values(array_unique([...$open[$entity] ?? [], ...$row->areas ?? []]));
        }

        return $open;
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
        $rows = $this->actedUnder($user);

        if ($rows === []) {
            return [];
        }

        $opened = array_map(Engagement::keysOf(...), $rows);
        $common = count($opened) === 1 ? $opened[0] : array_values(array_intersect(...$opened));

        return array_values(array_diff($common, $this->takenAway($user)));
    }

    /**
     * Everything that signing in to this account could open, under one engagement or another and
     * counting those still to begin.
     *
     * For whoever could get into the account, who would choose the engagement themselves. What a
     * request may do is {@see self::keysOf()}, which is held to one.
     *
     * @return array{keys: list<string>, companies: list<int>, entities: list<int>}
     */
    public function everythingOf(User $user): array
    {
        $rows = array_values(self::ofPerson($user)->get()
            ->filter(static fn (UserLegalEntityAccess $row): bool => in_array(Engagement::stateOf($row), [Engagement::STANDING, Engagement::NOT_BEGUN], true))
            ->all());

        return [
            'keys' => array_values(array_diff(array_unique(array_merge(...array_map(Engagement::keysOf(...), $rows))), $this->takenAway($user))),
            'companies' => $this->companiesOpenedBy($rows),
            'entities' => array_values(array_unique(array_map(static fn (UserLegalEntityAccess $row): int => (int) $row->legal_entity_id, $rows))),
        ];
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
        return $this->companiesOpenedBy($this->actedUnder($user));
    }

    /**
     * The same companies, of the engagements alone that open this permission as well.
     *
     * @return list<int>
     */
    public function companyIdsWith(User $user, string $permission): array
    {
        return $this->companiesOpenedBy($this->opening($user, $permission));
    }

    /** Whether an engagement opens this permission at one legal entity. */
    public function opensAt(User $user, string $permission, int $legalEntityId): bool
    {
        foreach ($this->opening($user, $permission) as $row) {
            if ((int) $row->legal_entity_id === $legalEntityId) {
                return true;
            }
        }

        return false;
    }

    /** @return list<UserLegalEntityAccess> what this person acts under now that opens one permission */
    private function opening(User $user, string $permission): array
    {
        return in_array($permission, $this->takenAway($user), true) ? [] : array_values(array_filter(
            $this->actedUnder($user),
            static fn (UserLegalEntityAccess $row): bool => in_array($permission, Engagement::keysOf($row), true),
        ));
    }

    /** @return list<UserLegalEntityAccess> the engagement the request is held to, or every one that stands */
    private function actedUnder(User $user): array
    {
        return array_values($this->isHeld($user) ? array_filter([$this->current($user)]) : $this->standing($user)->all());
    }

    /**
     * @param  list<UserLegalEntityAccess>  $engagements
     * @return list<int>
     */
    private function companiesOpenedBy(array $engagements): array
    {
        $entities = [];

        foreach ($engagements as $row) {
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
