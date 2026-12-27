<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

/** One measure of one source in some days: added up where it counts anew each day, as it was told last where it stands. */
final readonly class UsedOf
{
    /** @param  ?string  $ofLimit  of a hundred, how much of its limit was used on the day it came closest; null where nobody tells a limit */
    public function __construct(public int $source, public ?int $project, public ?string $plan, public ?string $platform, public string $measure, public string $value, public ?string $ofLimit, public string $lastDay) {}

    /** What it is of whom: equal for the same measure of other days. */
    public function which(): string
    {
        return implode('|', [$this->source, $this->project, $this->platform, $this->plan, $this->measure]);
    }
}
