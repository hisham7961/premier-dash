<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Matching\Duplicates;
use App\Domain\Consolidation\Papers\StructurePaper;
use App\Domain\Consolidation\Ports\CompanyRegisters;
use App\Domain\Consolidation\Reason;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationStructure;
use App\Models\Scopes\ConsolidationScope;
use Brick\Math\BigDecimal;

/**
 * What governs a report on its last day, and what is still missing before there can be one.
 *
 * Asked before a report is worked out, and shown on the page of the group before anybody asks for one.
 * A combined view needs a policy, because it states one currency, and nobody's books twice. A formal
 * consolidation needs everything there is to approve.
 */
final readonly class Prerequisites
{
    public function __construct(private Governing $governing, private Duplicates $duplicates, private CompanyRegisters $registers) {}

    /**
     * @param  list<int>  $companyIds  the companies asked about
     * @param  string|null  $from  the first day of the report, or null to ask about its last day alone
     * @return array{structure: ConsolidationStructure|null, versions: list<array{from: string, to: string, structure: ConsolidationStructure|null}>, policy: ConsolidationPolicy|null, chart: ConsolidationChart|null, copies: array<int, int>, missing: list<array{code: string, with: array<string, scalar|null>}>} with every version of the structure that governed on a day of the report
     */
    public function of(int $groupId, int $headId, string $kind, array $companyIds, string $to, ?string $from = null): array
    {
        $versions = $this->governing->structuresOver($groupId, $from ?? $to, $to);
        $structure = $versions[count($versions) - 1]['structure'];
        $policy = $this->governing->policy($groupId, $to);
        $chart = $this->governing->chart($groupId, $to);
        $isFormal = $kind === ConsolidationRun::FORMAL;
        [$copies, $undecided] = $this->twice($structure, $companyIds);

        $missing = [
            ...$isFormal && $structure === null ? [Reason::of('no_structure')] : [],
            ...$policy === null ? [Reason::of('no_policy')] : [],
            ...$isFormal && $chart === null ? [Reason::of('no_accounts')] : [],
            ...$undecided,
        ];

        if ($isFormal && $structure !== null) {
            $missing = [...$missing, ...$this->ofTheGroup($structure, $versions, $policy, $companyIds, $groupId, $to)];
        }

        if ($policy?->period_alignment === ConsolidationPolicy::SAME_YEAR_END) {
            $counted = array_values(array_diff($companyIds, array_keys($copies), $isFormal && $structure !== null ? self::leftOut($structure, $to) : []));
            $missing = [...$missing, ...$this->yearEnds($counted, in_array($headId, $counted, true) ? $headId : ($counted[0] ?? $headId), $to)];
        }

        return ['structure' => $structure, 'versions' => $versions, 'policy' => $policy, 'chart' => $chart, 'copies' => $copies, 'missing' => $missing];
    }

    /**
     * The companies an approved structure leaves out of a report ending on a day.
     *
     * @return list<int>
     */
    public static function leftOut(ConsolidationStructure $structure, string $to): array
    {
        return $structure->members
            ->filter(static fn (ConsolidationMember $one): bool => self::whyLeftOut($one, $to) !== null)
            ->map(static fn (ConsolidationMember $one): int => (int) $one->company_id)
            ->values()->all();
    }

    /** @return array{code: string, with: array<string, scalar|null>}|null */
    public static function whyLeftOut(ConsolidationMember $member, string $to): ?array
    {
        $company = ['company' => (int) $member->company_id];

        return match (true) {
            $member->method === ConsolidationMember::EXCLUDED => Reason::of('left_out_by_the_structure', $company),
            $member->joined_on !== null && $member->joined_on->toDateString() > $to => Reason::of('joins_later', $company + ['on' => $member->joined_on->toDateString()]),
            $member->left_on !== null && $member->left_on->toDateString() <= $to => Reason::of('left_the_group', $company + ['on' => $member->left_on->toDateString()]),
            default => null,
        };
    }

    /**
     * Companies that look like one business kept twice: which of each pair is the copy, and the pairs
     * nobody has ruled on.
     *
     * @param  list<int>  $companyIds
     * @return array{0: array<int, int>, 1: list<array{code: string, with: array<string, scalar|null>}>} the copy => the one that counts
     */
    private function twice(?ConsolidationStructure $structure, array $companyIds): array
    {
        $rulings = $structure === null ? collect() : $structure->rulings->keyBy(static fn (ConsolidationPairRuling $one): string => $one->company_id.':'.$one->other_company_id);
        $copies = $undecided = [];

        // What a person ruled holds whether or not the two still look alike.
        foreach ($rulings as $ruling) {
            $copy = StructurePaper::copy($ruling);

            if ($copy !== null && in_array($copy, $companyIds, true) && in_array((int) $ruling->counts_company_id, $companyIds, true)) {
                $copies[$copy] = (int) $ruling->counts_company_id;
            }
        }

        foreach ($this->duplicates->among($companyIds) as $pair) {
            if (! $rulings->has($pair['company'].':'.$pair['other'])) {
                $undecided[] = Reason::of('kept_twice', ['company' => $pair['company'], 'other' => $pair['other']]);
            }
        }

        return [$copies, $undecided];
    }

    /**
     * @param  list<array{from: string, to: string, structure: ConsolidationStructure|null}>  $versions
     * @param  list<int>  $companyIds
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    private function ofTheGroup(ConsolidationStructure $structure, array $versions, ?ConsolidationPolicy $policy, array $companyIds, int $groupId, string $to): array
    {
        $members = $structure->members->keyBy(static fn (ConsolidationMember $one): int => (int) $one->company_id);
        $missing = [];

        foreach (array_diff($companyIds, $members->keys()->all()) as $company) {
            $missing[] = Reason::of('not_in_the_structure', ['company' => $company]);
        }

        // On any day of the report: what others had of a company until it was bought out is theirs too.
        $shared = collect($versions)->flatMap(static fn (array $one): iterable => $one['structure']?->members ?? [])
            ->contains(static fn (ConsolidationMember $one): bool => $one->method === ConsolidationMember::FULL && BigDecimal::of((string) $one->ownership)->isLessThan(100));

        if ($policy !== null && $policy->minority_method === null && $shared) {
            $missing[] = Reason::of('no_way_to_measure_other_owners');
        }

        foreach ($policy === null ? [] : self::entries($groupId, $to) as $entry) {
            if ($entry->currency_code !== $policy->currency_code) {
                $missing[] = Reason::of('entry_in_another_currency', ['number' => (int) $entry->number, 'currency' => (string) $entry->currency_code]);
            }
        }

        return $missing;
    }

    /**
     * The approved entries that count by a day.
     *
     * @return iterable<ConsolidationAdjustment>
     */
    public static function entries(int $groupId, string $to): iterable
    {
        return ConsolidationAdjustment::query()->withoutGlobalScope(ConsolidationScope::class)
            ->where('consolidation_group_id', $groupId)
            ->where('status', ConsolidationAdjustment::APPROVED)
            ->whereDate('effective_on', '<=', $to)
            ->with(['lines' => static fn ($lines) => $lines->withoutGlobalScope(ConsolidationScope::class)])
            ->orderBy('number')
            ->get();
    }

    /**
     * Under a policy that adds only years that end together.
     *
     * @param  list<int>  $companyIds
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    private function yearEnds(array $companyIds, int $with, string $to): array
    {
        $ends = $this->registers->yearEnds($companyIds, $to);
        $missing = [];

        foreach ($companyIds as $company) {
            $end = $ends[$company] ?? null;

            if ($end === null) {
                $missing[] = Reason::of('year_end_not_known', ['company' => $company]);
            } elseif (($ends[$with] ?? null) !== null && $end !== $ends[$with]) {
                $missing[] = Reason::of('year_ends_apart', ['company' => $company, 'on' => $end, 'other' => $with, 'other_on' => $ends[$with]]);
            }
        }

        return $missing;
    }
}
