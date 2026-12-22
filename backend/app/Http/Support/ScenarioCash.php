<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\CashFlow\SupposedOutflows;
use App\Domain\Intelligence\WhatIf\ScenarioDefinition;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Simulation\LegalScenarioLibrary;
use App\Domain\Legal\Simulation\ScenarioOutflows;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What a saved legal scenario would have the business pay, worked out for a cash-flow statement.
 *
 * Here because neither side may know the other: the law's module works out what would be charged,
 * the cash statement's says what that leaves, and this is what introduces them. The answer is worked
 * out for this reader, so an amount they may not see reaches the statement as one that is withheld.
 */
final class ScenarioCash
{
    public function __construct(
        private readonly LegalScenarioLibrary $library,
        private readonly LegalSimulation $simulation,
    ) {}

    /**
     * @return array{0: SupposedOutflows|null, 1: list<array{code: string, en: string, ar: string, ...}>}|null null where there is no such scenario for this reader
     */
    public function of(int $id, User $reader, MetricContext $context): ?array
    {
        $scenario = $reader->hasPermission(Permissions::LEGAL_VIEW) ? $this->library->readableBy($reader, $id) : null;

        if ($scenario === null) {
            return null;
        }

        $replay = $this->library->replay($scenario);

        if (! $replay['runnable']) {
            return [null, $replay['problems']];
        }

        $entity = $scenario->legal_entity_id === null ? null : LegalEntity::query()->find((int) $scenario->legal_entity_id);

        if ($scenario->legal_entity_id !== null && $entity === null) {
            return [null, [[
                'code' => 'the_entity_of_this_scenario_is_out_of_reach',
                'en' => 'This scenario is about a legal entity that is not among the companies of this statement.',
                'ar' => 'هذا السيناريو عن كيان قانوني ليس ضمن شركات هذا البيان.',
            ]]];
        }

        $worked = $this->simulation->answer(
            $replay['definition'],
            ScenarioDefinition::fromRow((array) $scenario->definition),
            $entity,
            $reader,
            $context,
        );

        $companies = $entity === null ? [] : EntityBooks::verifiedCompanies($entity);

        return [new SupposedOutflows(
            scenarioId: (int) $scenario->id,
            name: (string) $scenario->name,
            type: (string) $scenario->legal_scenario_type,
            companyId: count($companies) === 1 ? $companies[0] : null,
            flows: ScenarioOutflows::from($replay['definition'], $worked['answer']),
        ), []];
    }
}
