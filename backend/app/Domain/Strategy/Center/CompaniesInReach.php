<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Models\User;

/**
 * For which companies the center is open to somebody: those whose every book they hold.
 *
 * What is concluded about a company rests on all of its books, so a reader of one of two would be told the
 * other. A company with none in Odoo is held by whoever was let into it by name. An adviser from outside
 * reaches none.
 */
final readonly class CompaniesInReach
{
    /** Not theirs to know of, or not there: the two are told in the same words. */
    public const NOT_THERE = 'not_there';

    public const PART_OF_THE_BOOKS = 'part_of_the_books';

    /** Why it is closed to them, or null where it is open. */
    public static function whyNot(User $reader, int $entityId): ?string
    {
        if ($reader->isFromOutside() || ! in_array($entityId, LegalEntityContext::grantedTo($reader), true)) {
            return self::NOT_THERE;
        }

        return CompanyContext::heldBy($reader, $books = CompanyAuthority::companiesBehind($entityId)) === $books ? null : self::PART_OF_THE_BOOKS;
    }

    /** @return list<int> legal entities */
    public static function of(User $reader): array
    {
        return $reader->isFromOutside() ? [] : array_values(array_filter(
            LegalEntityContext::grantedTo($reader),
            static fn (int $id): bool => self::whyNot($reader, $id) === null,
        ));
    }
}
