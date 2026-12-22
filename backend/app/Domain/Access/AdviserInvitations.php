<?php

declare(strict_types=1);

namespace App\Domain\Access;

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
    /** Drawn from the system's own generator: 48 bytes, written as 64 characters. */
    private const BYTES = 48;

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
     * Not for one who has: a second link would be a way of taking their account by asking for it.
     *
     * @return array{0: AdvisorInvitation|null, 1: string|null, 2: list<string>}
     */
    public function renew(User $by, User $adviser): array
    {
        if ($this->wasAccepted($adviser)) {
            return [null, null, ['already_accepted']];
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
            ->where('token_hash', self::digest($token))
            ->with('user.role')
            ->first();

        $adviser = $invitation?->user;

        return $invitation?->state() === 'open'
            && $adviser !== null && $adviser->is_active && ! $adviser->trashed() && $adviser->isFromOutside()
                ? $invitation
                : null;
    }

    /** Use it: the first password is set, and the link opens nothing afterwards. */
    public function accept(string $token, string $password): ?User
    {
        return DB::transaction(function () use ($token, $password): ?User {
            // Two people with the same link meet here, and the second finds it used.
            AdvisorInvitation::query()->where('token_hash', self::digest($token))->lockForUpdate()->first();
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

    /** @return array{0: AdvisorInvitation, 1: string} */
    private function open(User $by, User $adviser): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');

        return [AdvisorInvitation::query()->create([
            'user_id' => $adviser->id,
            'invited_by' => $by->id,
            'token_hash' => self::digest($token),
            'expires_at' => CarbonImmutable::now()->addDays(self::daysItOpens()),
        ]), $token];
    }

    private function close(User $by, User $adviser): int
    {
        return AdvisorInvitation::query()->open()->where('user_id', $adviser->id)
            ->update(['withdrawn_at' => now(), 'withdrawn_by' => $by->id, 'updated_at' => now()]);
    }

    private static function digest(string $token): string
    {
        return hash('sha256', $token);
    }
}
