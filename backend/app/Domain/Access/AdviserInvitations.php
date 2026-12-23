<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Access\Recovery\PrivilegedAccount;
use App\Models\AdvisorInvitation;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * How an account from outside the business comes to exist, which is by being invited and no other way.
 *
 * Whoever invites is given a link, once. This platform sends no mail, so they pass it on themselves,
 * and what is stored cannot open anything. The account has a password nobody knows until the link is
 * used, so it cannot be signed in to before that, and it reaches nothing until somebody engages it.
 */
final class AdviserInvitations
{
    public function __construct(private readonly PrivilegedAccount $accounts) {}

    public static function daysItOpens(): int
    {
        return max(1, (int) config('premier.legal.advisers.invitation_days', 7));
    }

    /**
     * @param  array{name: string, username: ?string, email: ?string, role: string, locale: ?string}  $who
     * @return array{0: User, 1: AdvisorInvitation, 2: string} the account, the invitation and the word that opens it
     */
    public function invite(User $by, array $who): array
    {
        return DB::transaction(function () use ($by, $who): array {
            $adviser = new User;
            $adviser->forceFill([
                'name' => $who['name'],
                'username' => $who['username'] === null ? null : mb_strtolower($who['username']),
                'email' => $who['email'] === null ? null : mb_strtolower($who['email']),
                // Nobody is told this one, whoever made the account included.
                'password' => Hash::make(Str::random(64)),
                'role_id' => Role::query()->where('key', $who['role'])->valueOrFail('id'),
                'locale' => $who['locale'] ?? config('app.locale'),
                'timezone' => config('premier.business_timezone', 'Asia/Kuwait'),
                'is_owner' => false,
                'is_active' => true,
                'must_change_password' => false,
                'password_changed_at' => null,
            ])->save();

            return [$adviser, ...$this->open($by, $adviser)];
        });
    }

    /**
     * A new link in place of the one before, for an adviser who has not used theirs.
     *
     * Not for one who has: a second link would be a way of taking their account by asking for it. For
     * the same reason it is made only by somebody the account is no gain to.
     *
     * @return array{0: AdvisorInvitation|null, 1: string|null, 2: list<string>}
     */
    public function renew(User $by, User $adviser): array
    {
        if ($this->wasAccepted($adviser)) {
            return [null, null, ['already_accepted']];
        }

        if (! $this->mayHoldTheLinkOf($adviser, $by)) {
            return [null, null, ['link_is_an_owners_to_make']];
        }

        [$invitation, $token] = DB::transaction(function () use ($by, $adviser): array {
            $this->close($by, $adviser);

            return $this->open($by, $adviser);
        });

        return [$invitation, $token, []];
    }

    /** @return list<string> */
    public function withdraw(User $by, User $adviser): array
    {
        return $this->close($by, $adviser) === 0 ? ['no_open_invitation'] : [];
    }

    /** The invitation a link belongs to while it can still be used, and nothing for any other reason. */
    public function find(string $token): ?AdvisorInvitation
    {
        $invitation = AdvisorInvitation::query()
            ->where('token_hash', LinkSecret::digest($token))
            ->with('user.role')
            ->first();

        return $invitation !== null && $this->opens($invitation) ? $invitation : null;
    }

    /** Whether a link still lets its adviser into their account. Both people are read again. */
    public function opens(AdvisorInvitation $invitation): bool
    {
        $adviser = User::query()->with('role')->find($invitation->user_id);
        $maker = User::query()->find($invitation->invited_by);

        return $invitation->state() === 'open'
            && $adviser?->is_active === true && $adviser->isFromOutside()
            && $maker?->is_active === true && $this->mayHoldTheLinkOf($adviser, $maker);
    }

    /** Use it: the first password is set, and the link opens nothing afterwards. */
    public function accept(string $token, string $password): ?User
    {
        return DB::transaction(function () use ($token, $password): ?User {
            // Two people with the same link meet here, and the second finds it used.
            AdvisorInvitation::query()->where('token_hash', LinkSecret::digest($token))->lockForUpdate()->first();
            $invitation = $this->find($token);

            if ($invitation === null) {
                return null;
            }

            $invitation->update(['accepted_at' => now()]);
            $adviser = $invitation->user;
            $adviser->forceFill([
                'password' => Hash::make($password),
                'password_changed_at' => now(),
                'must_change_password' => false,
            ])->save();

            return $adviser;
        });
    }

    public function wasAccepted(User $adviser): bool
    {
        return AdvisorInvitation::query()->where('user_id', $adviser->id)->whereNotNull('accepted_at')->exists();
    }

    /**
     * Whether somebody may have the link into this account. They have read it and could use it
     * themselves, so it is theirs only while they may let advisers in, and while the account opens
     * nothing that they do not have. An engagement given since can have changed that.
     */
    private function mayHoldTheLinkOf(User $adviser, User $maker): bool
    {
        return $maker->hasPermission(Permissions::LEGAL_MANAGE_ADVISORS) && ! $this->accounts->reachesMoreThan($maker, $adviser);
    }

    /** @return array{0: AdvisorInvitation, 1: string} */
    private function open(User $by, User $adviser): array
    {
        $token = LinkSecret::make();

        return [AdvisorInvitation::query()->create([
            'user_id' => $adviser->id,
            'invited_by' => $by->id,
            'token_hash' => LinkSecret::digest($token),
            'expires_at' => CarbonImmutable::now()->addDays(self::daysItOpens()),
        ]), $token];
    }

    private function close(User $by, User $adviser): int
    {
        return AdvisorInvitation::query()->open()->where('user_id', $adviser->id)
            ->update(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'updated_at' => now()]);
    }
}
