<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Holding;
use App\Domain\Consolidation\Matching\Duplicates;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Domain\Consolidation\Working\Prerequisites;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationStructure;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A group as its page shows it: its companies, what governs it today, what waits, and what still
 * stands in the way of a report.
 *
 * Somebody who holds some of its companies is shown those, and that there are others. The names of the
 * others, and what was decided about them, are for whoever holds all of them.
 */
final readonly class GroupView
{
    private const VERSIONED = ['structure' => ConsolidationStructure::class, 'policy' => ConsolidationPolicy::class, 'chart' => ConsolidationChart::class];

    private const LATEST_REPORTS = 5;

    public function __construct(
        private Holding $holding,
        private Governing $governing,
        private Prerequisites $prerequisites,
        private Duplicates $duplicates,
        private GroupAccess $access,
        private PaperView $papers,
    ) {}

    /** @return array<string, mixed> */
    public function short(ConsolidationGroup $group): array
    {
        $listed = $group->companyIds();
        $held = $this->holding->of($group);

        return [
            'id' => (int) $group->id,
            'name' => $group->name('en'),
            'name_ar' => $group->name('ar'),
            'head' => CompaniesNamed::of(array_intersect([(int) $group->company_id], $held))[(int) $group->company_id] ?? null,
            'companies' => array_values(CompaniesNamed::of($held)),
            'company_count' => count($listed),
            'holds_all' => count($held) === count($listed),
            'archived_at' => $group->archived_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function whole(ConsolidationGroup $group, User $reader): array
    {
        $today = BusinessTime::today()->toDateString();
        $short = $this->short($group);
        $held = $this->holding->of($group);
        $holdsAll = $short['holds_all'];

        return $short + [
            'name_ar_given' => $group->name_ar,
            'opened_by' => $group->maker?->name,
            'opened_at' => $group->created_at?->toIso8601String(),
            'may' => $this->access->of($group, $reader),
            'governs' => $holdsAll ? [
                'structure' => $this->line($this->governing->structure((int) $group->id, $today)),
                'policy' => $this->line($this->governing->policy((int) $group->id, $today)),
                'chart' => $this->line($this->governing->chart((int) $group->id, $today)),
            ] : null,
            'in_hand' => $holdsAll ? $this->inHand($group) : null,
            'can_be_asked' => [
                'combined' => $this->canBeAsked($group, ConsolidationRun::COMBINED, $held, $today),
                'formal' => $holdsAll ? $this->canBeAsked($group, ConsolidationRun::FORMAL, $held, $today) : null,
            ],
            'one_company_twice' => $this->twice($group, $held, $holdsAll ? $this->governing->structure((int) $group->id, $today) : null),
            'reports' => $this->reports($group),
        ];
    }

    /** @return array{ready: bool, missing: list<array{code: string, en: string, ar: string}>} */
    private function canBeAsked(ConsolidationGroup $group, string $kind, array $companies, string $on): array
    {
        $missing = $companies === [] ? [] : $this->prerequisites->of((int) $group->id, (int) $group->company_id, $kind, $companies, $on)['missing'];

        return ['ready' => $group->archived_at === null && $missing === [], 'missing' => ReasonsInWords::among($missing)->of($missing)];
    }

    /** @return array<string, mixed> what somebody is preparing or has put up, and the documents to check */
    private function inHand(ConsolidationGroup $group): array
    {
        $open = static fn (Builder $papers): Builder => $papers->where('consolidation_group_id', $group->id)->whereIn('status', ConsolidationStructure::OPEN)->with(PaperView::WITH);

        return [
            ...array_map(fn (string $model): ?array => $this->line($open($model::query())->first()), self::VERSIONED),
            'entries' => $open(ConsolidationAdjustment::query())->count(),
            'entries_waiting' => $open(ConsolidationAdjustment::query())->get()->filter(static fn (Model $one): bool => PaperDesk::standingOf($one) === ConsolidationStructure::WAITING)->count(),
            'matches_to_check' => ConsolidationMatch::query()->where('consolidation_group_id', $group->id)->where('state', ConsolidationMatch::CANDIDATE)->count(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function line(?Model $paper): ?array
    {
        return $paper === null ? null : $this->papers->short($paper->loadMissing(PaperView::WITH));
    }

    /**
     * @param  list<int>  $held
     * @return list<array<string, mixed>>
     */
    private function twice(ConsolidationGroup $group, array $held, ?ConsolidationStructure $structure): array
    {
        $rulings = $structure === null ? collect() : $structure->rulings->keyBy(static fn (ConsolidationPairRuling $one): string => $one->company_id.':'.$one->other_company_id);
        $pairs = $this->duplicates->among($held);
        $companies = CompaniesNamed::of([...array_column($pairs, 'company'), ...array_column($pairs, 'other')]);

        return array_map(static function (array $pair) use ($rulings, $companies): array {
            $ruling = $rulings->get($pair['company'].':'.$pair['other']);

            return [
                'company' => $companies[$pair['company']], 'other' => $companies[$pair['other']],
                'signs' => GroupWords::all('sign', $pair['signs']),
                'verdict' => GroupWords::one('verdict', $ruling?->verdict),
                'counts' => $ruling?->counts_company_id === null ? null : $companies[(int) $ruling->counts_company_id] ?? null,
            ];
        }, $pairs);
    }

    /** @return list<array<string, mixed>> */
    private function reports(ConsolidationGroup $group): array
    {
        return ConsolidationRun::query()->where('consolidation_group_id', $group->id)->with(GroupReportView::WITH)->latest('id')->limit(self::LATEST_REPORTS)->get()
            ->map(static fn (ConsolidationRun $run): array => GroupReportView::short($run))->values()->all();
    }
}
