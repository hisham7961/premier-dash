<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Written;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\LegalEntity;
use App\Models\User;

/** Who can answer for a plan or a procedure of a company: everybody who sees how it works. */
final class People
{
    /** @return list<array{id: int, name: string}> */
    public static function toChoose(LegalEntity $company): array
    {
        return CompanyAuthority::peopleHoldingAt(Permissions::ENTERPRISE_VIEW_OPERATIONS, Book::ofEntity($company))->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => (string) $one->name])->values()->all();
    }
}
