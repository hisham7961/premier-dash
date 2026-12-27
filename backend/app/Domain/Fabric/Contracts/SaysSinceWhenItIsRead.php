<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use Carbon\CarbonImmutable;

/** Since when a dataset of a source is read here, and what it was read as before, so that ten years of history are not told as news. */
interface SaysSinceWhenItIsRead
{
    /** @return ?CarbonImmutable null where it is not read by itself, as with files */
    public function since(int $source, string $dataset): ?CarbonImmutable;

    /** @return list<int> the sources of the same company that were this one before its account was connected again */
    public function follows(int $source): array;
}
