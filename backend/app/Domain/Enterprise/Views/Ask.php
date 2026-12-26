<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Analytics\Support\DateRange;
use App\Models\User;

/** Who asks a view what: everything in it has been judged, so a view never looks at the request. */
final readonly class Ask
{
    /**
     * @param  non-empty-list<int>  $companies  in reach of the reader and turned on
     * @param  ?string  $currency  what amounts are shown in; none is each in its own
     * @param  bool  $withTax  false is net, as everywhere in the product
     * @param  array<string, string|int|list<int|string>>  $only  the filters of this view, by key; a source, brand or project in it belongs to these companies
     */
    public function __construct(
        public User $reader,
        public array $companies,
        public DateRange $days,
        public ?DateRange $against = null,
        public ?string $currency = null,
        public bool $withTax = false,
        public array $only = [],
        public int $page = 1,
        public int $size = 25,
        public ?string $sort = null,
    ) {}

    public function isAboutOne(): bool
    {
        return count($this->companies) === 1;
    }

    public function has(string $permission): bool
    {
        return $this->reader->hasPermission($permission);
    }

    /** @return string|int|list<int|string>|null */
    public function only(string $filter): string|int|array|null
    {
        return $this->only[$filter] ?? null;
    }

    /** The same question, about other rows of its answer. */
    public function onPage(int $page): self
    {
        return new self($this->reader, $this->companies, $this->days, $this->against, $this->currency, $this->withTax, $this->only, $page, $this->size, $this->sort);
    }
}
