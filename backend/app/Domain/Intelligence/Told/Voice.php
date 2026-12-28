<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/** One source that is believed for one kind of fact of one company, from a day to a day, both in it. */
final readonly class Voice
{
    /**
     * @param  ?int  $version  of the approval; none where nobody decided and the usual one speaks
     * @param  list<int>  $later  sources that tell of the same and came after these days were decided or closed
     */
    public function __construct(public int $company, public int $source, public ?string $from = null, public ?string $to = null, public bool $isApproved = false, public ?int $version = null, public array $later = []) {}

    /** Whether it is believed on any of these days, both included; without them it is asked of all days. */
    public function isWithin(?string $start, ?string $end): bool
    {
        return ($this->from === null || $end === null || $this->from <= $end) && ($this->to === null || $start === null || $this->to >= $start);
    }
}
