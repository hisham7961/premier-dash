<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Look;

use App\Domain\Research\Search\AdapterStates;
use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\AimKind;
use App\Domain\Strategy\Discovery\AskedWord;
use App\Domain\Strategy\Discovery\Question;
use App\Domain\Strategy\Discovery\ResearchPlan;
use App\Domain\Strategy\Discovery\ResearchPlanner;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Profile\Readiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Look\AskForResearchRequest;
use App\Http\Support\ListQuery;
use App\Http\Support\LookView;
use App\Http\Support\Refusal;
use App\Http\Support\ResearchView;
use App\Jobs\Strategy\CarryOnResearch;
use App\Models\LegalEntity;
use App\Models\StrategyFind;
use App\Models\StrategyResearchRun;
use App\Models\StrategyResearchStep;
use App\Models\StrategySearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What a company goes looking for outside: what it could ask, what was asked, in which words, and what came of it. */
final class ResearchController extends Controller
{
    private const SORTABLE = ['asked_on' => 'asked_on', 'id' => 'id'];

    public function __construct(private readonly ResearchRuns $runs, private readonly CompanyKnowledge $knowledge) {}

    /** What there is to ask with, before anything is asked. */
    public function show(LegalEntity $entity, AdapterStates $adapters): JsonResponse
    {
        $who = $this->knowledge->of($entity);
        $readiness = $who->isReadyFor(Purpose::RESEARCH);
        $words = [];

        foreach (['en', 'ar'] as $language) {
            foreach ($who->publicTerms($language) as $one) {
                $words[$one->statementKey] ??= ['key' => $one->statementKey, 'section' => $one->section, 'en' => null, 'ar' => null];
                $words[$one->statementKey][$language] ??= $one->term;
            }
        }

        return response()->json(['data' => [
            'readiness' => $readiness, 'is_exploratory' => $readiness->state !== Readiness::READY,
            'kinds' => LookView::all('kinds', AimKind::ALL), 'public_words' => array_values($words),
            'ways' => array_values(array_map(ResearchView::adapter(...), array_filter($adapters->all(), static fn (array $one): bool => in_array($one['does'], ['search', 'read', 'render'], true)))),
            'limits' => ['usual' => Aim::USUAL, 'most' => Aim::MOST],
        ]]);
    }

    /** The words that would leave, each with where it comes from. Nothing is asked and nothing is kept. */
    public function plan(AskForResearchRequest $request, LegalEntity $entity, ResearchPlanner $planner): JsonResponse
    {
        return response()->json(['data' => self::planned($planner->plan($this->knowledge->of($entity), $request->aim()))]);
    }

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $said = $request->validate([
            ...ListQuery::rules(self::SORTABLE), 'kind' => ['nullable', Rule::in(AimKind::ALL)], 'state' => ['nullable', Rule::in(StrategyResearchRun::STATES)],
        ]);
        $runs = $this->ofThe($entity)
            ->when($said['kind'] ?? null, static fn (Builder $any, string $one): Builder => $any->where('kind', $one))
            ->when($said['state'] ?? null, static fn (Builder $any, string $one): Builder => $any->where('state', $one));
        $found = ListQuery::apply($runs, $request, self::SORTABLE, 'asked_on');

