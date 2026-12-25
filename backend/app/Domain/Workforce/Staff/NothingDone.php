<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use RuntimeException;

/** Something stood in the way of an act of the registry, so all of it is taken back. It does not leave the desk. */
final class NothingDone extends RuntimeException
{
    /** @param  list<string>  $problems  keys of `workforce_staff.problems` */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('Nothing was done: '.implode(', ', $problems));
    }
}
