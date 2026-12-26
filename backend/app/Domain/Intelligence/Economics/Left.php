<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;

/** What is left of a sale, and what that rests on. */
final readonly class Left
{
    /**
     * @param  Metric  $amount  the sale less every cost there is an amount of
     * @param  Metric  $share  the same out of a hundred of the sale
     * @param  list<Part>  $parts  as they were given
     * @param  list<Part>  $before  the costs that are missing: the figure is before them, and says so
     */
    public function __construct(public Metric $sale, public Metric $amount, public Metric $share, public array $parts, public array $before) {}

    public function isWhole(): bool
    {
        return $this->before === [];
    }

    /** @return array<string, mixed> */
    public function told(): array
    {
        return [
            'sale' => $this->sale, 'left' => $this->amount, 'share' => $this->share, 'is_whole' => $this->isWhole(),
            'parts' => array_map(static fn (Part $one): array => $one->told(), $this->parts), 'before' => array_map(static fn (Part $one): string => $one->key, $this->before),
        ];
    }
}
