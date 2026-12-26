<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/** Puts one thing together that a provider tells in several places, before the manifest maps it. Pure: rows in, rows out. */
interface ShapesARow
{
    /**
     * @param  array<string, mixed>  $told
     * @return list<array<string, mixed>>
     */
    public function shape(string $dataset, array $told): array;
}
