<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Asked;

use App\Domain\Strategy\Said;
use App\Models\User;

/**
 * One of `Filter` that means the same on every view: what can be chosen, for these companies and this reader.
 *
 * Whoever answers carries the tag `enterprise.filters`. A choice that is not among them is not there, whether nobody
 * has it or somebody else does: the number of another company's brand says nothing.
 */
interface OffersAChoice
{
    public const TAG = 'enterprise.filters';

    /** One of `Filter`. */
    public function filter(): string;

    /**
     * Read inside the scope of these companies.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{value: int|string, title: Said|string}>
     */
    public function choices(User $reader, array $companies): array;
}
