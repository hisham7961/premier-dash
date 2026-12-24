<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\AnswerUnits;
use App\Domain\Analytics\Support\Metric;
use JsonSerializable;

/**
 * The answer to one analytical question, with enough context attached that a figure cannot be
 * read out of the conditions that produced it.
 */
final class QueryResult implements JsonSerializable
{
    /**
     * @param  list<ResultRow>  $rows  The page the caller asked for.
     * @param  array<string, Metric>  $totals  Computed over the whole filtered set, not by adding the
     *                                         page — which is the only way a distinct count or a margin can be right.
     * @param  list<string>  $metrics  Display order.
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly array $rows,
        public readonly array $totals,
        public readonly array $metrics,
        public readonly int $totalGroups,
        public readonly array $meta = [],
        /** What the quantities were counted in, for whoever sets this answer beside another one. */
        public readonly ?AnswerUnits $units = null,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'rows' => $this->rows,
            'totals' => (object) $this->totals,
            'metrics' => $this->metrics,
            'total_groups' => $this->totalGroups,
            'meta' => $this->meta,
        ];
    }
}
