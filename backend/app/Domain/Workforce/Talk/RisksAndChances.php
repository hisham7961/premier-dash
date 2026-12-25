<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Chances\ChancePages;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Planning\PlanPages;
use App\Domain\Strategy\Said;
use App\Models\StrategyAnalysis;
use App\Models\StrategyAnalysisItem;
use App\Models\StrategyOpportunity;
use App\Models\StrategyPlanVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;
use Illuminate\Support\Collection;

/**
 * The risks and the chances the Chief of Staff names in a brief. Each stands in a record already: a project that is
 * stuck or past its day, a risk of the plan in force, a threat or an opening of the company's analysis, an opportunity
 * that is open. It is told in the words of its record with the way there. Nothing is concluded, and where the records
 * hold none, that is said.
 */
final readonly class RisksAndChances
{
    /** So many of one source. The way leads to all of them. */
    private const OF_EACH = 3;

    private const HEAVY = ['high' => 0, 'medium' => 1, 'low' => 2];

    /** @return list<BriefFact> */
    public function of(WorkforceOffice $office, BriefAsk $ask): array
    {
        $company = (int) $ask->who->company->id;
        $most = $ask->most(self::OF_EACH);
        $risks = [...$this->projects($office, $ask, $most), ...$this->ofThePlan($company, $ask, $most), ...$this->ofTheAnalysis($company, 'threat', 'risk_analysis', $ask, $most)];
        $chances = [...$this->opportunities($company, $ask, $most), ...$this->ofTheAnalysis($company, 'opportunity', 'chance_analysis', $ask, $most)];

        return [
            ...($risks === [] ? [self::none('no_risks', '/workforce/projects?office='.$office->id, $ask)] : $risks),
            ...($chances === [] ? [self::none('no_chances', ChancePages::all($company), $ask)] : $chances),
        ];
    }

    /** @return list<BriefFact> */
    private function projects(WorkforceOffice $office, BriefAsk $ask, int $most): array
    {
        return WorkforceProject::query()->where('office_id', $office->id)->whereIn('state', WorkforceProject::OPEN)
            ->where(static fn ($any) => $any->where('state', WorkforceProject::STUCK)->orWhere('due_on', '<', $ask->days->endDate()))
            ->orderByRaw("state = 'stuck' desc")->orderBy('due_on')->orderBy('id')->limit($most)->get()
            ->map(static fn (WorkforceProject $one): BriefFact => self::fact($one->state === WorkforceProject::STUCK ? 'risk_stuck' : 'risk_late',
                ['title' => $one->title] + ($one->state === WorkforceProject::STUCK ? [] : ['day' => $one->due_on->toDateString()]), $one->state === WorkforceProject::STUCK ? 'high' : 'medium', $ask, "/workforce/projects/{$one->id}?office={$office->id}", 'project:'.$one->id))->all();
    }

    /** @return list<BriefFact> the heaviest first, as whoever wrote the plan weighed them */
    private function ofThePlan(int $company, BriefAsk $ask, int $most): array
    {
        $plans = StrategyPlanVersion::query()->where('legal_entity_id', $company)->where('state', StrategyPlanVersion::IN_FORCE)->orderBy('id')->get();

        return $plans->flatMap(static fn (StrategyPlanVersion $one): Collection => collect($one->risks ?? [])->filter(static fn (array $risk): bool => trim((string) ($risk['text'] ?? '')) !== '')->map(static fn (array $risk): array => [$one, $risk]))
            ->sortBy(static fn (array $of): int => (self::HEAVY[$of[1]['effect'] ?? ''] ?? 3) * 4 + (self::HEAVY[$of[1]['likelihood'] ?? ''] ?? 3))->take($most)
            ->map(static fn (array $of): BriefFact => self::fact('risk_plan', ['text' => $of[1]['text'], 'plan' => $of[0]->name], ($of[1]['effect'] ?? null) === 'high' ? 'medium' : 'low', $ask, PlanPages::plan((int) $of[0]->strategy_plan_id), 'plan:'.$of[0]->strategy_plan_id.':'.($of[1]['key'] ?? hash('xxh32', $of[1]['text']))))->values()->all();
    }

    /** @return list<BriefFact> */
    private function ofTheAnalysis(int $company, string $place, string $key, BriefAsk $ask, int $most): array
    {
        $last = StrategyAnalysis::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('kind', StrategyAnalysis::SWOT)->where('state', StrategyAnalysis::LIVE)->orderByDesc('id')->first();

        return $last === null ? [] : StrategyAnalysisItem::query()->whateverItNeeds()->where('strategy_analysis_id', $last->id)->where('place', $place)->where('state', StrategyAnalysisItem::KEPT)->whereNull('replaced_by_id')
            ->orderByRaw("case weight when 'high' then 0 when 'medium' then 1 else 2 end")->orderByDesc('id')->limit($most)->get()
            ->map(static fn (StrategyAnalysisItem $one): BriefFact => self::fact($key, ['text' => $one->text ?? self::sentence((array) $one->said)], $place === 'threat' && $one->weight === 'high' ? 'medium' : 'low', $ask, PlanPages::analysis((int) $last->id), 'analysis:'.$one->id, [...(array) $last->needs, ...(array) $one->needs]))->all();
    }

    /** @return list<BriefFact> those that are open, the ones that wait for a yes and the newest signs first */
    private function opportunities(int $company, BriefAsk $ask, int $most): array
    {
        return StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company)->whereIn('stage', StrategyOpportunity::OPEN)->whereNull('joined_to_id')
            ->orderByRaw("stage = 'awaiting_approval' desc")->orderByDesc('last_seen_on')->orderByDesc('id')->limit($most)->get()
            ->map(static fn (StrategyOpportunity $one): BriefFact => self::fact('chance_open', ['title' => ['en' => (string) $one->titled['en'], 'ar' => (string) ($one->titled['ar'] ?? $one->titled['en'])]], 'low', $ask, ChancePages::one($one), 'opportunity:'.$one->id, (array) $one->needs))->all();
    }

    /** A sentence the center wrote itself is put into both languages when it is read, as it is everywhere. */
    private static function sentence(array $said): Said|string
    {
        return isset($said['key']) ? Said::of($said['key'], $said['with'] ?? []) : '';
    }

    /** @param array<string, mixed> $with @param list<string> $needs */
    private static function fact(string $key, array $with, string $severity, BriefAsk $ask, string $link, string $about, array $needs = []): BriefFact
    {
        return new BriefFact(Said::of('strategy_office.workforce.'.$key, $with), $severity, $ask->days->endDate(), needs: array_values(array_unique([Permissions::WORKFORCE_VIEW, ...$needs])), link: $link, about: 'workforce:'.$about);
    }

    private static function none(string $key, string $link, BriefAsk $ask): BriefFact
    {
        return self::fact($key, [], 'low', $ask, $link, $key);
    }
}
