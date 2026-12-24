<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

/** Why a step was not done, or not yet. Each has its sentence under `strategy_cso.why`. */
final class Why
{
    /** Somebody stopped the officer. */
    public const STOPPED = 'it_was_stopped';

    /** The company paused while it was being done; it is taken up again. */
    public const PAUSED = 'it_was_paused';

    /** The mandate does not let this be done. */
    public const NOT_IN_THE_MANDATE = 'not_in_the_mandate';

    /** The same work became due again before this was begun. */
    public const A_NEWER_ONE = 'a_newer_one_took_its_place';

    /** A person was asked and said no. */
    public const SOMEBODY_SAID_NO = 'somebody_said_no';

    /** Whoever said yes may not say it any more. */
    public const THE_YES_IS_GONE = 'the_yes_is_gone';

    /** Another worker has it. */
    public const IS_TAKEN = 'another_worker_has_it';

    /** The worker did not come back from it. */
    public const DID_NOT_FINISH = 'it_did_not_finish';

    /** It broke. What broke stands in the log of the system and not here. */
    public const BROKE = 'it_broke';

    public const ALL = [
        self::STOPPED, self::PAUSED, self::NOT_IN_THE_MANDATE, self::A_NEWER_ONE, self::SOMEBODY_SAID_NO, self::THE_YES_IS_GONE, self::IS_TAKEN, self::DID_NOT_FINISH, self::BROKE,
    ];

    /** With these a step that was left out is owed again as soon as it is due again. */
    public const NOT_FOR_GOOD = [self::STOPPED, self::NOT_IN_THE_MANDATE, self::A_NEWER_ONE];
}
