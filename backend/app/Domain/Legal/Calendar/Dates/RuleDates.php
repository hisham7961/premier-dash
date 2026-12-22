<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/** The day an approved rule starts or stops applying where one of the entities is. */
final class RuleDates implements DatedRecords
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly RulesInForce $rules = new RulesInForce,
    ) {}

    public function kind(): string
    {
        return 'rule';
    }

    public function between(CalendarSpan $span): iterable
    {
        $changes = [];

        // One change to a country's law is one line, however many of the entities are there.
        foreach ($this->jurisdictions($span) as $jurisdictionId) {
            $before = CarbonImmutable::parse($span->from)->subDay()->toDateString();

            foreach ($this->rules->changesWithin($jurisdictionId, $before, $span->to, RuleOutcome::KINDS) as $change) {
                $changes[$change['rule_version_id'].':'.$change['edge']] = [...$change, 'jurisdiction_id' => $jurisdictionId];
            }
        }

        $ids = array_map(static fn (array $change): int => (int) $change['rule_version_id'], array_values($changes));
        $versions = LegalRuleVersion::query()->with('rule')->whereKey($ids)->get()->keyBy('id');
        $trust = RuleProvenance::of($ids);

        foreach ($changes as $change) {
            $version = $versions->get((int) $change['rule_version_id']);

            if (! $version instanceof LegalRuleVersion) {
                continue;
            }

            [$standing, $because] = DateStanding::underARule($trust[(int) $version->id] ?? null);

            yield new CalendarEntry(
                kind: $this->kind(),
                id: (int) $version->id,
                moment: $change['edge'],
                on: $change['date'],
                standing: $standing,
                because: $because,
                title: ['en' => $version->rule?->title, 'ar' => $version->rule?->title_ar ?? $version->rule?->title],
                legalEntityId: $span->entityId,
                jurisdictionId: (int) $change['jurisdiction_id'],
                link: '/legal/sources',
                ruleVersionId: (int) $version->id,
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }

    /** @return list<int> */
    private function jurisdictions(CalendarSpan $span): array
    {
        $entities = LegalEntity::query()
            ->whereKey($span->entityId === null ? $this->entities->ids() : [$span->entityId])
            ->get();

        return $entities
            ->flatMap(static fn (LegalEntity $entity): array => EntityJurisdictions::idsOn($entity, $span->to))
            ->unique()->values()->all();
    }
}
