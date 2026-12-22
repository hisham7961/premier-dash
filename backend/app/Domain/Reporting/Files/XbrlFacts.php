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

    public function at(int $row): ?XbrlFact
    {
        foreach ($this->facts as $fact) {
            if ($fact->row === $row) {
                return $fact;
            }
        }

        return null;
    }
}
