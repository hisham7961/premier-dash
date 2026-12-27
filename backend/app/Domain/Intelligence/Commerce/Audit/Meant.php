<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce\Audit;

use App\Domain\Money\Money;

/** What somebody of the company said of a price and a second person approved: the least of it, or that it differs on purpose. */
final readonly class Meant
{
    /**
     * @param  ?int  $article  the thing as it stands now, also where it was joined to another since. Null for all of a store
     * @param  ?int  $store  null for all stores
     * @param  ?Money  $least  without tax
     * @param  ?string  $percent  by how much of a hundred it may differ
     */
    public function __construct(public int $rule, public int $company, public ?int $article, public ?int $store, public ?Money $least, public ?string $percent, public string $reason) {}

    /** @param  list<int>  $stores */
    public function isAbout(int $company, ?int $article, array $stores): bool
    {
        return $this->company === $company && ($this->article === null || $this->article === $article) && ($this->store === null || in_array($this->store, $stores, true));
    }
}
