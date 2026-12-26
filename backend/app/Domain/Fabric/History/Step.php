<?php

declare(strict_types=1);

namespace App\Domain\Fabric\History;

use Carbon\CarbonImmutable;

/** From this moment on a field was told as this. Null is that it was not told, `isGone` that the source no longer had the thing. */
final readonly class Step
{
    public function __construct(public CarbonImmutable $at, public mixed $value, public bool $isGone, public int $record, public int $revision) {}
}
