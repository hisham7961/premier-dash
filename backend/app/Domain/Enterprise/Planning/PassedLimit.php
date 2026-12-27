<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

/** A limit an approved budget passed. */
final readonly class PassedLimit
{
    /** The share that was approved as the one to be told at, 80 per cent if nothing else was said. */
    public const NEAR = 'near';

    /** All of it. */
    public const FULL = 'full';

    /** With what is bound already it is all of it. */
    public const BOUND = 'bound';

    /** Faster than the days pass. */
    public const PACE = 'pace';

    public function __construct(public string $kind, public PlanLine $line) {}

    /** One and the same limit of one budget in one period, so that nobody is told of it twice. */
    public function key(): string
    {
        return "budget:{$this->line->plan->key}:{$this->line->periods[0]->start}:{$this->kind}";
    }
}
