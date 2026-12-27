<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

/** One thing a plan promises and what is known of it, step by step: true is shown, false is shown not to be, null is not told. */
final readonly class PlannedItem
{
    public const STEPS = ['committed', 'merged', 'tested', 'released', 'seen'];

    /**
     * @param  string  $needs  the step from which on it is done
     * @param  array<string, ?bool>  $steps  by `STEPS`
     * @param  list<string>  $inferred  steps that follow from an order of days and that nobody said
     */
    public function __construct(public string $code, public string $title, public int $weight, public string $needs, public array $steps, public array $inferred = []) {}

    /** A step counts by itself: what was merged and never tested is not tested, whatever came later. */
    public function isDone(): ?bool
    {
        return $this->steps[$this->needs] ?? null;
    }

    /** The furthest step that is shown, or null. */
    public function reached(): ?string
    {
        return array_last(array_keys(array_filter($this->steps, static fn (?bool $one): bool => $one === true)));
    }
}
