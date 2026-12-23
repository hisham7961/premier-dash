<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Models\AccountRecovery;
use App\Models\User;

/**
 * Where a recovery asks somebody else to agree.
 *
 * Whoever keeps the approvals answers it. This module may not name them, and what moves a recovery on
 * after a yes is `Recoveries::approve()`, called from the one gate every approval goes through.
 */
interface SecondPerson
{
    /** @return int the number the request is kept under */
    public function ask(AccountRecovery $recovery, User $by): int;

    /** What exactly somebody agrees to, as the digest they are shown and send back. */
    public function digestOf(AccountRecovery $recovery): ?string;

    /** @return list<string> what stands against this answer from this person */
    public function answer(AccountRecovery $recovery, User $by, bool $agrees, string $seenDigest): array;

    /**
     * Use the yes, once, for the first link.
     *
     * @return list<string>
     */
    public function spend(AccountRecovery $recovery, User $by): array;

    /** Whoever agreed, or nobody while no one has. */
    public function whoAgreed(AccountRecovery $recovery): ?User;

    /** @return list<string> the permissions that decide what takes two people, anywhere in the platform */
    public function permissionsThatDecide(): array;

    /** The recovery is over before anybody answered. `$by` is nobody where its time ran out. */
    public function drop(AccountRecovery $recovery, ?User $by): void;
}
