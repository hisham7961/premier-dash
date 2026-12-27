<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/** The models the library knows beside its own questions about margins and cash. */
final class ScenarioModels
{
    /** @return array<string, ScenarioModel> */
    public static function all(): array
    {
        $all = [];

        foreach ([new MarketingBudget, new CommerceSale, new TreasuryAhead, new SupplyWays, new SaasMonth, new OperationsLoad, new GroupChain] as $model) {
            $all[$model->key()] = $model;
        }

        return $all;
    }

    public static function find(string $key): ?ScenarioModel
    {
        return self::all()[$key] ?? null;
    }
}
