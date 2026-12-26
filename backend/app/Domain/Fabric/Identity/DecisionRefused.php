<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use RuntimeException;

/** Why a decision about things is not carried out: a word of `lang/<locale>/enterprise_links.php`, `problems`. */
final class DecisionRefused extends RuntimeException
{
    /** @param  int  $status  409 where somebody else was faster, 403 where a side is not shown to them, otherwise 422 */
    public function __construct(public readonly string $why, public readonly int $status = 422)
    {
        parent::__construct($why);
    }
}
