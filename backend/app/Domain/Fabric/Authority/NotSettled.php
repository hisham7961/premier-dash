<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Authority;

use RuntimeException;

/** Why something about trust cannot be asked or decided: codes of `enterprise_trust.problems`. */
final class NotSettled extends RuntimeException
{
    public const string ALREADY_WAITING = 'a_change_is_already_waiting';

    /** @param  non-empty-list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(', ', $problems));
    }
}
