<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

/** Reads the facts a model begins with. It works nothing out that an engine or a figure of the registry tells. */
interface TellsAGround
{
    /** The key of its model. */
    public function model(): string;

    /** @return list<string> the rights without which its question is not offered at all; what lies on others is left out by name */
    public function permissions(): array;

    /** Whether one scenario may be about several companies. */
    public function takesSeveral(): bool;

    /** Whether it can tell afterwards what the days of a scenario brought. A forecast ahead and what lies in a store today cannot. */
    public function tellsWhatCame(): bool;

    public function of(Asked $ask): GroundTold;
}
