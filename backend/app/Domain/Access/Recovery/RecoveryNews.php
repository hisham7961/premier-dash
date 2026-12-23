<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Models\AccountRecovery;

/**
 * Where a recovery tells the person whose account it is, and whoever may recover accounts, that it moved.
 *
 * Asked for in here and carried out by whoever keeps the notices, after the move is written: a notice
 * that cannot be sent takes nothing back.
 */
interface RecoveryNews
{
    public const OPENED = 'opened';

    /** A second person agreed, and the link can be made. */
    public const APPROVED = 'approved';

    /** The link was used. */
    public const BEGUN = 'begun';

    /** What it can end as is told under the name of the state it ended in. */
    public function tell(AccountRecovery $recovery, string $moment): void;

    /** Whether it went out to the person by a way that still reaches them. Null where nothing is kept about it any more. */
    public function reached(AccountRecovery $recovery): ?PersonTold;
}
