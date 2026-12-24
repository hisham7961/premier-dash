<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Book;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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

    /** @return list<string> the zones of the entities the book is kept for */
    private static function zones(Book $book): array
    {
        $entities = $book->entityId !== null ? [$book->entityId] : DB::table('legal_entity_companies')
            ->where('company_id', $book->companyId)->where('link_state', LegalEntityCompany::VERIFIED)
            ->orderBy('legal_entity_id')->pluck('legal_entity_id')->all();

        return array_values(array_unique(array_map(static fn (int|string $one): string => self::zoneOf((int) $one), $entities)));
    }

    /** Read whatever the reader may open: a close does not end sooner for one reader than for another. */
    private static function zoneOf(int $legalEntityId): string
    {
        return app(LegalEntityContext::class)->runUnscoped(
            static fn (): string => (new EntityClock)->zoneOf(LegalEntity::query()->with('jurisdiction')->findOrFail($legalEntityId))['zone'],
        );
    }
}
