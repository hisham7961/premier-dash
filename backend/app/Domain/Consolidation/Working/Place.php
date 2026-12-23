<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

/** Where an amount stands in a report: its line, the section the line is in, and the class it is counted as. */
final readonly class Place
{
    public function __construct(
        public string $line,
        public string $section,
        /** One of the group's classes, or null where Odoo gives the account none and nobody has placed it. */
        public ?string $class,
        public ?string $code,
        public string $label,
        public string $labelAr,
        /** Among the lines of its section. */
        public int $rank,
        /** Whether somebody placed it, or it stands where its own type puts it. */
        public bool $isPlaced,
    ) {}

    /** What is owned and what is spent is debit less credit, and everything else the other way round. */
    public function sign(): int
    {
        return Sections::sign($this->class);
    }
}
