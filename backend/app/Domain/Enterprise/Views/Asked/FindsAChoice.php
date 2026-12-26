<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Asked;

use App\Domain\Strategy\Said;
use App\Models\User;

/**
 * A choice out of more records than a list can hold: every article, every customer. `choices()` gives those that can be
 * offered, or none, and any other is looked up by its number.
 */
interface FindsAChoice extends OffersAChoice
{
    /**
     * @param  non-empty-list<int>  $companies
     * @return ?array{value: int|string, title: Said|string} null where these companies have none of this number
     */
    public function find(User $reader, array $companies, string $value): ?array;
}
