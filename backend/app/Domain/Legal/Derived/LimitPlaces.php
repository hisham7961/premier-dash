<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\CrossBorder\RecordedDealings;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleReach;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * The places whose limits an entity is held against on a day, the nearest first, and what puts each on
 * the list.
 *
 * Found the way the engine finds the places whose rules it puts, so that a limit somebody watches and a
 * duty somebody is told of are about the same places.
 */
final readonly class LimitPlaces
{
    public const HOME = 'the_entity_answers_to_it';

    public const PRESENT = 'a_branch_or_a_registration_is_there';

    public const DEALS = 'it_is_recorded_as_dealing_there';

    public const SELLS = 'its_books_show_customers_there';

    /** Why a limit of a place on the list is not held against it. */
    public const SWITCHED_OFF = 'the_place_is_switched_off';

    public const NOT_ABOUT_SALES = 'the_limit_reads_nothing_of_what_is_sold_there';

    /**
     * @param  array<int, string>  $because  one of the four above for each place, in the order they are asked
     * @param  array<int, list<string>|null>  $through  as {@see RuleReach::reaches()} wants it
     * @param  list<int>  $switchedOff
     * @param  string|null  $mayMiss  why there may be places it sells into that are not here
     */
    private function __construct(public array $because, private array $through, private array $switchedOff, public ?string $mayMiss) {}

    /** @param  list<string>  $kinds */
    public static function of(LegalEntity $entity, CarbonImmutable $asOf, array $kinds, DerivedFigures $figures, bool $maySeeSales): self
    {
        $in = EntityJurisdictions::idsOn($entity, $asOf->toDateString());
        $home = $entity->jurisdiction_id === null ? [] : LawOfAPlace::reaching((int) $entity->jurisdiction_id);
        $deals = EntityJurisdictions::dealtWith($entity, $asOf, $in, app(RecordedDealings::class)->reach($entity, $asOf));
        $sells = (new SoldInto($figures))->places($entity, $asOf, [...$in, ...array_keys($deals)], $kinds, onlyWhereAsked: false, mayLook: $maySeeSales);

        return new self(
            array_fill_keys(array_intersect($in, $home), self::HOME)
                + array_fill_keys($in, self::PRESENT)
                + array_fill_keys(array_keys($deals), self::DEALS)
                + array_fill_keys($sells['places'], self::SELLS),
            array_fill_keys($in, null) + $deals + array_fill_keys($sells['places'], [RuleReach::SALES]),
            Jurisdiction::idsSwitchedOff(),
            $sells['why'],
        );
    }

    /** Why a limit is not held against the entity, or null where it is. */
    public function whyNot(LegalRuleVersion $limit): ?string
    {
        $place = self::placeOf($limit);

        return match (true) {
            in_array($place, $this->switchedOff, true) => self::SWITCHED_OFF,
            ! RuleReach::reaches($limit, $this->through[$place] ?? null) => self::NOT_ABOUT_SALES,
            default => null,
        };
    }

    public static function placeOf(LegalRuleVersion $limit): int
    {
        return (int) $limit->packVersion?->pack?->jurisdiction_id;
    }
}
