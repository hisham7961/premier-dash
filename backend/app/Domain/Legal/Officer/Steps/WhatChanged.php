<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Monitoring\SourceHealth;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Models\Jurisdiction;
use App\Models\LegalChangeImpact;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;

/**
 * What changed in the law since the last run and reaches this entity, and which official pages where it
 * is have not been read in time.
 *
 * The pages are read by their own jobs, each at its own hour. This does not fetch anything.
 */
final class WhatChanged implements OfficerStep
{
    public function key(): string
    {
        return 'what_changed';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::WATCH_THE_LAW;
    }

    public function part(): ?string
    {
        return null;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function take(OfficerTurn $turn): void
    {
        $turn->read('source_change', LegalChangeImpact::query()
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->when($turn->since !== null, static fn ($query) => $query->where('assessed_at', '>', $turn->since))
            ->orderBy('legal_source_change_id')
            ->pluck('legal_source_change_id'));

        $turn->saw('change_nobody_has_read', LegalSourceChange::query()
            ->open()
            ->whereIn('id', LegalChangeImpact::query()->where('legal_entity_id', '=', $turn->entity->id)->select('legal_source_change_id'))
            ->count());

        $sources = LegalSource::query()
            ->whereNotIn('review_state', [LegalSource::OBSERVED, LegalSource::REJECTED])
            ->whereIn('jurisdiction_id', self::withinAndAbove(EntityJurisdictions::idsOn($turn->entity, $turn->today->toDateString())))
            ->get();

        $turn->saw('source', $sources->count());

        foreach ($sources->groupBy(static fn (LegalSource $source): string => SourceHealth::of($source)) as $state => $some) {
            if (in_array($state, SourceHealth::STALE, true)) {
                $turn->couldNot('source_'.$state, $some->count());
            }
        }
    }

    /**
     * A place and every place it is part of, whose law reaches it too.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function withinAndAbove(array $ids): array
    {
        $above = Jurisdiction::query()->pluck('parent_id', 'id')->all();
        $all = [];

        foreach ($ids as $id) {
            while ($id !== null && ! isset($all[$id])) {
                $all[(int) $id] = true;
                $id = $above[$id] ?? null;
            }
        }

        return array_keys($all);
    }
}
