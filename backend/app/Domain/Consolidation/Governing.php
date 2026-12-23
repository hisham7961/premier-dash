<?php

declare(strict_types=1);

namespace App\Domain\Consolidation;

use App\Domain\Consolidation\Papers\StructurePaper;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationStructure;
use App\Models\Scopes\ConsolidationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which approved version governs a group on a day: the one that took effect last, and of two from one
 * day the newer. And which approved entries of the group are dated by then.
 *
 * Read whoever is asking. Somebody who holds two companies of five may see those two added together,
 * and that is worked out by the group's policy whether or not they may open the policy itself. The
 * scope comes off here and in what a version is made of, and nowhere else.
 */
final class Governing
{
    /** Later than any version takes effect. */
    private const EVER = '9999-12-31';

    public function structure(int $groupId, string $on): ?ConsolidationStructure
    {
        return $this->on(ConsolidationStructure::query(), $groupId, $on)
            ->with(['members' => self::unscoped(...), 'rulings' => self::unscoped(...)])
            ->first();
    }

    /**
     * The versions of the structure that governed on the days of a period, one after the other. The days
     * before the first that was ever approved are a stretch without one.
     *
     * @return list<array{from: string, to: string, structure: ConsolidationStructure|null}>
     */
    public function structuresOver(int $groupId, string $from, string $to): array
    {
        $versions = $this->on(ConsolidationStructure::query(), $groupId, $to)
            ->with(['members' => self::unscoped(...), 'rulings' => self::unscoped(...)])
            ->get();
        $found = [];
        $until = $to;

        foreach ($versions as $one) {
            $since = $one->effective_from->toDateString();

            // Of two from one day the newer came first, and leaves the older no day of its own.
            if ($since > $until) {
                continue;
            }

            $found[] = ['from' => max($since, $from), 'to' => $until, 'structure' => $one];

            if ($since <= $from) {
                return array_reverse($found);
            }

            $until = $one->effective_from->subDay()->toDateString();
        }

        return array_reverse([...$found, ['from' => $from, 'to' => $until, 'structure' => null]]);
    }

    public function policy(int $groupId, string $on): ?ConsolidationPolicy
    {
        return $this->on(ConsolidationPolicy::query(), $groupId, $on)->first();
    }

    public function chart(int $groupId, string $on): ?ConsolidationChart
    {
        return $this->on(ConsolidationChart::query(), $groupId, $on)
            ->with(['accounts' => self::unscoped(...), 'mappings' => self::unscoped(...)])
            ->first();
    }

    /**
     * Every version of the accounts that governs on a day or after it, the earliest first.
     *
     * @return Collection<int, ConsolidationChart>
     */
    public function chartsFrom(int $groupId, string $on): Collection
    {
        $versions = $this->on(ConsolidationChart::query(), $groupId, self::EVER)->with(['accounts' => self::unscoped(...)])->get()
            // Of two from one day the newer came first, and the older governs on no day.
            ->unique(static fn (ConsolidationChart $one): string => $one->effective_from->toDateString());
        $later = $versions->takeWhile(static fn (ConsolidationChart $one): bool => $one->effective_from->toDateString() > $on);

        return $versions->take($later->count() + 1)->reverse()->values();
    }

    /**
     * The approved entries dated by a day, or all there are.
     *
     * @return Collection<int, ConsolidationAdjustment>
     */
    public function entries(int $groupId, string $to = self::EVER): Collection
    {
        return ConsolidationAdjustment::query()->withoutGlobalScope(ConsolidationScope::class)
            ->where('consolidation_group_id', $groupId)
            ->where('status', ConsolidationAdjustment::APPROVED)
            ->whereDate('effective_on', '<=', $to)
            ->with(['lines' => self::unscoped(...)])
            ->orderBy('number')
            ->get();
    }

    /** The versions one report was worked out by, however old they are. */
    public function structureOf(?int $id): ?ConsolidationStructure
    {
        return $id === null ? null : ConsolidationStructure::query()->withoutGlobalScope(ConsolidationScope::class)
            ->with(['members' => self::unscoped(...), 'rulings' => self::unscoped(...)])
            ->find($id);
    }

    public function policyOf(?int $id): ?ConsolidationPolicy
    {
        return $id === null ? null : ConsolidationPolicy::query()->withoutGlobalScope(ConsolidationScope::class)->find($id);
    }

    public function chartOf(?int $id): ?ConsolidationChart
    {
        return $id === null ? null : ConsolidationChart::query()->withoutGlobalScope(ConsolidationScope::class)
            ->with(['accounts' => self::unscoped(...), 'mappings' => self::unscoped(...)])
            ->find($id);
    }

    /**
     * The copies of companies that are kept twice, once somebody said which of each two counts.
     *
     * @return array<int, int> the copy => the one that counts
     */
    public function copies(int $groupId): array
    {
        $approved = $this->on(ConsolidationStructure::query(), $groupId, self::EVER)->with(['rulings' => self::unscoped(...)])->first();
        $copies = [];

        foreach ($approved?->rulings ?? [] as $ruling) {
            $copy = StructurePaper::copy($ruling);

            if ($copy !== null) {
                $copies[$copy] = (int) $ruling->counts_company_id;
            }
        }

        return $copies;
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $versions
     * @return Builder<T>
     */
    private function on(Builder $versions, int $groupId, string $on): Builder
    {
        return $versions->withoutGlobalScope(ConsolidationScope::class)
            ->where('consolidation_group_id', $groupId)
            ->where('status', ConsolidationStructure::APPROVED)
            ->whereDate('effective_from', '<=', $on)
            ->orderByDesc('effective_from')
            ->orderByDesc('version');
    }

    private static function unscoped(mixed $children): void
    {
        $children->withoutGlobalScope(ConsolidationScope::class);
    }
}
