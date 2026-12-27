<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Guard;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Guard\ADay;
use App\Domain\Strategy\Guard\ChangeOfAGuardian;
use App\Domain\Strategy\Guard\ForecastBook;
use App\Domain\Strategy\Guard\GuardianDesk;
use App\Domain\Strategy\Guard\InPart;
use App\Domain\Strategy\Guard\Learning;
use App\Domain\Strategy\Guard\Questions;
use App\Domain\Strategy\Guard\Together;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Guard\ProposeLimitsRequest;
use App\Http\Requests\Strategy\Guard\SetGuardianRequest;
use App\Http\Resources\Strategy\GuardAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyForecast;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardianProposal;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The guardians of a company: how they stand, how they watch, and what is asked of them. */
final class GuardiansController extends Controller
{
    private const RUNS = 20;

    /** Nobody begins with more than so many matters. */
    private const BEGIN_WITH = 3;

    /** So many open incidents are laid beside each other. */
    private const OPEN_AT_MOST = 200;

    public function __construct(private readonly GuardianDesk $desk, private readonly CompanyKnowledge $knowledge, private readonly EntityClock $clock, private readonly Questions $questions) {}

    public function index(Request $request, LegalEntity $entity, StrategySwitch $switch): JsonResponse
    {
        $guardians = $this->desk->seen($this->knowledge->of($entity));
        $now = $this->now($entity);
        $last = StrategyGuardRun::query()->whereIn('id', StrategyGuardRun::query()->selectRaw('max(id)')->groupBy('guardian_id'))->get()->keyBy('guardian_id');
        $in = static fn (array $states) => StrategyIncident::query()->whereIn('state', $states)->selectRaw('guardian, severity, count(*) as many')->groupBy('guardian', 'severity')->toBase()->get();
        [$open, $putOff] = [$in(StrategyIncident::LIVE), $in(StrategyIncident::PUT_OFF)];
        $count = static fn ($rows): object => (object) $rows->groupBy('severity')->map(static fn ($of): int => (int) $of->sum('many'))->all();
        $newest = $last->sortByDesc('started_at')->first();

        return response()->json(['data' => [
            'is_working' => $switch->worksFor($entity),
            'open' => $count($open),
            // Put off and muted is not over. It is counted apart, so that nothing open does not read as nothing there.
            'put_off' => $count($putOff),
            'withheld' => IncidentsController::withheld() - count($inPart = InPart::openFor($request->user())),
            // What several guardians see and this reader only in part.
            'in_part' => array_map(GuardAnswer::inPart(...), $inPart),
            'begin_with' => GuardAnswer::together(array_slice(Together::of(StrategyIncident::query()->whereIn('state', StrategyIncident::LIVE)->orderBy('id')->limit(self::OPEN_AT_MOST)->get()), 0, self::BEGIN_WITH)),
            'last_look_at' => $guardians->max('looked_at')?->toIso8601String(),
            'data_as_of' => $newest?->data_as_of?->toIso8601String(),
            'sources' => GuardAnswer::sources($newest->coverage ?? []),
            'remedies_going' => StrategyRemedy::query()->whereIn('state', [StrategyRemedy::WAITING, StrategyRemedy::APPROVED, StrategyRemedy::UNDERWAY])->count(),
            'guardians' => $guardians->map(fn (StrategyGuardian $one): array => [
                ...GuardAnswer::guardian($one, $now, $last->get($one->id), $request->user(), $this->questions),
                'open' => $count($open->where('guardian', $one->guardian)), 'put_off' => $count($putOff->where('guardian', $one->guardian)),
            ])->values()->all(),
        ]]);
    }

