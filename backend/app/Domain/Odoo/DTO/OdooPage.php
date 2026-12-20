<?php

declare(strict_types=1);

namespace App\Domain\Odoo\DTO;

/**
 * One page of records plus the cursor information needed to fetch the next one.
 */
final readonly class OdooPage
{
    /**
     * @param  list<array<string, mixed>>  $records
     */
    public function __construct(
        public array $records,
        public int $offset,
        public int $limit,
        public ?int $totalCount = null,
        public int $apiCalls = 1,
    ) {}

    public function count(): int
    {
        return count($this->records);
    }

    public function isEmpty(): bool
    {
        return $this->records === [];
    }

    /**
     * A full page means there may be more. A short page means we reached the end.
     */
    public function hasMore(): bool
    {
        if ($this->totalCount !== null) {
            return $this->offset + $this->count() < $this->totalCount;
        }

        return $this->count() >= $this->limit;
    }

    public function nextOffset(): int
    {
        return $this->offset + $this->count();
    }

    public static function empty(int $offset = 0, int $limit = 0): self
    {
        return new self([], $offset, $limit, 0, 0);
    }
}
