<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Analytics\Support\Turn;
use App\Domain\Legal\EntityClock;
use App\Models\LegalEntity;
use App\Models\LegalOfficerMandate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Leave for the officer to work on one legal person's file by itself: who gave it, for what, how often.
 *
 * One per entity. Giving it again replaces what was given before, by whoever gives it now, because a
 * run works on the authority of the person whose leave it is.
 */
final class OfficerMandates
{
    public const GIVEN = 'legal.officer.leave_given';

    public const ENDED = 'legal.officer.leave_ended';

    /** @var list<string> */
    public const CADENCES = [Recurrence::DAILY, Recurrence::WEEKLY];

    public function __construct(
        private readonly EntityClock $clock,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * @param  array{operations?: list<string>, cadence?: string, hour?: int, weekday?: ?int}  $given
     * @return array{0: ?LegalOfficerMandate, 1: list<string>}
     */
    public function give(LegalEntity $entity, array $given, User $by): array
    {
        $operations = array_values(array_unique($given['operations'] ?? AutonomyCatalogue::autonomous()));
        $cadence = (string) ($given['cadence'] ?? Recurrence::DAILY);
        $weekday = $given['weekday'] ?? null;

        $problems = array_values(array_filter([
            $operations === [] ? 'nothing_chosen' : null,
            // Nobody can give leave for what needs a person each time, and nobody for what no list knows.
            ...array_map(static fn (string $operation): ?string => AutonomyCatalogue::whyNotAlone($operation), $operations),
            in_array($cadence, self::CADENCES, true) ? null : 'cadence_not_known',
            $cadence === Recurrence::WEEKLY && $weekday === null ? 'say_which_day' : null,
            $entity->isPlanned() || $entity->dissolution_date !== null ? 'entity_is_not_in_being' : null,
        ]));

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        return DB::transaction(function () use ($entity, $operations, $cadence, $weekday, $given, $by): array {
            $mandate = LegalOfficerMandate::query()->where('legal_entity_id', '=', $entity->id)->lockForUpdate()->first() ?? new LegalOfficerMandate;
            $before = $mandate->exists ? $mandate->getAttributes() : [];
            $mandate->forceFill([
                'legal_entity_id' => (int) $entity->id,
                'granted_by' => $by->id,
                'granted_at' => now(),
                'operations' => $operations,
                'cadence' => $cadence,
                'hour' => max(0, min(23, (int) ($given['hour'] ?? 6))),
                'weekday' => $cadence === Recurrence::WEEKLY ? (int) $weekday : null,
                'enabled' => true,
                'ended_by' => null,
                'ended_at' => null,
            ])->save();

            $this->audit->logChange(self::GIVEN, $mandate, $before, $by);

            return [$mandate->refresh(), []];
        });
    }

    /** Take it back. A run that is on its way stops at its next step. */
    public function end(LegalOfficerMandate $mandate, User $by): LegalOfficerMandate
    {
        if (! $mandate->enabled) {
            return $mandate;
        }

        return DB::transaction(function () use ($mandate, $by): LegalOfficerMandate {
            $mandate->forceFill(['enabled' => false, 'ended_by' => $by->id, 'ended_at' => now()])->save();
            $this->audit->log(self::ENDED, $mandate, ['enabled' => ['from' => true, 'to' => false]], actor: $by);

            return $mandate->refresh();
        });
    }

    /** Whether its moment has come, on the entity's own clock, and its turn has not been taken. */
    public function isDue(LegalOfficerMandate $mandate, LegalEntity $entity, CarbonImmutable $now): bool
    {
        return $this->turn($mandate, $entity, $now) !== null;
    }

    /** The turn to be made now and not taken yet: today's, or the last one where nobody was there to make it. */
    public function turn(LegalOfficerMandate $mandate, LegalEntity $entity, CarbonImmutable $now): ?Turn
    {
        $turn = $mandate->enabled
            ? Recurrence::turn((string) $mandate->cadence, $this->there($entity, $now), $mandate->waits_since, (int) $mandate->hour, $mandate->weekday)
            : null;

        return $turn?->slot === $mandate->last_slot ? null : $turn;
    }

    /** The name of the turn a moment belongs to, on the entity's own clock. */
    public function slotOf(LegalOfficerMandate $mandate, LegalEntity $entity, CarbonImmutable $at): string
    {
        return Recurrence::slot((string) $mandate->cadence, $this->there($entity, $at));
    }

    /** When it works next, or null where it was stopped. */
    public function nextAt(LegalOfficerMandate $mandate, LegalEntity $entity, CarbonImmutable $now): ?CarbonImmutable
    {
        if (! $mandate->enabled) {
            return null;
        }

        $day = $this->there($entity, $now)->startOfDay();

        for ($ahead = 0; $ahead <= 14; $ahead++) {
            $asked = $day->addDays($ahead)->setTime((int) $mandate->hour, 0);

            if (Recurrence::isDue((string) $mandate->cadence, $asked, (int) $mandate->hour, $mandate->weekday)
                && Recurrence::slot((string) $mandate->cadence, $asked) !== $mandate->last_slot) {
                return $asked;
            }
        }

        return null;
    }

    private function there(LegalEntity $entity, CarbonImmutable $at): CarbonImmutable
    {
        return $at->setTimezone($this->clock->zoneOf($entity)['zone']);
    }
}
