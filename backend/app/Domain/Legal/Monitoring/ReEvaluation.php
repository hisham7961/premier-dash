<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityJurisdictions;
use App\Jobs\ReevaluateAfterChange;
use App\Jobs\ReevaluateLegalEntity;
use App\Models\CountryPackVersion;
use App\Models\CrossBorderPresence;
use App\Models\Jurisdiction;
use App\Models\LegalChangeImpact;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Which entities have to be looked at again after something moved, and the queueing of it.
 *
 * It chooses whom to ask about and decides nothing about them: each entity is worked out on its own,
 * by the same engine the nightly run uses. A change to what one entity is asks for itself, through
 * {@see ReevaluateAfterChange::ask()}.
 */
final readonly class ReEvaluation
{
    public function __construct(private LegalEntityContext $context, private EntityClock $clock) {}

    /** A rule version was put in force. */
    public function afterRule(LegalRuleVersion $version, User $by): int
    {
        return $this->ask(
            $this->entitiesUnder((int) $version->packVersion?->pack?->jurisdiction_id),
            LegalMonitoringRun::BY_RULE,
            'rule:'.$version->id,
            $by,
            ruleVersionId: (int) $version->id,
        );
    }

    /** A pack was published or taken back, and with it every rule in it. */
    public function afterPack(CountryPackVersion $version, User $by): int
    {
        return $this->ask(
            $this->entitiesUnder((int) $version->pack?->jurisdiction_id),
            LegalMonitoringRun::BY_RULE,
            'pack:'.$version->id.':'.($version->wasWithdrawn() ? 'withdrawn' : 'published'),
            $by,
        );
    }

    /**
     * A change in a source was accepted. No rule moved, so nothing an entity owes should either; the
     * entities it concerns are asked about again so that this is known and not assumed.
     */
    public function afterChange(LegalSourceChange $change, User $by): int
    {
        return $this->ask(
            $this->entitiesConcernedBy((int) $change->id),
            LegalMonitoringRun::BY_SOURCE,
            'change:'.$change->id,
            $by,
            changeId: (int) $change->id,
        );
    }

    /** A dated fact about one entity was recorded, corrected or verified. */
    public function afterFact(LegalEntity $entity, int $factId, User $by): int
    {
        return $entity->isPlanned() ? 0 : $this->ask(
            [(int) $entity->id],
            LegalMonitoringRun::BY_FACT,
            'fact:'.$factId.':'.now()->format('YmdHisv'),
            $by,
        );
    }

    /** Somebody added a duty a rule describes. Nothing about the entity changed, so it asks for itself. */
    public function afterDuty(LegalEntity $entity, LegalObligation $duty, User $by): int
    {
        return $entity->isPlanned() ? 0 : $this->ask([(int) $entity->id], LegalMonitoringRun::BY_FACT, 'duty:'.$duty->id, $by);
    }

    /**
     * What it has on the ground abroad was recorded, confirmed or ended, and a rule may ask how many
     * places or warehouses there are. What a model proposed answers no rule until somebody confirms it.
     */
    public function afterPresence(LegalEntity $entity, CrossBorderPresence $presence, User $by): int
    {
        return $entity->isPlanned() || $presence->isProposal() ? 0 : $this->ask(
            [(int) $entity->id],
            LegalMonitoringRun::BY_FACT,
            'presence:'.$presence->id.':'.now()->format('YmdHisv'),
            $by,
        );
    }

    /** The tax settings of a company say something else of its registration, which a rule may ask about. */
    public function afterTaxSettings(int $companyId, User $by): int
    {
        return $this->ask(
            EntityBooks::ownersOf($companyId),
            LegalMonitoringRun::BY_FACT,
            'tax_settings:'.$companyId.':'.now()->format('YmdHisv'),
            $by,
        );
    }

    /**
     * A report that a product harmed somebody or a recall was recorded, put right, widened or found not
     * to be needed. A law may give days from it, so it is not left for the night.
     *
     * @param  string  $case  which one, such as `report:12`
     */
    public function afterProductCase(LegalEntity $entity, string $case, User $by): int
    {
        return $entity->isPlanned() ? 0 : $this->ask(
            [(int) $entity->id],
            LegalMonitoringRun::BY_FACT,
            'product:'.$case.':'.now()->format('YmdHisv'),
            $by,
        );
    }

    /**
     * The days off of a place were recorded or corrected. Only a date whose own rule moves it off one
     * can be another date because of that, so nobody else is asked about.
     */
    public function afterDaysOff(Jurisdiction $place, User $by): int
    {
        return $this->ask(
            $this->entitiesUnder((int) $place->id, withADateThatCanMove: true),
            LegalMonitoringRun::BY_DAYS_OFF,
            // Nothing on record numbers a recording, and recording the first list again is another one.
            'days_off:'.$place->id.':'.Str::ulid(),
            $by,
        );
    }

    /** A place was switched on again, so what its rules ask is put to the companies there once more. */
    public function afterPlace(Jurisdiction $place, User $by): int
    {
        return $this->ask(
            $this->entitiesUnder((int) $place->id),
            LegalMonitoringRun::BY_RULE,
            'place:'.$place->id.':'.Str::ulid(),
            $by,
        );
    }

    /** @return list<int> */
    private function entitiesUnder(int $jurisdictionId, bool $withADateThatCanMove = false): array
    {
        return $this->context->runUnscoped(fn (): array => LegalEntity::query()->registered()->live()->with('jurisdiction')->orderBy('id')
            ->when($withADateThatCanMove, fn (Builder $entities): Builder => $entities->whereIn('id', LegalObligation::query()
                ->whereHas('dueByVersion', fn (Builder $version): Builder => $version->whereNotNull('outcome->on_a_day_off'))
                ->select('legal_entity_id')))
            ->get()
            ->filter(fn (LegalEntity $entity): bool => in_array(
                $jurisdictionId,
                EntityJurisdictions::idsOn($entity, $this->clock->today($entity)->toDateString()),
                true,
            ))
            ->modelKeys());
    }

    /** @return list<int> */
    private function entitiesConcernedBy(int $changeId): array
    {
        return $this->context->runUnscoped(fn (): array => LegalChangeImpact::query()
            ->where('legal_source_change_id', $changeId)
            ->orderBy('legal_entity_id')
            ->pluck('legal_entity_id')
            ->map(intval(...))
            ->all());
    }

    /** @param  list<int>  $entityIds */
    private function ask(array $entityIds, string $cause, string $slot, User $by, ?int $ruleVersionId = null, ?int $changeId = null): int
    {
        foreach ($entityIds as $id) {
            ReevaluateLegalEntity::dispatch($id, $cause, $slot, $ruleVersionId, $changeId, (int) $by->id)->afterCommit();
        }

        return count($entityIds);
    }
}
