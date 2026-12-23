<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AccountRecovery;
use App\Models\AdvisorAccountEvent;
use App\Models\AdvisorInvitation;
use App\Models\User;

/**
 * Hears of what somebody else does to an adviser's account, and has it written down.
 *
 * It listens to the rows themselves and not to the pages that change them, so a page added later is
 * heard as well. One thing cannot be heard here: a password typed on the server is saved as the
 * holder's own, so the command that does it says so itself.
 */
final class AdviserAccountWatch
{
    public function __construct(private readonly Vouching $vouching) {}

    /** Called once, while the application starts. */
    public static function begin(): void
    {
        User::updated([self::class, 'account']);
        AdvisorInvitation::updated([self::class, 'invitation']);
        AccountRecovery::updated([self::class, 'recovery']);
    }

    public function account(User $account): void
    {
        $isTheirs = static fn (int|string|null $by): bool => $by !== null && (int) $by === (int) $account->id;

        // One that was made up and told to nobody opens the account to nobody either.
        if ($account->wasChanged('password') && $account->password_set_by !== null && ! $isTheirs($account->password_set_by)) {
            $this->tell($account, AdvisorAccountEvent::PASSWORD, $account->password_set_by);
        }

        if ($account->wasChanged(['username', 'email', 'name']) && ! $isTheirs(auth()->id())) {
            $this->tell($account, $account->wasChanged('name') ? AdvisorAccountEvent::NAME : AdvisorAccountEvent::ADDRESS, auth()->id());
        }
    }

    public function invitation(AdvisorInvitation $invitation): void
    {
        if ($invitation->wasChanged('accepted_at')) {
            $this->tell($invitation->user, AdvisorAccountEvent::OPENED, $invitation->invited_by);
        }
    }

    public function recovery(AccountRecovery $recovery): void
    {
        if ($recovery->wasChanged('link_hash') && $recovery->link_hash !== null) {
            $this->tell($recovery->user, AdvisorAccountEvent::LINK, $recovery->opened_by);
        }

        if ($recovery->wasChanged('state') && $recovery->state === AccountRecovery::FINISHED && $recovery->password_mode === AccountRecovery::SET) {
            $this->tell($recovery->user, AdvisorAccountEvent::OPENED, $recovery->opened_by);
        }
    }

    private function tell(?User $account, string $what, int|string|null $by): void
    {
        if ($account?->isFromOutside() === true) {
            $this->vouching->changed($account, $what, $by === null ? null : (int) $by);
        }
    }
}
