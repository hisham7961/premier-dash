<?php

declare(strict_types=1);

namespace App\Domain\Fabric\History;

use Carbon\CarbonImmutable;

/** How one field of one thing went over a span: how it stood when the span began, and every change in it. */
final readonly class Course
{
    /**
     * @param  ?Step  $atStart  null where nothing is known of that time, which is not the same as nothing
     * @param  list<Step>  $steps
     * @param  ?CarbonImmutable  $knownFrom  the first state there is of it at all
     */
    public function __construct(public ?Step $atStart, public array $steps, public ?CarbonImmutable $knownFrom) {}

    /** How it stood at a moment inside the span. Null where that is not known. */
    public function on(CarbonImmutable $moment): ?Step
    {
        return array_find(array_reverse($this->steps), static fn (Step $step): bool => $step->at->lessThanOrEqualTo($moment)) ?? $this->atStart;
    }

    public function hasChanged(): bool
    {
        return $this->steps !== [] && ($this->atStart !== null || count($this->steps) > 1);
    }
}
