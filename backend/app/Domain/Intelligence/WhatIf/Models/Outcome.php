<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/** What a model gives for one case: its figures, those of each part, and what speaks against them or bounds them. */
final readonly class Outcome
{
    /**
     * @param  array<string, Number>  $lines
     * @param  array<string, array<string, Number>>  $parts
     * @param  list<array{key: string, part: ?string, with: array<string, Number>, tone: string}>  $limits
     */
    public function __construct(public array $lines, public array $parts = [], public array $limits = []) {}

    /** @param  array<string, Number>  $with */
    public static function limit(string $key, ?string $part = null, array $with = [], string $tone = 'watch'): array
    {
        return ['key' => $key, 'part' => $part, 'with' => $with, 'tone' => $tone];
    }
}
