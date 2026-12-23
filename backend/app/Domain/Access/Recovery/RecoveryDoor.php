<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Domain\Access\LoginChallenge;
use App\Models\AccountRecovery;
use App\Models\DeviceToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The door of an account that is being recovered: shut from the opening to the end, for everybody.
 *
 * `users.recovering_since` is what shuts it. It is written here and nowhere else, in the transaction
 * that opens or ends the recovery, and the one place a session can begin asks for it under a lock.
 */
final class RecoveryDoor
{
    public function __construct(private readonly LoginChallenge $challenges) {}

    /**
     * The account and its recovery, held until the transaction ends. The account first, always, so that
     * two requests about one person wait for each other instead of for good.
     *
     * @return array{0: User, 1: AccountRecovery}|null
     */
    public function hold(int $recoveryId): ?array
    {
        $whose = AccountRecovery::query()->whereKey($recoveryId)->value('user_id');
        $held = $whose === null ? null : $this->holdAccount((int) $whose);
        $recovery = AccountRecovery::query()->whereKey($recoveryId)->lockForUpdate()->first();

        return $held === null || $recovery === null ? null : [$held, $recovery->setRelation('user', $held)];
    }

    public function holdAccount(int $userId): ?User
    {
        return User::query()->withTrashed()->whereKey($userId)->lockForUpdate()->first();
    }

    /**
     * End every way in that was open: sessions, the tokens of the telephone, the devices that get
     * notices, and a sign-in somebody is half way through.
     *
     * @return array{sessions: int, devices: int}
     */
    public function shut(User $held, AccountRecovery $recovery): array
    {
        $now = CarbonImmutable::now();
        $held->forceFill(['recovering_since' => $now, 'remember_token' => null])->save();
        $this->challenges->forgetAllOf($held);

        return [
            'sessions' => $held->tokens()->delete(),
            'devices' => DeviceToken::query()->where('user_id', $held->id)->whereNull('revoked_at')
                // The notices of this recovery still go to them, and nothing else does.
                ->update(['revoked_at' => $now, 'account_recovery_id' => $recovery->id]),
        ];
    }

    /**
     * It is over, and people sign in to the account again.
     *
     * Whatever could still have been used is taken off the row. Unless it finished, the password and the
     * second factor are the ones from before, because nothing had touched them.
     *
     * @return string how far it had come
     */
    public function end(AccountRecovery $recovery, User $held, string $as, ?User $by): string
    {
        $was = (string) $recovery->state;

        $recovery->update([
            'state' => $as,
            'ended_at' => CarbonImmutable::now(),
            'ended_by' => $by?->id,
            ...self::nothingToUse(),
        ]);
        $held->forceFill(['recovering_since' => null])->save();

        return $was;
    }

    /** Open a door that nothing keeps shut any more, whatever left it so. */
    public function openIfNothingStands(int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            $held = $this->holdAccount($userId);

            if ($held !== null && ! AccountRecovery::query()->open()->where('user_id', $userId)->exists()) {
                $held->forceFill(['recovering_since' => null])->save();
            }
        });
    }

    /** @return array<string, null> */
    public static function nothingToUse(): array
    {
        return array_fill_keys(['link_hash', 'link_expires_at', 'spoken_hash', 'session_hash', 'session_expires_at', 'new_secret', 'new_password'], null);
    }
}
