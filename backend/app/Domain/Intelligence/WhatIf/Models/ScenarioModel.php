<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * One question of the library as arithmetic: levers in, figures out. It reads nothing, knows nobody and changes nothing,
 * so the same levers give the same figures to the last digit for as long as its version is the same.
 */
interface ScenarioModel
{
    public function key(): string;

    /** Goes up with every change that gives another figure for the same levers. */
    public function version(): int;

    /** @return list<ModelLever> */
    public function levers(): array;

    /** @return list<ModelLever> of each part, or none where the model has no parts */
    public function leversOfAPart(): array;

    /** @return list<ModelLine> the first one leads */
    public function lines(): array;

    /** @return list<ModelLine> */
    public function linesOfAPart(): array;

    /** @return list<string> what cannot be asked together, by its key */
    public function problems(Supposed $in): array;

    public function run(Supposed $in): Outcome;
}