        return response()->json(['data' => array_map(LookView::run(...), $found->items()), 'meta' => [
            ...ListQuery::meta($found, $request, self::SORTABLE, 'asked_on'), 'kinds' => LookView::all('kinds', AimKind::ALL), 'states' => LookView::all('run_states', StrategyResearchRun::STATES),
        ]]);
    }

    public function store(AskForResearchRequest $request, LegalEntity $entity): JsonResponse
    {
        [$run, $problems, $plan] = $this->runs->start($this->knowledge->of($entity), $request->aim(), $request->user());

        if ($run === null) {
            $no = Refusal::because($problems, 'strategy_look');

            return $no->setData([...(array) $no->getData(true), 'stopped' => self::planned($plan)['stopped']]);
        }

        if ($run->wasRecentlyCreated) {
            CarryOnResearch::dispatch((int) $entity->id, (int) $run->id);
        }

        return response()->json(['data' => LookView::run($this->ofThe($entity)->findOrFail($run->id)), 'meta' => ['is_new' => $run->wasRecentlyCreated]], $run->wasRecentlyCreated ? 201 : 200);
    }

    public function run(LegalEntity $entity, int $run): JsonResponse
    {
        $one = $this->ofThe($entity)->find($run);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        $finds = StrategyFind::query()->where('last_run_id', $one->id)->selectRaw('strength, count(*) as n')->groupBy('strength')->pluck('n', 'strength');

        return response()->json(['data' => [
            ...LookView::run($one), 'aim' => $one->aim, 'gaps' => $one->gaps, 'profile_version' => $one->profileVersion?->version, 'stopped_by' => LookView::person($one->stoppedBy),
            'found' => array_map(static fn (string $strength): array => ['strength' => LookView::said('strengths', $strength), 'count' => (int) ($finds[$strength] ?? 0)], StrategyFind::STRENGTHS),
            'cost' => $one->searches()->whereNotNull('cost')->selectRaw('currency, sum(cost) as paid')->groupBy('currency')->pluck('paid', 'currency'),
            'steps_in_order' => $one->steps()->with('search')->orderBy('position')->limit(200)->get()->map(LookView::step(...))->all(),
        ]]);
    }

    /** Every search that left for this company, of its runs and of its watchlists. */
    public function searches(Request $request, LegalEntity $entity): JsonResponse
    {
        $sortable = ['asked_at' => 'asked_at', 'id' => 'id'];
        $said = $request->validate([...ListQuery::rules($sortable), 'state' => ['nullable', Rule::in(StrategySearch::STATES)], 'run_id' => ['nullable', 'integer', 'min:1'], 'item_id' => ['nullable', 'integer', 'min:1']]);
        $found = ListQuery::apply(StrategySearch::query()->where('legal_entity_id', $entity->id)
            ->when($said['state'] ?? null, static fn (Builder $any, string $one): Builder => $any->where('state', $one))
            ->when($said['run_id'] ?? null, static fn (Builder $any, int $one): Builder => $any->where('strategy_research_run_id', $one))
            ->when($said['item_id'] ?? null, static fn (Builder $any, int $one): Builder => $any->where('strategy_watch_item_id', $one)), $request, $sortable, 'id');

        return response()->json([
            'data' => array_map(static fn (StrategySearch $one): array => [...LookView::search($one), 'run_id' => $one->strategy_research_run_id, 'item_id' => $one->strategy_watch_item_id], $found->items()),
            'meta' => ListQuery::meta($found, $request, $sortable, 'id'),
        ]);
    }

    public function stop(Request $request, LegalEntity $entity, int $run): JsonResponse
    {
        $one = $this->ofThe($entity)->find($run);

        return match (true) {
            $one === null => Refusal::notFound('strategy_look'),
            ! $this->runs->stop($one, $request->user()) => Refusal::because(['research_is_over'], 'strategy_look', 409),
            default => $this->run($entity, $run),
        };
    }

    public function again(Request $request, LegalEntity $entity, int $run): JsonResponse
    {
        $one = $this->ofThe($entity)->find($run);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        if (! $this->runs->again($one, $request->user())) {
            return Refusal::because([in_array($one->refresh()->state, StrategyResearchRun::OPEN, true) ? 'research_is_under_way' : 'research_is_over'], 'strategy_look', 409);
        }

        CarryOnResearch::dispatch((int) $entity->id, $run);

        return $this->run($entity, $run);
    }

    /** @return Builder<StrategyResearchRun> */
    private function ofThe(LegalEntity $entity): Builder
    {
        return StrategyResearchRun::query()->where('legal_entity_id', $entity->id)->with(['askedBy', 'stoppedBy', 'profileVersion'])
            ->withCount(['steps', 'steps as over_count' => static fn (Builder $steps): Builder => $steps->whereIn('state', [StrategyResearchStep::DONE, StrategyResearchStep::NOT_DONE]), 'finds']);
    }

    /** @return array<string, mixed> */
    private static function planned(ResearchPlan $plan): array
    {
        return [
            'may_begin' => $plan->mayBegin(), 'problems' => Refusal::sentences($plan->problems, 'strategy_look'), 'is_exploratory' => $plan->isExploratory(), 'would_help' => $plan->wouldHelp(),
            'searches' => array_map(static fn (Question $one): array => [
                'words' => $one->words(), 'language' => $one->language, 'country' => $one->country, 'origin' => LookView::origin(array_map(static fn (AskedWord $part): array => $part->toKept(), $one->parts)),
            ], $plan->questions),
            'addresses' => $plan->seeds, 'beyond' => $plan->beyond, 'limits' => $plan->aim->limits,
            'stopped' => array_map(static fn (array $one): array => ['text' => $one['text'], 'why' => LookView::said('problems', $one['why'])], $plan->stopped),
        ];
    }
}
