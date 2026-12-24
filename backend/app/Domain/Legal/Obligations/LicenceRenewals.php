<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A licence or a certificate that is about to end is a duty to renew it.
 *
 * The date is the licence's own, as somebody recorded it, and no rule is needed for it. Where an
 * approved rule of the place says how renewal works, the engine puts the duty on under that rule and
 * this one steps aside, so that one licence is one duty.
 *
 * The duty goes on the register every other duty is on, so it is reminded about, given to somebody
 * and closed the way they are. When the record changes, because the licence was renewed, ended or
 * never there, the duty it made is closed with the reason and stays readable.
 */
final class LicenceRenewals
{
    public const DUTY = 'licence:renewal';

    /**
     * How far ahead a renewal is put on the register: a quarter of notice, which is this product's
     * choice of when to speak up and no authority's.
     */
    public const AHEAD_DAYS = 90;

    /** One that ended longer ago than this is a gap in the record and no longer something to renew. */
    private const BEHIND_DAYS = 365;

    public function __construct(private readonly ObligationRegistry $obligations, private readonly EntityClock $clock) {}

    /**
     * Put on the register what is due, and close what no longer is.
     *
     * Running it again changes nothing.
     *
     * @return array{raised: int, closed: int, nowhere: list<int>} nowhere: licences that end soon and
     *                                                             name no place, on a company with none
     */
    public function bringUpToDate(LegalEntity $entity, ?CarbonImmutable $asOf = null): array
    {
        $today = ($asOf ?? $this->clock->today($entity))->startOfDay();

        return DB::transaction(function () use ($entity, $today): array {
            // One run at a time for this company, so that two of them make one duty.
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->first();

            $byRule = $this->datedByARule($entity);
            $due = $this->endingAround($entity, $today)->except($byRule);
            $raised = 0;
            $nowhere = [];

            foreach ($due as $licence) {
                $place = LicencesOnRecord::placeOf($licence, $entity);

                if ($place === null) {
                    $nowhere[] = (int) $licence->id;

                    continue;
                }

                $raised += $this->raise($entity, $licence, $place) ? 1 : 0;
            }

            return ['raised' => $raised, 'closed' => $this->closeWhatIsNoLongerDue($entity, $due, $byRule), 'nowhere' => $nowhere];
        });
    }

    /** @return Collection<int, LegalEntityFact> by id */
    private function endingAround(LegalEntity $entity, CarbonImmutable $today): Collection
    {
        return LicencesOnRecord::heldBy((int) $entity->id, $today->toDateString())
            ->unique(LicencesOnRecord::says(...))
            ->filter(static function (LegalEntityFact $licence) use ($today): bool {
                $ends = LicencesOnRecord::endOf($licence);

                return $ends !== null
                    && $ends >= $today->subDays(self::BEHIND_DAYS)->toDateString()
                    && $ends <= $today->addDays(self::AHEAD_DAYS)->toDateString();
            })
            ->keyBy('id');
    }

    private function raise(LegalEntity $entity, LegalEntityFact $licence, int $place): bool
    {
        $ends = (string) LicencesOnRecord::endOf($licence);

        return $this->obligations->recordFromARecord([
            'legal_entity_id' => (int) $entity->id,
            'jurisdiction_id' => $place,
            'obligation_key' => self::DUTY,
            'period_key' => $ends,
            'trigger_key' => 'fact:'.$licence->id,
        ], [
            'topic' => 'licensing',
            // What it rests on, by its row and its day. What the licence is called and who holds
            // it stay on the company's own record.
            'manual_provenance' => sprintf('%s %d on this company\'s record ends on %s.', $licence->fact_key === LegalFactKey::LICENCE ? 'Licence' : 'Certificate', $licence->id, $ends),
            'applicability_reason' => ['from_a_licence_on_record' => (int) $licence->id],
            'due_on' => $ends,
            'due_timezone' => $this->clock->zoneOf($entity)['zone'],
            'due_basis' => 'The last day of the licence, as recorded.',
            'due_fact_id' => (int) $licence->id,
        ]);
    }

    /**
     * The licences whose renewal is on the register by an approved rule, which says when better than
     * the last day of the licence does.
     *
     * Only where the rule says yes. One that nobody can answer yet has settled nothing, and the
     * licence ends on its day all the same.
     *
     * @return list<int>
     */
    private function datedByARule(LegalEntity $entity): array
    {
        return LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('recurrence', 'event_driven')
            ->where('applicability', 'yes')
            ->where('lifecycle_state', '!=', LegalObligation::CLOSED)
            ->whereHas('rule', static fn ($rule) => $rule->where('kind', RuleOutcome::RENEWAL_CYCLE))
            ->get(['id', 'legal_entity_id', 'applicability_reason'])
            ->map(static fn (LegalObligation $duty): array => (array) ($duty->applicability_reason['event']['record'] ?? []))
            ->where('table', 'legal_entity_facts')
            ->map(static fn (array $record): int => (int) $record['id'])
            ->unique()->values()->all();
    }

    /**
     * @param  Collection<int, LegalEntityFact>  $due
     * @param  list<int>  $byRule  licences an approved rule dates now
     */
    private function closeWhatIsNoLongerDue(LegalEntity $entity, Collection $due, array $byRule): int
    {
        $closed = 0;
        $open = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('obligation_key', self::DUTY)
            ->where('lifecycle_state', '!=', LegalObligation::CLOSED)
            ->whereNotNull('due_fact_id')
            ->get();

        foreach ($open as $duty) {
            $licence = $due->get((int) $duty->due_fact_id);

            if ($licence !== null && LicencesOnRecord::endOf($licence) === $duty->due_on?->toDateString()) {
                continue;
            }

            [, $problems] = $this->obligations->close($duty, in_array((int) $duty->due_fact_id, $byRule, true)
                ? 'An approved rule now says when this has to be renewed, and the duty it makes is on the register.'
                : $this->whyNot((int) $duty->due_fact_id));
            $closed += $problems === [] ? 1 : 0;
        }

        return $closed;
    }

    private function whyNot(int $licenceId): string
    {
        $licence = LegalEntityFact::query()->find($licenceId);

        return match (true) {
            $licence === null, $licence->withdrawn_at !== null => 'The licence this came from was taken off the record.',
            $licence->superseded_by_id !== null => 'The licence on record was renewed or changed.',
            $licence->effective_to !== null => 'The licence is recorded as ended.',
            default => 'The licence ended more than a year ago and nobody renewed it.',
        };
    }
}
