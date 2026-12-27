<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Assurance\LeakKinds;
use App\Domain\Enterprise\Assurance\Recovered;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Reconciled\MayRead;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\EnterpriseHypothesis;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementLink;
use App\Models\EnterpriseLeak;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;
use App\Models\StrategyIncident;
use App\Models\StrategyInitiative;
use App\Models\StrategyOpportunity;
use App\Models\User;
use App\Models\WhatIfScenario;
use Illuminate\Database\Eloquent\Model;

/**
 * What an improvement hangs on, by its number: the record stays where it is and none of it is copied. Money that is missing,
 * a case or a leak, hangs on one improvement at a time, and so is won back once whoever found it.
 */
final readonly class Links
{
    public function __construct(private Processes $processes, private Recovered $recovered, private Overlaps $overlaps) {}

    /**
     * The record behind a link, where this person may open it.
     *
     * @throws DecisionRefused
     */
    public function record(int $company, string $kind, int $id, User $by): Model
    {
        $its = match ($kind) {
            EnterpriseImprovementLink::INCIDENT => StrategyIncident::query(),
            EnterpriseImprovementLink::OPPORTUNITY => StrategyOpportunity::query(),
            EnterpriseImprovementLink::DECISION => StrategyDecision::query(),
            EnterpriseImprovementLink::PROJECT => StrategyInitiative::query(),
            EnterpriseImprovementLink::HYPOTHESIS => EnterpriseHypothesis::query(),
            EnterpriseImprovementLink::CASE => FabricCase::query(),
            EnterpriseImprovementLink::LEAK => EnterpriseLeak::query(),
            EnterpriseImprovementLink::SCENARIO => WhatIfScenario::query()->where(static fn ($some) => $some->where('user_id', $by->id)->orWhere('shared', true)),
            default => throw new DecisionRefused('no_such_record', 404),
        };
        // A scenario of nobody's company is one of whoever made it.
        $its->when($kind === EnterpriseImprovementLink::SCENARIO, static fn ($some) => $some->where(static fn ($one) => $one->whereNull('legal_entity_id')->orWhere('legal_entity_id', $company)), static fn ($some) => $some->where('legal_entity_id', $company));
        $found = $its->find($id);
        $found instanceof EnterpriseHypothesis && ! isset($this->processes->openTo($by, LegalEntity::query()->findOrFail($company))[$found->process]) && $found = null;
        $isOpen = $found !== null && array_all(self::needs($kind, $found), static fn (string $one): bool => CompanyAuthority::holdsForEntity($by, $one, $company)) && ! ($found instanceof FabricCase && ! MayRead::a($by, $found));

        return $isOpen ? $found : throw new DecisionRefused('no_such_record', 404);
    }

    /** @return list<string> what somebody has to hold to be told of an improvement that hangs on this record */
    public static function needs(string $kind, Model $record): array
    {
        return match (true) {
            $record instanceof FabricCase => LeakKinds::needsOf($record->kind),
            $record instanceof EnterpriseLeak => LeakKinds::needsOf($record->kind),
            $record instanceof StrategyIncident, $record instanceof StrategyOpportunity, $record instanceof StrategyDecision, $record instanceof StrategyInitiative => array_values(array_unique([P::STRATEGY_VIEW, ...$record->needs ?? []])),
            default => [],
        };
    }

    /**
     * Of money it is written down what had come in by now: only what comes after that can be a result.
     *
     * @param  string|null  $before  what had come in when another one took hold of it, which is joined to this one
     *
     * @throws DecisionRefused where it is money that hangs on another one
     */
    public function hang(EnterpriseImprovement $on, string $kind, int $id, ?string $area, ?User $by, ?string $before = null): void
    {
        $its = ['legal_entity_id' => (int) $on->legal_entity_id, 'kind' => $kind, 'record_id' => $id];
        in_array($kind, EnterpriseImprovementLink::MONEY, true) && $this->holderOf(...array_values($its)) !== null && $this->holderOf(...array_values($its)) !== (int) $on->id && throw new DecisionRefused('money_is_held_elsewhere', 409);
        $link = EnterpriseImprovementLink::query()->firstOrNew(['enterprise_improvement_id' => $on->id] + $its);
        $isMoney = in_array($kind, EnterpriseImprovementLink::MONEY, true);
        $isMoney && ! ($link->exists && $link->holds) && $link->came_before = $before ?? $this->recovered->soFar((int) $on->legal_entity_id, $kind, $id);
        $link->forceFill(['holds' => true, 'area' => $area, 'added_by' => $by?->id])->save();
        $isMoney && $this->overlaps->askAboutMoney((int) $on->legal_entity_id);
    }

    /** The improvement that follows this money, if one does. */
    public function holderOf(int $company, string $kind, int $id): ?int
    {
        $found = EnterpriseImprovementLink::query()->where(['legal_entity_id' => $company, 'kind' => $kind, 'record_id' => $id, 'holds' => true])->value('enterprise_improvement_id');

        return $found === null ? null : (int) $found;
    }

    public function letGo(EnterpriseImprovement $of): void
    {
        EnterpriseImprovementLink::query()->where('enterprise_improvement_id', $of->id)->update(['holds' => false]);
    }
}
