<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Asked;

use App\Domain\Strategy\Said;
use App\Models\User;

/** A view with filters whose choices are its own: the states of its rows, the channels it knows. */
interface OffersItsOwn
{
    /**
     * By filter, for those of its definition that no `OffersAChoice` answers, and for any it answers better itself.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<string, list<array{value: int|string, title: Said|string}>>
     */
    public function choices(User $reader, array $companies): array;
}
