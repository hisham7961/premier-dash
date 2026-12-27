<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Tower\Raised\OfTheGuardians;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Enterprise\Value\Ledger;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Chances\ChancePages;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use App\Models\StrategyOpportunity;
use App\Models\StrategyScore;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * What could be won: the opportunities of the strategic center by the score they were given there, and the improvements
 * of ours nobody carried out yet by what they were estimated at. The two stand under each other and are never added.
 */
final readonly class ChancesNow
{
    private const NOT_BEGUN = [EnterpriseImprovement::DISCOVERED, EnterpriseImprovement::INVESTIGATED, EnterpriseImprovement::MEASURED, EnterpriseImprovement::SIMULATED, EnterpriseImprovement::RECOMMENDED, EnterpriseImprovement::APPROVED, EnterpriseImprovement::ASSIGNED];

    public function __construct(private StrategySwitch $switch) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @return array{list: list<array<string, mixed>>, all: int, closed: int} the best known first; `closed` companies are not told of by the strategic center
     */
    public function opportunities(array $companies, User $reader, int $most): array
    {
        $open = OfTheGuardians::openTo($reader, $companies, $this->switch);
        $query = StrategyOpportunity::query()->whereIn('strategy_opportunities.legal_entity_id', $open)->whereIn('strategy_opportunities.stage', StrategyOpportunity::OPEN)->whereNull('strategy_opportunities.joined_to_id');
        $all = $open === [] ? 0 : $query->clone()->count();
        $newest = StrategyScore::query()->where('model', ChanceScore::MODEL)->where('subject_type', 'strategy_opportunities')->whereIn('legal_entity_id', $open)->selectRaw('distinct on (subject_id) subject_id, value, coverage, worked_on')->orderBy('subject_id')->orderByDesc('worked_on')->orderByDesc('id');
        $rows = $all === 0 ? collect() : $query->leftJoinSub($newest->toBase(), 'scored', 'scored.subject_id', '=', 'strategy_opportunities.id')->orderByRaw('scored.value desc nulls last')->orderBy('strategy_opportunities.id')->limit($most)
            ->get(['strategy_opportunities.*', 'scored.value as score', 'scored.coverage as score_coverage', 'scored.worked_on as scored_on']);

        return ['all' => $all, 'closed' => count($companies) - count($open), 'list' => $rows->map(static fn (StrategyOpportunity $one): array => [
            'key' => 'opportunity-'.$one->id, 'company' => (int) $one->legal_entity_id, 'title' => Said::of('enterprise_tower.as_told', ['what' => ['en' => (string) ($one->titled['en'] ?? ''), 'ar' => (string) ($one->titled['ar'] ?? $one->titled['en'] ?? '')]]),
            'stage' => Said::of('strategy_chances.stages.'.$one->stage), 'score' => $one->getAttribute('score') === null ? null : Metric::ok(BigDecimal::of($one->getAttribute('score'))), 'since' => $one->found_on->toDateString(), 'owner' => $one->owner_id === null ? null : (int) $one->owner_id, 'link' => ChancePages::one($one),
        ])->values()->all()];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return array{list: list<array<string, mixed>>, all: int}
     */
    public function improvements(array $companies, User $reader, int $most): array
    {
        $open = self::improvementsOpenTo($reader, $companies);
        $query = EnterpriseImprovement::query()->whereIn('legal_entity_id', $open)->whereIn('stage', self::NOT_BEGUN)->whereNull('ended_at')->whereNull('joined_to_id');
        $all = $open === [] ? 0 : $query->clone()->count();
        // The largest within a currency; two currencies are not held against each other.
        $rows = $all === 0 ? collect() : $query->with(['values' => static fn ($its) => $its->whereNull('ended_at')])
            ->orderByRaw('(select max(v.amount_to) from enterprise_values v where v.enterprise_improvement_id = enterprise_improvements.id and v.ended_at is null and v.kind = ?) desc nulls last', [EnterpriseValue::ESTIMATED])->orderBy('id')->limit($most)->get();

        return ['closed' => count($companies) - count($open), 'all' => $all, 'list' => $rows->map(static fn (EnterpriseImprovement $one): array => [
            'key' => 'improvement-'.$one->id, 'company' => (int) $one->legal_entity_id, 'title' => ImprovementTold::title($one), 'stage' => Said::of('enterprise_assure.stages.'.$one->stage),
            'worth' => Ledger::amount($one->values->firstWhere('kind', EnterpriseValue::ESTIMATED)), 'since' => $one->created_at->toDateString(), 'owner' => $one->owner_id === null ? null : (int) $one->owner_id, 'link' => Improvements::page($one),
        ])->values()->all()];
    }

    /**
     * Improvements are read where the work of a company is, with the right to it.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    public static function improvementsOpenTo(User $reader, array $companies): array
    {
        return array_values(array_filter($companies, static fn (int $one): bool => CompanyAuthority::holdsForEntity($reader, P::ENTERPRISE_VIEW_OPERATIONS, $one)));
    }
}
