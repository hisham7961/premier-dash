<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use Carbon\CarbonImmutable;

/** Since when a dataset of a source is read here, so that ten years of history are not told as news. */
interface SaysSinceWhenItIsRead
{
    /** @return ?CarbonImmutable null where it is not read by itself, as with files */
    public function since(int $source, string $dataset): ?CarbonImmutable;
}
