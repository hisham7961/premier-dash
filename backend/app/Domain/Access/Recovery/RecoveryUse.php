<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Domain\Access\LinkSecret;
use App\Domain\Access\SecondFactorCheck;
use App\Domain\Access\TimingDigest;
use App\Domain\Access\TwoFactor;
use App\Models\AccountRecovery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The side of the person whose account it is. They have no session here and are given none.
 *
 * The link is used once, with their password, or with the number they were told where they choose a new
 * one. What it starts reaches one thing: setting up the new second factor. The old one stands until a
 * code from the new one is right, so somebody who closes the page half way has lost nothing but the link.
 *
 * And they can say that they never asked for it. That takes everything a sign-in takes, their password
 * and their second factor, which is what shows that nothing was lost.
 */
final class RecoveryUse
{
    /** How many recovery codes there are to compare, and so what a wrong one costs. */
    private const CODES = 8;

    /** What a code given at the stop was for, on the trail. */
    private const STOPPING = 'recovery_stop';

    public function __construct(
        private readonly RecoveryDoor $door,
        private readonly SecondPerson $second,
        private readonly Recoveries $recoveries,
        private readonly TwoFactor $twoFactor,
        private readonly SecondFactorCheck $codes,
        private readonly RecoveryNews $news,
        private readonly RecoveryTrail $trail,
    ) {}

    /** The recovery a link belongs to while it can still be used, and nothing for any other reason. */
    public function look(string $word): ?AccountRecovery
    {
        $recovery = AccountRecovery::query()->with('user.role')
            ->where('link_hash', LinkSecret::digest($word))
            ->where('state', AccountRecovery::ISSUED)
            ->first();

        return $recovery !== null && $recovery->link_expires_at->isFuture() && $this->stands($recovery) ? $recovery : null;
    }

    /**
     * Use the link. The answer is the word of a session that reaches the new second factor and nothing
     * else.
     *
     * @param  string  $password  the one they have, or the new one
     * @param  string|null  $spokenNumber  what they were told beside the link, where the password is a new one
     * @return array{recovery: AccountRecovery|null, session: string|null, problems: list<string>} no
     *                                                                                             recovery where the link cannot be used, or was used up by this
     */
    public function begin(string $word, string $password, ?string $spokenNumber = null): array
    {
        return DB::transaction(function () use ($word, $password, $spokenNumber): array {
            $found = $this->look($word);
            [$held, $recovery] = $found === null ? [null, null] : ($this->door->hold((int) $found->id) ?? [null, null]);

            // Two people with the same link meet here, and the second finds it used.
            if ($recovery === null || $recovery->link_hash !== LinkSecret::digest($word) || ! $this->stands($recovery)) {
                return ['recovery' => null, 'session' => null, 'problems' => []];
            }

            if ($recovery->usable_from->isFuture()) {
                return ['recovery' => $recovery, 'session' => null, 'problems' => ['too_early']];
            }

            // The link shows that somebody has the link. Who they are is shown by one of these.
            $wrong = $recovery->password_mode === AccountRecovery::SET
                ? (SpokenNumber::matches((string) $spokenNumber, (string) $recovery->spoken_hash) ? null : 'spoken_number_wrong')
                : (Hash::check($password, $held->password) ? null : 'password_wrong');

            if ($wrong !== null) {
                return ['recovery' => $this->countWrong($recovery), 'session' => null, 'problems' => [$wrong]];
            }

            $now = CarbonImmutable::now();
            $session = LinkSecret::make();

            $recovery->update([
                ...RecoveryDoor::nothingToUse(),
                'state' => AccountRecovery::BEGUN,
                'begun_at' => $now,
                'session_hash' => LinkSecret::digest($session),
                'session_expires_at' => $now->addMinutes(RecoveryTerms::SESSION_MINUTES)->min($recovery->stands_until),
                'new_secret' => $this->twoFactor->generateSecret(),
                'new_password' => $recovery->password_mode === AccountRecovery::SET ? Hash::make($password) : null,
                'wrong_attempts' => 0,
            ]);

            $this->trail->begun($recovery, $held);
            $this->news->tell($recovery, RecoveryNews::BEGUN);

            return ['recovery' => $recovery, 'session' => $session, 'problems' => []];
        });
    }

    /** The recovery a session belongs to while it runs. */
    public function during(string $session): ?AccountRecovery
    {
        $recovery = AccountRecovery::query()->with('user.role')
            ->where('session_hash', LinkSecret::digest($session))
            ->where('state', AccountRecovery::BEGUN)
            ->first();

        return $recovery !== null && $recovery->session_expires_at->isFuture() && $this->stands($recovery) ? $recovery : null;
    }

    /** The address the authenticator reads, for the second factor being set up. */
    public function enrolmentOf(AccountRecovery $recovery): string
    {
        return $this->twoFactor->provisioningUri($recovery->user, (string) $recovery->new_secret);
    }

