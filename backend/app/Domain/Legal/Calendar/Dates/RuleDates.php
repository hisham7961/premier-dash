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
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalEntity;
use App\Models\LegalRule;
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
            foreach ($this->changesIn($jurisdictionId, $span) as $change) {
                $changes[$change['version']->id.':'.$change['edge']] = [...$change, 'jurisdiction_id' => $jurisdictionId];
            }
        }

        $trust = RuleProvenance::of(array_map(static fn (array $change): int => (int) $change['version']->id, array_values($changes)));

        foreach ($changes as $change) {
            $version = $change['version'];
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
                link: RecordPage::about($version),
                ruleVersionId: (int) $version->id,
            );
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }

    /**
     * The law of a period is cut where it moved. What opened or closed at each cut is what changed.
     *
     * @return list<array{date: string, edge: string, version: LegalRuleVersion}>
     */
    private function changesIn(int $jurisdictionId, CalendarSpan $span): array
    {
        // A day wider on each side: a version whose last day is the last one asked about is only seen
        // to have stopped on the day after it.
        $stretches = $this->rules->stretchesOf(
            $jurisdictionId,
            CarbonImmutable::parse($span->from)->subDay()->toDateString(),
            CarbonImmutable::parse($span->to)->addDay()->toDateString(),
            RuleOutcome::KINDS,
        );
        $changes = [];
        $before = self::byRule(array_shift($stretches)['governing']);

        foreach ($stretches as $stretch) {
            $after = self::byRule($stretch['governing']);

            foreach ($before as $rule => $version) {
                // A version that says the same words again changes nothing for anybody.
                if (! isset($after[$rule]) || ! $version->saysTheSameAs($after[$rule])) {
                    $changes[] = [
                        // The last day it spoke, which is the day before anything changed.
                        'date' => CarbonImmutable::parse($stretch['from'])->subDay()->toDateString(),
                        'edge' => 'ceases', 'version' => $version,
                    ];
                }
            }

            foreach ($after as $rule => $version) {
                if (! isset($before[$rule]) || ! $before[$rule]->saysTheSameAs($version)) {
                    $changes[] = ['date' => $stretch['from'], 'edge' => 'takes_effect', 'version' => $version];
                }
            }

            $before = $after;
        }

        return array_values(array_filter($changes, static fn (array $change): bool => $span->holds($change['date'])));
    }

    /**
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing
     * @return array<int, LegalRuleVersion>
     */
    private static function byRule(array $governing): array
    {
        $found = [];

        foreach ($governing as [$rule, $version]) {
            $found[(int) $rule->id] = $version;
        }

        return $found;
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
