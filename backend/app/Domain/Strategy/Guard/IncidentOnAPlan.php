<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Strategy\Planning\HangsOnAPlan;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyIncident;
use App\Models\User;

/**
 * Work of a plan can come out of an incident. The incident tells how far that work is and is not ended by it: it is
 * over when the guardian does not find it any more.
 */
final readonly class IncidentOnAPlan implements HangsOnAPlan
{
    public function kind(): string
    {
        return WhatTheGuardiansTell::INCIDENT;
    }

    public function model(): string
    {
        return StrategyIncident::class;
    }

    public function tell(Knowledge $who, array $ids, User $reader): array
    {
        return StrategyIncident::query()->where('legal_entity_id', $who->company->id)->whereKey($ids)->get()
            ->filter(static fn (StrategyIncident $one): bool => IncidentDesk::maySee($reader, $one))
            ->mapWithKeys(static fn (StrategyIncident $one): array => [(int) $one->id => WhatTheGuardiansTell::found($one)])->all();
    }
}
