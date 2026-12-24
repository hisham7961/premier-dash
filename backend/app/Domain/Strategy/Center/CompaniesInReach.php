<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Access\CompanyAuthority;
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

        return CompanyAuthority::holdsTheWhole($reader, $entityId) ? null : self::PART_OF_THE_BOOKS;
    }

    /** @return list<int> legal entities */
    public static function of(User $reader): array
    {
        return $reader->isFromOutside() ? [] : array_values(array_filter(
            LegalEntityContext::grantedTo($reader),
            static fn (int $id): bool => self::whyNot($reader, $id) === null,
        ));
    }

    /** Who was named by a number to do something for this company. One who does not reach it is as nobody. */
    public static function person(mixed $number, int $entityId): ?User
    {
        $person = $number === null ? null : User::query()->where('is_active', true)->find($number);

        return $person === null || self::whyNot($person, $entityId) !== null ? null : $person;
    }

    /** @return list<int> everybody who can be named for this company */
    public static function people(int $entityId): array
    {
        return User::query()->where('is_active', true)->orderBy('id')->get()
            ->filter(static fn (User $one): bool => self::whyNot($one, $entityId) === null)->modelKeys();
    }
}
