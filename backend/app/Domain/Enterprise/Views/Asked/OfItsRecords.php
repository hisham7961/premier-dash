<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Asked;

use App\Domain\Strategy\Said;
use App\Models\User;
use Closure;

/** A choice out of the records of the companies in scope. */
final readonly class OfItsRecords implements OffersAChoice
{
    /** @param  Closure(User, non-empty-list<int>): list<array{value: int|string, title: Said|string}>  $read */
    public function __construct(private string $filter, private Closure $read) {}

    public function filter(): string
    {
        return $this->filter;
    }

    public function choices(User $reader, array $companies): array
    {
        return ($this->read)($reader, $companies);
    }
}
