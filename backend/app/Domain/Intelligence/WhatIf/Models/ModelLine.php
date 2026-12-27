<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/** One figure a model gives back, and whether more of it is better. */
final readonly class ModelLine
{
    public function __construct(public string $key, public string $unit, public ?bool $isMoreBetter = null) {}
}
