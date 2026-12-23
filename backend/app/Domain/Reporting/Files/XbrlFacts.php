<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

/** The facts of one document, the schema they are written in, and the column they are printed in. */
final readonly class XbrlFacts
{
    /** @param  list<XbrlFact>  $facts */
    public function __construct(
        // The published address of the taxonomy's entry point.
        public string $schema,
        public int $column,
        public array $facts,
    ) {}

    /**
     * Everything one printed line is reported as. A figure can have a name of its own for each part of a breakdown.
     *
     * @return list<XbrlFact>
     */
    public function at(int $row): array
    {
        return array_values(array_filter($this->facts, static fn (XbrlFact $fact): bool => $fact->row === $row));
    }
}
