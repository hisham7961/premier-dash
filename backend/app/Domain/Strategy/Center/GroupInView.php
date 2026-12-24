<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Models\LegalEntity;
use Illuminate\Support\Collection;

/** The companies a request asked to see beside one another, and those of them that were left out. */
final class GroupInView
{
    /** @var Collection<int, LegalEntity> */
    public Collection $companies;

    /** @var list<array{company: LegalEntity, why: string}> `part_of_the_books` or `strategy_is_off` */
    public array $leftOut = [];

    public function __construct()
    {
        $this->companies = new Collection;
    }
}
