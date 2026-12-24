<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

/** A piece with something to say in a brief or a meeting. Tagged with the name of this interface. */
interface SpeaksInABrief
{
    /** Null where nothing can be said, such as before anything was read. */
    public function part(BriefAsk $ask): ?BriefPart;
}
