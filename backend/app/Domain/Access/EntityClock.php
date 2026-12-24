<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Analytics\Support\BusinessTime;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Which day it is for a legal entity.
 *
 * A filing falls due on the calendar of the place it is owed to. At eleven at night in Dubai it is
 * still today there and already tomorrow somewhere else, so "is it overdue?" has a different answer
 * depending on whose clock is asked. The zone comes from the nearest jurisdiction up the chain that
 * states one, and from the business's own only when none does. Nothing here keeps time by itself:
 * the arithmetic is `BusinessTime`'s.
 */
final class EntityClock
{
    public const FROM_JURISDICTION = 'jurisdiction';

    /** No jurisdiction in the chain states a zone, so the business's own is used and said to be. */
    public const FROM_BUSINESS = 'business';

    /** @return array{zone: string, from: string} */
    public function zoneOf(LegalEntity $entity): array
    {
        return $this->zoneIn(self::knowing($entity, ['jurisdiction_id'])->loadMissing('jurisdiction')->jurisdiction);
    }

    /** @return array{zone: string, from: string} */
    public function zoneIn(?Jurisdiction $jurisdiction): array
    {
        $place = $jurisdiction === null ? null : self::knowing($jurisdiction, ['timezone', 'parent_id']);

        foreach ($place?->lineage() ?? [] as $step) {
            $zone = trim((string) $step->timezone);

            if ($zone !== '') {
                return ['zone' => BusinessTime::zone($zone), 'from' => self::FROM_JURISDICTION];
            }
        }

        return ['zone' => BusinessTime::zone(), 'from' => self::FROM_BUSINESS];
    }

    /**
     * The row with what the clock asks of it. A list may have brought the names and not the rest, and
     * a place without its zone would read as one that states none.
     *
     * @template T of Model
     *
     * @param  T  $row
     * @param  list<string>  $columns
     * @return T
     */
    private static function knowing(Model $row, array $columns): Model
    {
        return $row->exists && array_diff($columns, array_keys($row->getAttributes())) !== [] ? $row->fresh() ?? $row : $row;
    }

    /** Midnight at the start of the entity's own today. */
    public function today(LegalEntity $entity): CarbonImmutable
    {
        return BusinessTime::today($this->zoneOf($entity)['zone']);
    }

    /**
     * The entity's own today, written the way its records keep a date.
     *
     * A date on a record is read as midnight on the server's clock, and midnight in Dubai is still
     * the evening before there. Whatever is laid beside such a date has to be written like one, or
     * a paper that starts today is not in force until four in the morning.
     */
    public function date(LegalEntity $entity): CarbonImmutable
    {
        return CarbonImmutable::parse($this->today($entity)->toDateString());
    }

    /** The day somebody asked about, or the entity's own today where they asked about none. */
    public function asked(LegalEntity $entity, ?string $day): CarbonImmutable
    {
        return $day === null ? $this->date($entity) : CarbonImmutable::parse($day)->startOfDay();
    }

    /** Whether a day has not come yet where the entity is. */
    public function isYetToCome(LegalEntity $entity, string $day): bool
    {
        return $day > $this->today($entity)->toDateString();
    }

    /**
     * The day it is where a date falls: by the clock the date names, or by that place's own.
     *
     * It is already tomorrow somewhere, and a date is late by the day it is there and not by ours.
     */
    public function todayWhere(?string $zone, ?Jurisdiction $place): CarbonImmutable
    {
        return BusinessTime::today($zone === null || trim($zone) === '' ? $this->zoneIn($place)['zone'] : $zone);
    }

    /** The zone this duty is due in: the one its deadline names, or its jurisdiction's. */
    public function zoneFor(LegalObligation $obligation): string
    {
        $stated = trim((string) $obligation->due_timezone);

        return $stated !== ''
            ? BusinessTime::zone($stated)
            : $this->zoneIn($obligation->loadMissing('jurisdiction')->jurisdiction)['zone'];
    }

    /** The calendar day it is now where this duty is owed. */
    public function dayFor(LegalObligation $obligation, ?CarbonImmutable $instant = null): string
    {
        return BusinessTime::dayOf($instant ?? CarbonImmutable::now(), $this->zoneFor($obligation));
    }
}