    /**
     * Finish: a code from the new authenticator puts it in the place of the old one, with new recovery
     * codes, and the account opens. Nobody is signed in by it.
     *
     * @return array{recovery: AccountRecovery|null, codes: list<string>, problems: list<string>}
     */
    public function finish(string $session, string $code): array
    {
        return DB::transaction(function () use ($session, $code): array {
            $found = $this->during($session);
            [$held, $recovery] = $found === null ? [null, null] : ($this->door->hold((int) $found->id) ?? [null, null]);

            if ($recovery === null || $recovery->session_hash !== LinkSecret::digest($session) || ! $this->stands($recovery)) {
                return ['recovery' => null, 'codes' => [], 'problems' => []];
            }

            if (! $this->twoFactor->verify((string) $recovery->new_secret, $code)) {
                return ['recovery' => $this->countWrong($recovery), 'codes' => [], 'problems' => ['code_wrong']];
            }

            $codes = $this->twoFactor->generateRecoveryCodes();
            $now = CarbonImmutable::now();

            $held->forceFill([
                'two_factor_secret' => $recovery->new_secret,
                'two_factor_confirmed_at' => $now,
                'two_factor_recovery_codes' => $codes['hashed'],
                'failed_login_count' => 0,
                'locked_until' => null,
            ]);

            if ($recovery->new_password !== null) {
                $held->givePassword($recovery->new_password, $held);
            }

            $held->save();

            // None can have begun while the door was shut. This is what makes sure of it.
            $held->tokens()->delete();
            $this->door->end($recovery, $held, AccountRecovery::FINISHED, $held);
            $this->trail->finished($recovery, $held);
            $this->news->tell($recovery, AccountRecovery::FINISHED);

            return ['recovery' => $recovery, 'codes' => $codes['plain'], 'problems' => []];
        });
    }

    /**
     * "I did not ask for this", from the person themselves.
     *
     * An account that is locked can still say it while it is being recovered: whoever wanted to keep them
     * from it would only have to type a wrong password five times. While it is not, there is nothing to
     * stop, and one that is locked is answered here as the sign-in page answers it. What is wrong is never
     * said, every wrong answer counts and costs the same time, and a code that was right is used up, so
     * nothing can be tried out here for another door.
     *
     * @return array{holder: User|null, proven: bool, stopped: AccountRecovery|null}
     */
    public function contest(string $identifier, string $password, ?string $code, ?string $recoveryCode): array
    {
        $holder = User::findBySignInIdentifier($identifier);
        $asked = $holder !== null && $holder->is_active && $holder->hasTwoFactorEnabled()
            && ($holder->recovering_since !== null || ! $holder->isLocked());
        $knows = Hash::check($password, $holder?->password ?? TimingDigest::get());
        $proven = $asked && $knows && $this->codes->whyNot($holder, $code, $recoveryCode, self::STOPPING) === null;

        if (! $proven) {
            if (filled($recoveryCode)) {
                TimingDigest::burn($password, self::CODES - ($asked && $knows ? $this->twoFactor->remainingRecoveryCodes($holder) : 0));
            }

            if ($holder !== null && ! $knows) {
                $holder->registerFailedLogin();
            }

            return ['holder' => $holder, 'proven' => false, 'stopped' => null];
        }

        return DB::transaction(function () use ($holder): array {
            $standing = AccountRecovery::query()->open()->where('user_id', $holder->id)->value('id');
            [$held, $recovery] = $standing === null ? [null, null] : ($this->door->hold((int) $standing) ?? [null, null]);

            if ($recovery === null || ! $recovery->isOpen()) {
                return ['holder' => $holder, 'proven' => true, 'stopped' => null];
            }

            $held->forceFill(['failed_login_count' => 0, 'locked_until' => null])->save();
            $was = $this->door->end($recovery, $held, AccountRecovery::CONTESTED, $held);

            if ($was === AccountRecovery::WAITING) {
                $this->second->drop($recovery, $held);
            }

            $this->trail->contested($recovery, $held, $was);
            $this->news->tell($recovery, AccountRecovery::CONTESTED);

            return ['holder' => $holder, 'proven' => true, 'stopped' => $recovery];
        });
    }

    /** One more wrong password, number or code. The last one there is uses the link or the session up. */
    private function countWrong(AccountRecovery $recovery): ?AccountRecovery
    {
        $wrong = $recovery->wrong_attempts + 1;

        if ($wrong < RecoveryTerms::WRONG_AT_MOST) {
            $recovery->update(['wrong_attempts' => $wrong]);

            return $recovery;
        }

        $recovery->update([...RecoveryDoor::nothingToUse(), 'state' => AccountRecovery::READY, 'wrong_attempts' => $wrong]);

        return null;
    }

    /**
     * Whoever made the link read the word in it. So it is worth something for as long as they may let
     * people in, and somebody who lost that right, or their account, has no door left open by it. The
     * same goes for whoever agreed, and for an account that has come to reach more than one person may
     * open.
     */
    private function stands(AccountRecovery $recovery): bool
    {
        $holder = $recovery->user;

        return $recovery->stands_until->isFuture() && $holder !== null && $holder->is_active && ! $holder->trashed()
            && $this->recoveries->noLongerGood($recovery) === null;
    }
}
