<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\Statement;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A licence or a certificate that is about to end is a duty to renew it.
 *
 * The date is the licence's own, as somebody recorded it: no rule is read and none is needed. The
 * duty goes on the register every other duty is on, so it is reminded about, given to somebody and
 * closed the way they are. When the record changes, because the licence was renewed, ended or never
 * there, the duty it made is closed with the reason and stays readable.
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

    public function __construct(private readonly ObligationRegistry $obligations) {}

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
        $today = ($asOf ?? BusinessTime::today())->startOfDay();

        return DB::transaction(function () use ($entity, $today): array {
            // One run at a time for this company, so that two of them make one duty.
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->first();

            $due = $this->endingAround($entity, $today);
            $raised = 0;
            $nowhere = [];

            foreach ($due as $licence) {
                $place = $this->placeOf($licence, $entity);

                if ($place === null) {
                    $nowhere[] = (int) $licence->id;

                    continue;
                }

                $raised += $this->raise($entity, $licence, $place) ? 1 : 0;
            }

            return ['raised' => $raised, 'closed' => $this->closeWhatIsNoLongerDue($entity, $due), 'nowhere' => $nowhere];
        });
    }

    /** @return Collection<int, LegalEntityFact> by id */
    private function endingAround(LegalEntity $entity, CarbonImmutable $today): Collection
    {
        return $this->standing($entity, $today)
            ->filter(static function (LegalEntityFact $licence) use ($today): bool {
                $ends = self::endOf($licence);

                return $ends !== null
                    && $ends >= $today->subDays(self::BEHIND_DAYS)->toDateString()
                    && $ends <= $today->addDays(self::AHEAD_DAYS)->toDateString();
            })
            ->keyBy('id');
    }

    /** @return Collection<int, LegalEntityFact> what is on record as held, said by a person or an authority */
    private function standing(LegalEntity $entity, CarbonImmutable $today): Collection
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('fact_key', [LegalFactKey::LICENCE, LegalFactKey::CERTIFICATE])
            ->authoritative()
            ->whereNull('withdrawn_at')
            ->whereNull('superseded_by_id')
            ->where(static fn ($open) => $open->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today->toDateString()))
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    private function raise(LegalEntity $entity, LegalEntityFact $licence, int $place): bool
    {
        $ends = (string) self::endOf($licence);
        $identity = [
            'legal_entity_id' => (int) $entity->id,
            'jurisdiction_id' => $place,
            'obligation_key' => self::DUTY,
            'period_key' => $ends,
            'trigger_key' => 'fact:'.$licence->id,
        ];

        if (LegalObligation::query()->where($identity)->exists()) {
            return false;
        }

        (new LegalObligation)->forceFill([
            ...$identity,
            'topic' => 'licensing',
            'recurrence' => 'one_off',
            'origin' => LegalObligation::MANUAL,
            // What it rests on, by its row and its day. What the licence is called and who holds
            // it stay on the company's own record.
            'manual_provenance' => sprintf('%s %d on this company\'s record ends on %s.', $licence->fact_key === LegalFactKey::LICENCE ? 'Licence' : 'Certificate', $licence->id, $ends),
            'applicability' => 'yes',
            'applicability_reason' => ['from_a_licence_on_record' => (int) $licence->id],
            'compliance_status' => LegalObligation::PENDING,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => CarbonImmutable::now(),
            'due_on' => $ends,
            'due_timezone' => BusinessTime::zone(),
            'due_basis' => 'The last day of the licence, as recorded.',
            'due_fact_id' => (int) $licence->id,
        ])->save();

        return true;
    }

    /** @param  Collection<int, LegalEntityFact>  $due */
    private function closeWhatIsNoLongerDue(LegalEntity $entity, Collection $due): int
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

            if ($licence !== null && self::endOf($licence) === $duty->due_on?->toDateString()) {
                continue;
            }

            [, $problems] = $this->obligations->close($duty, $this->whyNot((int) $duty->due_fact_id));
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

    /** Where it is owed: the place the licence names, or the company's own. */
    private function placeOf(LegalEntityFact $licence, LegalEntity $entity): ?int
    {
        $code = $licence->value['jurisdiction_code'] ?? null;
        $named = is_string($code) && $code !== '' ? Jurisdiction::query()->where('code', $code)->value('id') : null;

        return $named === null ? ($entity->jurisdiction_id === null ? null : (int) $entity->jurisdiction_id) : (int) $named;
    }

    private static function endOf(LegalEntityFact $licence): ?string
    {
        $ends = is_array($licence->value) ? ($licence->value['expires_on'] ?? null) : null;

        return is_string($ends) && Statement::isDate($ends) ? $ends : null;
    }
}
