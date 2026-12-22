<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Status\ComplianceScore;
use App\Domain\Legal\Status\StatusReport;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;

/**
 * The same figures for each company, and for each place something is owed in.
 *
 * A figure for the group says how they stand together. This says which of them it is about, so that
 * one company in trouble does not disappear among four that are not.
 */
final readonly class StandingOfEach
{
    /** How the list of duties is narrowed to what a figure counted, by what the figure counts. */
    public const ASKS = [
        'in_breach' => 'status='.LegalObligation::NON_COMPLIANT,
        'at_risk' => 'status='.LegalObligation::AT_RISK,
        'overdue' => 'due='.StatusReport::OVERDUE,
        'due_soon' => 'due='.StatusReport::DUE_SOON,
        'unknown' => 'status='.LegalObligation::UNKNOWN,
    ];

    public function __construct(private TowerScope $scope, private DutiesInScope $duties) {}

    /**
     * The companies present, and any other with something on record there: one that no longer runs and
     * still owes a duty, or one that is elsewhere and has a case in this place.
     *
     * @param  array<int, int>  $confirmed  confirmed findings, by company
     * @param  array<string, array<int, mixed>>  $parts  what each engine said of each company, by part
     * @param  list<int>  $also  companies with something else than a duty on record
     * @return list<array<string, mixed>>
     */
    public function companies(array $confirmed, array $parts, array $also = []): array
    {
        $others = LegalEntity::query()->registered()->with('jurisdiction')->orderBy('id')
            ->whereKey(array_diff([...$this->duties->entityIds(), ...$also], $this->scope->ids()))->get();

        $rows = [];

        foreach ([...$this->scope->entities->values()->all(), ...$others->all()] as $entity) {
            $id = (int) $entity->id;
            [$covered, $without] = $this->covered($this->scope->placesOf($entity));

            $rows[] = [
                ...TowerScope::named($entity),
                'place' => TowerScope::placed($entity->jurisdiction),
                'is_running' => $entity->isRegisteredAndLive(),
                'is_present' => $this->scope->entities->has($id),
                'link' => (string) RecordPage::of(RecordPage::about($entity), $id),
                'places' => ['covered' => count($covered), 'without_rules' => array_map(TowerScope::placed(...), $without)],
                'confirmed' => $confirmed[$id] ?? 0,
                'duties' => [...$this->duties->told(entityId: $id), 'link' => DutiesInScope::page($id), 'links' => $this->links($id)],
                'met' => ComplianceScore::of($this->duties->counts(entityId: $id), count($covered), count($without)),
                ...array_map(static fn (array $of): mixed => $of[$id] ?? null, $parts),
            ];
        }

        return $rows;
    }

    /**
     * Where they are, and anywhere else a duty on the register is owed. A place with no approved
     * rules has no share of duties met, whatever anybody recorded there by hand.
     *
     * @return list<array<string, mixed>>
     */
    public function places(): array
    {
        $places = $this->scope->places();
        $elsewhere = Jurisdiction::query()->whereKey(array_diff($this->duties->placeIds(), array_keys($places)))->orderBy('code')->get();

        return array_map(function (Jurisdiction $place): array {
            $id = (int) $place->id;
            $covered = $place->hasCoverage();

            return [
                ...TowerScope::placed($place),
                'level' => (string) $place->level,
                'has_rules' => $covered,
                'companies' => $this->scope->entitiesIn($id),
                'duties' => $this->duties->told(placeId: $id),
                'met' => ComplianceScore::of($this->duties->counts(placeId: $id), $covered ? 1 : 0, $covered ? 0 : 1),
            ];
        }, [...array_values($places), ...$elsewhere->all()]);
    }

    /** @return array<string, string> */
    private function links(int $entityId): array
    {
        return array_map(static fn (string $asks): string => DutiesInScope::page($entityId, $asks), self::ASKS);
    }

    /**
     * @param  list<Jurisdiction>  $places
     * @return array{0: list<Jurisdiction>, 1: list<Jurisdiction>}
     */
    private function covered(array $places): array
    {
        return [
            array_values(array_filter($places, static fn (Jurisdiction $place): bool => $place->hasCoverage())),
            array_values(array_filter($places, static fn (Jurisdiction $place): bool => ! $place->hasCoverage())),
        ];
    }

    /**
     * One kind of amount for every company, out of what an engine answered with.
     *
     * @param  array<int, array<string, Metric>>  $companies
     * @return array<int, Metric>
     */
    public static function part(array $companies, string $which): array
    {
        return array_map(static fn (array $one): Metric => $one[$which], $companies);
    }
}