    public function show(Request $request, LegalEntity $entity, string $guardian, Learning $learning, ADay $aDay): JsonResponse
    {
        $one = $this->desk->seen($this->knowledge->of($entity))->firstOrFail('guardian', $guardian);
        $runs = $one->runs()->orderByDesc('id')->limit(self::RUNS)->get();
        $metric = ForecastBook::OF[$guardian] ?? null;
        $reader = $request->user();

        return response()->json(['data' => [
            ...GuardAnswer::guardian($one, $this->now($entity), $runs->first(), $reader, $this->questions),
            'settings' => GuardAnswer::settings($one, $this->questions),
            // What it costs is said before somebody turns it on.
            'costs' => $aDay->costs($one),
            'told_to' => User::query()->whereKey($one->told_to)->orderBy('name')->get()->map(static fn (User $person): array => ['id' => (int) $person->id, 'name' => $person->name])->all(),
            'latest' => $runs->isEmpty() ? null : GuardAnswer::run($runs->first(), true, $reader, $this->questions),
            'runs' => $runs->map(fn (StrategyGuardRun $run): array => GuardAnswer::run($run, false, $reader, $this->questions))->all(),
            'learned' => $learning->scoreOf($one),
            'forecasts' => $metric === null || StrategyForecast::query()->where('guardian_id', $one->id)->doesntExist() ? null : ['metric' => $metric, ...ForecastBook::reliability((int) $entity->id, $metric)],
            'proposals' => $one->proposals()->with('proposedBy')->orderByDesc('id')->limit(10)->get()->map(fn (StrategyGuardianProposal $its): array => GuardAnswer::proposal($its, $reader, $this->questions))->all(),
            'versions' => $one->versions()->with('changedBy')->orderByDesc('version')->limit(self::RUNS)->get()->map(GuardAnswer::version(...))->all(),
        ]]);
    }

    /** Whoever could be told of what it finds: everybody who may see this company in the center. */
    public function people(LegalEntity $entity, string $guardian): JsonResponse
    {
        return response()->json(['data' => CompanyAuthority::peopleHoldingAt(Permissions::STRATEGY_VIEW, Book::ofEntity($entity))
            ->filter(static fn (User $one): bool => (bool) $one->is_active)
            ->sortBy('name')->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => $one->name])->values()->all()]);
    }

    public function update(SetGuardianRequest $request, LegalEntity $entity, string $guardian): JsonResponse
    {
        [$one, $problems] = $this->desk->set($this->one($entity, $guardian), $request->settings(), $request->validated('because'), $request->user());

        return $one === null ? Refusal::because($problems, 'strategy_guard') : response()->json(['data' => [
            ...GuardAnswer::guardian($one, $this->now($entity), null, $request->user(), $this->questions), 'settings' => GuardAnswer::settings($one, $this->questions),
        ]]);
    }

    /** What a guardian looks for is asked for here and holds once it is approved. */
    public function propose(ProposeLimitsRequest $request, LegalEntity $entity, string $guardian, ChangeOfAGuardian $changes): JsonResponse
    {
        $one = $this->one($entity, $guardian);
        $suggested = $request->has('suggestion_id') ? $one->proposals()->findOrFail($request->integer('suggestion_id')) : null;
        [$proposal, $problems] = $changes->propose($one, $request->settings(), $request->validated('because'), $request->user(), $suggested);

        return $proposal === null ? Refusal::because($problems, 'strategy_guard') : response()->json(['data' => GuardAnswer::proposal($proposal, $request->user(), $this->questions)], 201);
    }

    /** What the center suggested is not wanted. It is not suggested again on the same judgements. */
    public function dismiss(Request $request, LegalEntity $entity, StrategyGuardianProposal $proposal, AuditLogger $audit): JsonResponse
    {
        if ($proposal->state !== StrategyGuardianProposal::SUGGESTED) {
            return Refusal::because(['not_in_this_state'], 'strategy_guard');
        }

        $proposal->forceFill(['state' => StrategyGuardianProposal::WITHDRAWN])->save();
        $audit->log('strategy.guardian.suggestion_dismissed', $proposal, ['state' => ['from' => StrategyGuardianProposal::SUGGESTED, 'to' => StrategyGuardianProposal::WITHDRAWN]], actor: $request->user());

        return response()->json(['data' => GuardAnswer::proposal($proposal, $request->user(), $this->questions)]);
    }

    public function look(Request $request, LegalEntity $entity, string $guardian): JsonResponse
    {
        $one = $this->one($entity, $guardian);

        if (! $one->is_on) {
            return Refusal::because(['guardian_is_off'], 'strategy_guard');
        }

        $this->desk->lookNow($one, $request->user());

        return response()->json(['data' => GuardAnswer::guardian($one->refresh(), $this->now($entity), null, $request->user(), $this->questions)], 202);
    }

    public function run(Request $request, LegalEntity $entity, StrategyGuardRun $run): JsonResponse
    {
        return response()->json(['data' => GuardAnswer::run($run, true, $request->user(), $this->questions)]);
    }

    private function one(LegalEntity $entity, string $guardian): StrategyGuardian
    {
        return $this->desk->one($this->knowledge->of($entity), $guardian);
    }

    private function now(LegalEntity $entity): CarbonImmutable
    {
        return CarbonImmutable::now($this->clock->zoneOf($entity)['zone']);
    }
}
