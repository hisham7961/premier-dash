<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\EntityClock;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which day it is where a set of books is kept.
 *
 * Books are closed by the clock of the company they belong to, and the last hours of a month are worked
 * where it stands. Where they are kept for several entities a day is over once it is over for each of
 * them. Books that are linked to nobody go by the clock of the business.
 */
final class BookClock
{
    /** The day it is there, written the way a period keeps its days. */
    public static function today(Book $book): CarbonImmutable
    {
        $days = array_map(static fn (string $zone): string => BusinessTime::today($zone)->toDateString(), self::zones($book));

        return CarbonImmutable::parse($days === [] ? BusinessTime::today()->toDateString() : min($days));
    }

    /** The moment a day is over there. */
    public static function endOf(Book $book, string $day): CarbonImmutable
    {
        $ends = array_map(
            static fn (?string $zone): CarbonImmutable => CarbonImmutable::parse($day, BusinessTime::zone($zone))->startOfDay()->addDay()->setTimezone('UTC'),
            self::zones($book) ?: [null],
        );

        return array_reduce($ends, static fn (?CarbonImmutable $last, CarbonImmutable $end): CarbonImmutable => $last === null || $end->greaterThan($last) ? $end : $last);
    }

    /**
     * The entities are read whatever the reader may open: only their clock is asked, and a close does
     * not end sooner for one reader than for another.
     *
     * @return list<string>
     */
    private static function zones(Book $book): array
    {
        $entities = LegalEntity::query()->withoutLegalEntityScope()->with('jurisdiction')->when(
            $book->entityId !== null,
            static fn (Builder $query): Builder => $query->whereKey($book->entityId),
            static fn (Builder $query): Builder => $query->whereIn('id', LegalEntityCompany::query()->withoutLegalEntityScope()
                ->where('company_id', $book->companyId)->where('link_state', LegalEntityCompany::VERIFIED)->select('legal_entity_id')),
        )->get();

        return array_values(array_unique($entities->map(static fn (LegalEntity $entity): string => (new EntityClock)->zoneOf($entity)['zone'])->all()));
    }
}
