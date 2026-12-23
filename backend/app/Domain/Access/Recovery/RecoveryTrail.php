<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Domain\Access\AuditLogger;
use App\Models\AccountRecovery;
use App\Models\User;

/**
 * Every step of a recovery on the audit trail, and every attempt at one that was turned away.
 *
 * An entry names who acted, whose account it was and which step it is, by numbers and codes. What the
 * administrator wrote about the check and about why stays with the recovery, whose readers are fewer
 * than the trail's, and no link, code or password comes near either.
 */
final class RecoveryTrail
{
    private const OPENED = 'admin.account_recovery_opened';

    private const APPROVED = 'admin.account_recovery_approved';

    private const DECLINED = 'admin.account_recovery_declined';

    private const LINK_MADE = 'admin.account_recovery_link_made';

    private const WITHDRAWN = 'admin.account_recovery_withdrawn';

    private const TERMS_CHANGED = 'admin.account_recovery_terms_changed';

    private const TURNED_AWAY = 'admin.account_recovery_refused';

    private const BEGUN = 'auth.account_recovery_begun';

    private const FINISHED = 'auth.account_recovery_finished';

    private const CONTESTED = 'auth.account_recovery_contested';

    private const EXPIRED = 'auth.account_recovery_expired';

    private const TURNED_AWAY_AT_THE_DOOR = 'auth.account_recovery_refused';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array{sessions: int, devices: int}  $ended */
    public function opened(AccountRecovery $recovery, User $held, User $by, array $ended): void
    {
        $this->audit->log(self::OPENED, $held, actor: $by, context: self::of($recovery) + [
            'identity_method' => $recovery->identity_method,
            'identity_channel' => $recovery->identity_channel,
            'they_choose_a_new_password' => $recovery->password_mode === AccountRecovery::SET,
            'second_person_because' => $recovery->second_person_because,
            'sessions_ended' => $ended['sessions'],
            'devices_ended' => $ended['devices'],
            'usable_from' => $recovery->usable_from->toIso8601String(),
        ]);
    }

    public function approved(AccountRecovery $recovery, User $held, User $by): void
    {
        $this->audit->log(self::APPROVED, $held, actor: $by, context: self::of($recovery));
    }

    public function declined(AccountRecovery $recovery, User $held, User $by): void
    {
        $this->audit->log(self::DECLINED, $held, actor: $by, context: self::of($recovery));
    }

    public function linkMade(AccountRecovery $recovery, User $held, User $by): void
    {
        $this->audit->log(self::LINK_MADE, $held, actor: $by, context: self::of($recovery) + [
            'which' => $recovery->links_made,
            'expires_at' => $recovery->link_expires_at?->toIso8601String(),
        ]);
    }

    public function withdrawn(AccountRecovery $recovery, User $held, User $by, string $was): void
    {
        $this->audit->log(self::WITHDRAWN, $held, actor: $by, context: self::of($recovery) + ['was' => $was]);
    }

    public function begun(AccountRecovery $recovery, User $held): void
    {
        $this->audit->log(self::BEGUN, $held, actor: $held, context: self::of($recovery));
    }

    public function finished(AccountRecovery $recovery, User $held): void
    {
        $this->audit->log(self::FINISHED, $held, actor: $held, context: self::of($recovery) + [
            'they_chose_a_new_password' => $recovery->password_mode === AccountRecovery::SET,
        ]);
    }

    public function contested(AccountRecovery $recovery, User $held, string $was): void
    {
        $this->audit->log(self::CONTESTED, $held, actor: $held, context: self::of($recovery) + ['was' => $was]);
    }

    public function expired(AccountRecovery $recovery, User $held, string $was): void
    {
        $this->audit->log(self::EXPIRED, $held, context: self::of($recovery) + ['was' => $was]);
    }

    /**
     * @param  array{wait_minutes: int, wait_minutes_privileged: int}  $before
     * @param  array{wait_minutes: int, wait_minutes_privileged: int}  $after
     */
    public function termsChanged(User $by, array $before, array $after): void
    {
        $changes = [];

        foreach ($after as $key => $minutes) {
            if ($minutes !== $before[$key]) {
                $changes[$key] = ['from' => $before[$key], 'to' => $minutes];
            }
        }

        $this->audit->log(self::TERMS_CHANGED, changes: $changes, actor: $by);
    }

    /**
     * An attempt that went nowhere, whoever stopped it.
     *
     * @param  list<string>  $why
     */
    public function turnedAway(string $step, ?User $by, ?User $held, ?int $recoveryId, int $status, array $why): void
    {
        $said = array_filter(['recovery_id' => $recoveryId, 'step' => $step, 'status' => $status, 'because' => $why], static fn (mixed $one): bool => $one !== null);

        if ($by === null) {
            $this->audit->log(self::TURNED_AWAY_AT_THE_DOOR, $held, context: $said);

            return;
        }

        $this->audit->log(self::TURNED_AWAY, $held, context: $said, actor: $by);
    }

    /** @return array<string, mixed> */
    private static function of(AccountRecovery $recovery): array
    {
        return ['recovery_id' => (int) $recovery->id];
    }
}
