<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Status\ComplianceScore;
use App\Models\LegalObligation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The duties on the register that nobody has closed, read once for every figure that counts them.
 *
 * One reading, so that a figure for the group is the same duties as its companies' figures added
 * together, and so that a figure and the list it opens are about the same ones.
 */
final class DutiesInScope
{
    /** @var Collection<int, object> by id, the nearest day first */
    private readonly Collection $rows;

    /** @var Collection<int, Collection<int, object>> the same, by company: every one of them is asked for its own */
    private readonly Collection $theirs;

    /** @var Collection<int, Collection<int, object>> and by the place they are owed in */
    private readonly Collection $owedIn;

    /** @var array<int, true> */
    private readonly array $late;

    /** @var array<int, true> */
    private readonly array $soon;

    private readonly EvidenceBehind $evidence;

    public function __construct(TowerScope $scope, int $soonIs)
    {
        $this->rows = self::open($scope)
            ->orderByRaw('due_on asc nulls last')
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'legal_entity_id', 'jurisdiction_id', 'applicability', 'compliance_status', 'status_because', 'determined_rule_version_id', 'due_on'])
            ->keyBy('id');
        $this->theirs = $this->rows->groupBy('legal_entity_id', preserveKeys: true);
        $this->owedIn = $this->rows->whereNotNull('jurisdiction_id')->groupBy('jurisdiction_id', preserveKeys: true);
        $this->late = array_fill_keys(self::overdue($scope)->pluck('id')->all(), true);
        $this->soon = array_fill_keys(self::unmet(self::open($scope))->dueWithin($scope->now, $soonIs)->pluck('id')->all(), true);
        $this->evidence = new EvidenceBehind(self::open($scope), $scope);
    }

    /** @return Builder<LegalObligation> */
    private static function open(TowerScope $scope): Builder
    {
        return $scope->narrow(LegalObligation::query()->where('lifecycle_state', '<>', LegalObligation::CLOSED));
    }

    /** @return Builder<LegalObligation> they apply, their day has passed where they are owed, and nothing shows them met */
    private static function overdue(TowerScope $scope): Builder
    {
        return self::unmet(self::open($scope))->pastDueAt($scope->now);
    }

    /**
     * Those of some duties that apply and that nothing shows to have been met.
     *
     * @param  Builder<LegalObligation>  $duties
     * @return Builder<LegalObligation>
     */
    public static function unmet(Builder $duties): Builder
    {
        return $duties->where('applicability', 'yes')
            ->whereNotIn('compliance_status', [LegalObligation::COMPLIANT, LegalObligation::NOT_APPLICABLE]);
    }

    public function isLate(object $row): bool
    {
        return isset($this->late[(int) $row->id]);
    }

    public function isSoon(object $row): bool
    {
        return isset($this->soon[(int) $row->id]);
    }

    /**
     * What the share of duties met is worked out from, for all of them, one company or one place.
     *
     * @return array<string, int> as {@see ComplianceScore::of()} reads it
     */
    public function counts(?int $entityId = null, ?int $placeId = null): array
    {
        return ComplianceScore::fold($this->those($entityId, $placeId));
    }

    /**
     * What a table says about one company's duties, or about the duties owed in one place.
     *
     * @return array{on_record: int, in_breach: int, at_risk: int, overdue: int, due_soon: int, unknown: int, uncovered: int}
     */
    public function told(?int $entityId = null, ?int $placeId = null): array
    {
        $here = $this->those($entityId, $placeId);
        $counts = ComplianceScore::fold($here);

        return [
            'on_record' => $counts['total'],
            'in_breach' => $counts[LegalObligation::NON_COMPLIANT],
            'at_risk' => $counts[LegalObligation::AT_RISK],
            'overdue' => $here->filter($this->isLate(...))->count(),
            'due_soon' => $here->filter($this->isSoon(...))->count(),
            'unknown' => $counts[LegalObligation::UNKNOWN],
            'uncovered' => $counts['uncovered'],
        ];
    }

    /** @param  \Closure(object): bool  $which */
    public function count(\Closure $which, ?int $entityId = null): int
    {
        return $this->those($entityId)->filter($which)->count();
    }

    /**
     * Which duties are so, by company, each with its day.
     *
     * @param  \Closure(object): bool  $which
     * @return array<int, list<array{id: int, on: ?string}>>
     */
    public function which(\Closure $which): array
    {
        return $this->rows->filter($which)->groupBy('legal_entity_id')->map(static fn (Collection $its): array => $its->map(static fn (object $row): array => ['id' => (int) $row->id, 'on' => $row->due_on])->values()->all())->all();
    }

    /** @return list<int> the companies with a duty on the register, those no longer running among them */
    public function entityIds(): array
    {
        return $this->rows->pluck('legal_entity_id')->unique()->map(static fn ($id): int => (int) $id)->values()->all();
    }

    /** @return list<int> */
    public function placeIds(): array
    {
        return $this->rows->pluck('jurisdiction_id')->filter()->unique()->map(static fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * How many duties are so, which they are, and what stands behind them.
     *
     * @param  \Closure(object): bool  $which
     * @param  string  $asks  how the page that lists them is narrowed to them, as a query
     * @param  array<string, mixed>  $meta
     */
    public function figure(\Closure $which, string $asks = '', array $meta = []): Metric
    {
        $found = $this->rows->filter($which);

        return Metric::ok($found->count(), [
            ...$meta,
            'obligation_ids' => $found->keys()->take(References::CAP)->map(static fn ($id): int => (int) $id)->values()->all(),
            'ids_are_capped_at' => References::CAP,
            'by_company' => $found->countBy('legal_entity_id')
                ->map(static fn (int $count, int $id): array => [
                    'id' => $id, 'count' => $count, 'link' => self::page($id, $asks),
                ])
                ->sortByDesc('count')->values()->all(),
            'references' => $this->references($found),
        ]);
    }

    /** The page that lists one company's duties, narrowed as a figure counted them. */
    public static function page(int $entityId, string $asks = ''): string
    {
        return (string) RecordPage::of('/legal/status'.($asks === '' ? '' : '?'.$asks), $entityId);
    }

    /**
     * @param  Collection<int, object>|null  $found  all of them where nothing is given
     * @return array<string, array<string, mixed>>
     */
    public function references(?Collection $found = null): array
    {
        $found ??= $this->rows;

        return References::of([
            References::JURISDICTIONS => $found->pluck('jurisdiction_id')->filter()->unique()->sort()->values()->all(),
            References::OBLIGATIONS => ['count' => $found->count(), 'ids' => $found->keys()->take(References::CAP)->all()],
            References::EVIDENCE => $this->evidence->of($found->keys()),
            References::RULE_VERSIONS => $found->pluck('determined_rule_version_id')->filter()->unique()->sort()->values()->all(),
        ]);
    }

    /** @param  \Closure(object): bool  $which  @return array<string, array<string, mixed>> */
    public function referencesOf(\Closure $which): array
    {
        return $this->references($this->rows->filter($which));
    }

    /** @return Collection<int, object> */
    private function those(?int $entityId = null, ?int $placeId = null): Collection
    {
        return match (true) {
            $entityId === null && $placeId === null => $this->rows,
            $entityId === null => $this->owedIn->get($placeId) ?? new Collection,
            $placeId === null => $this->theirs->get($entityId) ?? new Collection,
            default => ($this->theirs->get($entityId) ?? new Collection)->where('jurisdiction_id', $placeId),
        };
    }
}
