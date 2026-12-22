<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;

/**
 * One line of a tax worked out from approved rules: what it is, what it is a share of, and which
 * version of which rule said so.
 *
 * A figure that could not be reached is still a line, with an amount that is unavailable for a
 * stated reason. Leaving it out would make the total under it look whole.
 */
final readonly class TaxComputationLine
{
    /** Opens a part of the computation. It carries no figure. */
    public const HEADING = 'heading';

    /** Goes into the total under it. */
    public const LINE = 'line';

    /** Shown so the reader can follow the working, and in no total. */
    public const MEMO = 'memo';

    public const TOTAL = 'total';

    public function __construct(
        public string $key,
        public string $level,
        public string $label,
        public string $labelAr,
        public ?Metric $amount = null,
        public ?Metric $base = null,
        public ?string $rate = null,
        public ?string $ruleKey = null,
        public ?int $ruleVersionId = null,
        /** How the amount was reached, in a sentence somebody can check with a pencil. */
        public ?string $how = null,
        public ?string $howAr = null,
        /** The place that charges it, where a tax is charged by place. */
        public ?string $place = null,
        public ?string $placeAr = null,
    ) {}

    public static function heading(string $key, string $label, string $labelAr): self
    {
        return new self($key, self::HEADING, $label, $labelAr);
    }

    /** A line that goes into the total and has no figure to put there. */
    public function isUnsettled(): bool
    {
        return $this->level === self::LINE && $this->amount !== null && ! $this->amount->isAvailable();
    }
}
