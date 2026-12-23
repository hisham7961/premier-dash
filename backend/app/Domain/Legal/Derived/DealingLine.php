<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

/**
 * One line of an entity's dealings: sales to a country, payments one way with a country, or what was
 * done with one of the owner's other entities.
 */
final readonly class DealingLine
{
    /** @var list<string> */
    public const OF = [DealingFigure::FROM_SALES, DealingFigure::FROM_PAYMENTS, DealingFigure::FROM_OWN];

    /** @var list<string> */
    public const SIDES = ['paid', 'received', 'sold', 'bought'];

    /** Where the other party's country is not recorded. */
    public const NOWHERE = 'none';

    /**
     * @param  string|null  $side  which way: `paid` or `received`, `sold` or `bought`, null for both
     * @param  string|null  $country  two letters, {@see self::NOWHERE}, or null for every country
     * @param  int|null  $entityId  one of the owner's other entities, or null for all of them
     */
    public function __construct(
        public string $of,
        public ?string $side = null,
        public ?string $country = null,
        public ?int $entityId = null,
    ) {}
}
