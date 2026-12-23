<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Domain\Access\LinkSecret;
use App\Domain\Access\Permissions;
use App\Domain\Access\Reauthentication;
use App\Domain\Access\StrongReauthentication;
use App\Domain\Access\TwoPeople;
use App\Models\AccountRecovery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The administrator's side of letting somebody back in who lost their second factor and their codes.
 *
 * Opening shuts the account for everybody and makes a link, which works after a while, once, for an
 * hour. The administrator is told the link one time and passes it on themselves, to the person they
 * checked. It does not sign anybody in. It lets them set up a new second factor, and then they sign in
 * where everybody does, with their password and a code from it.
 *
 * Whoever uses the link shows with their password that it reached the right person. Where they are to
 * choose a new one there is nothing to show it with, so the administrator is told a number as well, and
 * says it to them.
 *
 * So there is no exception from the second factor anywhere, no password that opens an account besides
 * the person's own, and nobody acts as somebody else. Nobody recovers their own account either, the
 * owner included.
 *
 * Every method returns the reasons against it as keys, and writes nothing where there is one.
 */
final class Recoveries
{
    public function __construct(
        private readonly PrivilegedAccount $privileged,
        private readonly RecoveryDoor $door,
        private readonly SecondPerson $second,
        private readonly RecoveryNews $news,
        private readonly RecoveryTrail $trail,
    ) {}

    /**
     * What this person's account would take, and what stands against opening it now.
     *
     * @return array{problems: list<string>, second_person_because: list<string>}
     */
    public function outlook(User $subject, User $by): array
    {
        $because = $this->privileged->because($subject, $by);

        return [
            'problems' => array_keys(array_filter([
                'yourself' => $by->is($subject),
                'account_off' => $subject->trashed() || ! $subject->is_active,
                'no_second_factor' => ! $subject->hasTwoFactorEnabled(),
                'already_open' => AccountRecovery::query()->open()->where('user_id', $subject->id)->exists(),
                'opened_too_often' => $this->openedForThem($subject) >= RecoveryTerms::OPENED_PER_PERSON,
                'you_opened_too_many' => $this->openedBy($by) >= RecoveryTerms::OPENED_PER_ADMINISTRATOR,
                'nobody_to_approve' => $because !== [] && $this->couldAgree($subject, $by) === 0,
            ])),
            'second_person_because' => $because,
        ];
    }

    /**
     * How many people could be the second person: neither the one who opens it nor the one it is about,
     * and nobody whose account whoever opens it could sign in to.
     */
    private function couldAgree(User $subject, User $by): int
    {
        return $this->whoCan()
            ->reject(static fn (User $one): bool => $one->is($subject) || $one->is($by) || TwoPeople::whyNot($one, [(int) $by->id]) !== null)
            ->count();
    }

    /**
     * How many others could let this one back in: one opens it and another agrees. Two accounts of
     * which one is the other's to sign in to are one person here as well.
     */
    public function couldLetBackIn(User $person): int
    {
        $others = $this->whoCan()->reject(static fn (User $one): bool => $one->is($person));
        $twoOfThem = $others->contains(static fn (User $opens): bool => $others->contains(
            static fn (User $agrees): bool => ! $agrees->is($opens) && TwoPeople::whyNot($agrees, [(int) $opens->id]) === null,
        ));

        return $twoOfThem ? $others->count() : min(1, $others->count());
    }

    /**
     * Everybody who can let somebody back in or agree to it now: they have the permission, and a second
     * factor to prove themselves with.
     *
     * @return Collection<int, User>
     */
    private function whoCan(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereNull('recovering_since')
            ->whereNotNull('two_factor_confirmed_at')
            ->with(['role.permissions', 'permissionOverrides'])
            ->get()
            ->filter(self::may(...))
            ->values();
    }

    /** Whether this person can let somebody back in now. */
    public static function may(User $one): bool
    {
        return $one->is_active && ! $one->trashed() && $one->recovering_since === null && $one->hasTwoFactorEnabled()
            && $one->hasPermission(Permissions::ADMIN_VIEW)
            && $one->hasPermission(Permissions::ADMIN_RECOVER_ACCOUNTS);
    }

