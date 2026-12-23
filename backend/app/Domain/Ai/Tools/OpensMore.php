<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

/**
 * A tool whose answer says more to a reader who holds more than the tool itself asks for.
 *
 * What it says is kept, and read again later by a reader who may have lost one of those permissions.
 * So each that opened something of an answer is written down with it, and the answer closes with the
 * first of them that goes. One that opened nothing for this reader is not among them.
 */
interface OpensMore
{
    /**
     * @param  array<string, mixed>  $arguments  as the model sent them, and possibly refused since
     * @return list<string> each permission that opens something of what these arguments ask for
     */
    public function opens(array $arguments): array;
}
