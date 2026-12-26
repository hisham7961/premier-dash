<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/**
 * The one way a fact gets in, whichever way it came: read at a provider, out of a file or with a message.
 *
 * A page goes in whole or not at all. The same row again changes nothing, an older one never replaces a newer one, and
 * a row that breaks its dataset is turned down with a reason and holds up nobody else. Answered by `facts`.
 */
interface TakesFactsIn
{
    /** @param  iterable<Row>  $rows */
    public function take(SourceScope $source, string $dataset, iterable $rows, Taking $how): Taken;
}