    /**
     * Open one. From here on nobody is signed in to the account and nobody can sign in to it.
     *
     * The confirmation of the administrator is used up by it, last of all, so that an answer about
     * something else does not cost them another code.
     *
     * @return array{0: AccountRecovery|null, 1: MadeLink|null, 2: list<string>} the recovery, its link where
     *                                                                           nobody else has to agree, and what stands against it
     */
    public function open(User $by, User $subject, IdentityCheck $check, string $passwordMode): array
    {
        return DB::transaction(function () use ($by, $subject, $check, $passwordMode): array {
            $held = $this->door->holdAccount((int) $subject->id);

            if ($held === null) {
                return [null, null, ['account_off']];
            }

            ['problems' => $problems, 'second_person_because' => $because] = $this->outlook($held, $by);

            if (! $check->couldBeDone()) {
                $problems[] = 'not_seen_on_the_telephone';
            }

            // Two people could otherwise take the owner's account between them.
            if ($held->is_owner && $passwordMode === AccountRecovery::SET) {
                $problems[] = 'owner_confirms_password';
            }

            if ($problems === [] && ! StrongReauthentication::spend(Reauthentication::tokenOf($by))) {
                $problems[] = 'confirm_again';
            }

            if ($problems !== []) {
                return [null, null, $problems];
            }

            $terms = RecoveryTerms::current();
            $now = CarbonImmutable::now();
            $usable = $now->addMinutes($because === [] ? $terms->wait : $terms->waitPrivileged);

            $recovery = AccountRecovery::query()->create([
                'user_id' => $held->id,
                'opened_by' => $by->id,
                'state' => $because === [] ? AccountRecovery::READY : AccountRecovery::WAITING,
                'identity_method' => $check->method,
                'identity_channel' => $check->channel,
                'identity_checked' => $check->checked,
                'reason' => $check->reason,
                'password_mode' => $passwordMode,
                'second_person_because' => $because,
                'usable_from' => $usable,
                // However long the wait after it is, the second person answers within the same time.
                'stands_until' => $because === []
                    ? $usable->addHours(RecoveryTerms::STANDS_HOURS)
                    : $now->addHours(RecoveryTerms::SECOND_PERSON_HOURS),
                'links_made' => 0,
                'wrong_attempts' => 0,
            ])->setRelation('user', $held);

            $this->trail->opened($recovery, $held, $by, $this->door->shut($held, $recovery));

            if ($because !== []) {
                $recovery->update(['approval_id' => $this->second->ask($recovery, $by)]);
            }

            $made = $because === [] ? $this->makeOne($recovery, $held, $by) : null;
            $this->news->tell($recovery, RecoveryNews::OPENED);

            return [$recovery, $made, []];
        });
    }

    /**
     * The second person's answer, from the page of the recovery.
     *
     * Asked of the gate with the recovery held, so that two answers at once are one answer and a
     * refusal.
     *
     * @return list<string>
     */
    public function answer(AccountRecovery $recovery, User $by, bool $agrees, string $seenDigest): array
    {
        return DB::transaction(function () use ($recovery, $by, $agrees, $seenDigest): array {
            $held = $this->door->hold((int) $recovery->id);

            return $held === null || $held[1]->state !== AccountRecovery::WAITING
                ? ['not_waiting']
                : $this->second->answer($held[1], $by, $agrees, $seenDigest);
        });
    }

    /** Somebody else agreed. Called by the approval gate, in the transaction its decision is written in. */
    public function approve(AccountRecovery $recovery, User $by): void
    {
        [$held, $recovery] = $this->waiting($recovery);

        if (! StrongReauthentication::spend(Reauthentication::tokenOf($by))) {
            throw new LogicException('A recovery was agreed to without a confirmation to use for it.');
        }

        $recovery->update([
            'state' => AccountRecovery::READY,
            'stands_until' => $recovery->usable_from->max(CarbonImmutable::now())->addHours(RecoveryTerms::STANDS_HOURS),
        ]);

        $this->trail->approved($recovery, $held, $by);
        $this->news->tell($recovery, RecoveryNews::APPROVED);
    }

    /** Somebody else said no, which ends it. */
    public function decline(AccountRecovery $recovery, User $by): void
    {
        [$held, $recovery] = $this->waiting($recovery);

        $this->door->end($recovery, $held, AccountRecovery::REFUSED, $by);
        $this->trail->declined($recovery, $held, $by);
        $this->news->tell($recovery, AccountRecovery::REFUSED);
    }

    /**
     * A link: the first one after somebody else agreed, or another in place of one that ran out.
     *
     * Only for whoever opened it, because they are the one who checked the person. The link before it
     * stops working, and so does anything begun with it.
     *
     * @return array{0: MadeLink|null, 1: list<string>, 2: AccountRecovery|null} said once
     */
    public function makeLink(AccountRecovery $recovery, User $by): array
    {
        return DB::transaction(function () use ($recovery, $by): array {
            [$held, $recovery] = $this->door->hold((int) $recovery->id) ?? [null, null];
            $problem = $recovery === null ? 'already_over' : $this->againstALink($recovery, $by);

            if ($problem === null && ! StrongReauthentication::spend(Reauthentication::tokenOf($by))) {
                $problem = 'confirm_again';
            }

            $problems = $problem === null && $recovery->approval_id !== null && $recovery->links_made === 0
                ? $this->second->spend($recovery, $by)
                : array_filter([$problem]);

            return $problems === [] ? [$this->makeOne($recovery, $held, $by), [], $recovery] : [null, array_values($problems), $recovery];
        });
    }

    /**
     * Why no link of it works any more, whoever has it, or nothing. Said to everybody who reads it, since
     * any of them can withdraw it.
     */
    public function noLongerGood(AccountRecovery $recovery): ?string
    {
        return match (true) {
            ! $recovery->isOpen() || $recovery->state === AccountRecovery::WAITING => null,
            $recovery->openedBy === null || ! self::may($recovery->openedBy) => 'opener_left',
            default => $this->privileged->noLongerCovers($recovery),
        };
    }

