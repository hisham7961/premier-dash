<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

/** What came of a look at the things of one kind. */
final readonly class Proposed
{
    /**
     * @param  int  $told  keys that were looked at
     * @param  int  $linked  keys that hang on a thing since now
     * @param  int  $joined  things that became part of another by a rule
     * @param  int  $proposed  questions that were not asked before
     * @param  int  $withdrawn  questions nothing speaks for any more
     */
    public function __construct(public int $told = 0, public int $linked = 0, public int $joined = 0, public int $proposed = 0, public int $withdrawn = 0) {}
}