    /** Why this person cannot make a link for it now, or nothing. */
    public function againstALink(AccountRecovery $recovery, User $by): ?string
    {
        return match (true) {
            ! $recovery->isOpen() || $recovery->stands_until->isPast() => 'already_over',
            (int) $recovery->opened_by !== (int) $by->id => 'only_who_opened_it',
            $recovery->state === AccountRecovery::WAITING => 'waits_for_second_person',
            ($gone = $this->noLongerGood($recovery)) !== null => $gone,
            $recovery->state === AccountRecovery::BEGUN && $recovery->session_expires_at->isFuture() => 'being_used',
            $recovery->links_made >= RecoveryTerms::LINKS_AT_MOST => 'links_used_up',
            default => null,
        };
    }

    /** @return list<string> */
    public function withdraw(AccountRecovery $recovery, User $by): array
    {
        return DB::transaction(function () use ($recovery, $by): array {
            [$held, $recovery] = $this->door->hold((int) $recovery->id) ?? [null, null];

            if ($recovery === null || ! $recovery->isOpen()) {
                return ['already_over'];
            }

            $was = $this->door->end($recovery, $held, AccountRecovery::WITHDRAWN, $by);
            $this->forget($recovery, $was, $by);
            $this->trail->withdrawn($recovery, $held, $by, $was);
            $this->news->tell($recovery, AccountRecovery::WITHDRAWN);

            return [];
        });
    }

    /** End one whose time ran out. Says whether there was anything to end. */
    public function lapse(int $recoveryId): bool
    {
        return DB::transaction(function () use ($recoveryId): bool {
            [$held, $recovery] = $this->door->hold($recoveryId) ?? [null, null];

            if ($recovery === null || ! $recovery->isOpen() || $recovery->stands_until->isFuture()) {
                return false;
            }

            $was = $this->door->end($recovery, $held, AccountRecovery::EXPIRED, null);
            $this->forget($recovery, $was, null);
            $this->trail->expired($recovery, $held, $was);
            $this->news->tell($recovery, AccountRecovery::EXPIRED);

            return true;
        });
    }

    /** @return list<int> the ones whose time ran out and that nobody has ended */
    public function due(): array
    {
        return AccountRecovery::query()->open()->where('stands_until', '<=', CarbonImmutable::now())
            ->orderBy('id')->pluck('id')->map(intval(...))->all();
    }

    /**
     * Whether nobody may sign in to this account now.
     *
     * One whose time ran out is ended here as well, so that a scheduler that stands still keeps nobody
     * out for longer than they were told.
     */
    public function shutsOut(User $user): bool
    {
        if ($user->recovering_since === null) {
            return false;
        }

        $standing = AccountRecovery::query()->open()->where('user_id', $user->id)->value('id');

        if ($standing !== null && ! $this->lapse((int) $standing)) {
            return true;
        }

        $this->door->openIfNothingStands((int) $user->id);
        $user->setAttribute('recovering_since', null)->syncOriginalAttribute('recovering_since');

        return false;
    }

    private function makeOne(AccountRecovery $recovery, User $held, User $by): MadeLink
    {
        $made = new MadeLink(LinkSecret::make(), $recovery->password_mode === AccountRecovery::SET ? SpokenNumber::make() : null);

        $recovery->update([
            ...RecoveryDoor::nothingToUse(),
            'state' => AccountRecovery::ISSUED,
            'link_hash' => LinkSecret::digest($made->word),
            'spoken_hash' => $made->spokenNumber === null ? null : SpokenNumber::digest($made->spokenNumber),
            'link_expires_at' => $recovery->usable_from->max(CarbonImmutable::now())->addMinutes(RecoveryTerms::LINK_MINUTES)->min($recovery->stands_until),
            'links_made' => $recovery->links_made + 1,
            'wrong_attempts' => 0,
        ]);

        $this->trail->linkMade($recovery, $held, $by);

        return $made;
    }

    /** A question nobody answered is not left standing after what it was about is over. */
    private function forget(AccountRecovery $recovery, string $was, ?User $by): void
    {
        if ($was === AccountRecovery::WAITING) {
            $this->second->drop($recovery, $by);
        }
    }

    /** @return array{0: User, 1: AccountRecovery} */
    private function waiting(AccountRecovery $recovery): array
    {
        $held = $this->door->hold((int) $recovery->id);

        if ($held === null || $held[1]->state !== AccountRecovery::WAITING) {
            throw new LogicException('A recovery was decided on that waits for no decision.');
        }

        return $held;
    }

    private function openedForThem(User $subject): int
    {
        return AccountRecovery::query()->where('user_id', $subject->id)
            ->where('created_at', '>', CarbonImmutable::now()->subDays(RecoveryTerms::PER_PERSON_DAYS))
            ->count();
    }

    private function openedBy(User $by): int
    {
        return AccountRecovery::query()->where('opened_by', $by->id)
            ->where('created_at', '>', CarbonImmutable::now()->subHours(RecoveryTerms::PER_ADMINISTRATOR_HOURS))
            ->count();
    }
}
