<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Planning;

use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Strategy\Planning\PlanDesk;
use App\Domain\Strategy\Planning\PlanDifference;
use App\Domain\Strategy\Planning\PlanFromQuestion;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Planning\AnswerPlanRequest;
use App\Http\Requests\Strategy\Planning\AskForPlanRequest;
use App\Http\Requests\Strategy\Planning\BeginPlanRequest;
use App\Http\Requests\Strategy\Planning\SavePlanRequest;
use App\Http\Resources\Strategy\PlanAnswer;
use App\Http\Support\GateWords;
use App\Http\Support\PlanFinder;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** The strategic plans of a company, their versions, and the way of a draft to a yes. */
final class PlanController extends Controller
{
    private const WORDS = 'strategy_plans';

    public function __construct(private readonly PlanFinder $find, private readonly PlanDesk $desk, private readonly PlanAnswer $answer) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['state' => ['nullable', Rule::in(StrategyPlan::STATES)], 'words' => ['nullable', 'string', 'max:100']]);
        $who = $this->find->knows($entity, $request);
        $reader = PlanFinder::reader($request);
        $page = StrategyPlan::query()->with(['inForce.owner', 'insteadOf', 'startedBy', 'decidedBy'])
            ->when(isset($asked['state']), static fn (Builder $query): Builder => $query->where('state', $asked['state']))
            ->when(isset($asked['words']), static fn (Builder $query): Builder => $query->where('name', 'ilike', '%'.addcslashes($asked['words'], '%_\\').'%'))
            ->orderByRaw("case state when 'in_force' then 0 when 'draft' then 1 else 2 end")->orderByDesc('id')->paginate(25);

        return response()->json(['data' => array_map(fn (StrategyPlan $one): array => $this->answer->row($who, $one, $reader), $page->items()), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]]);
    }

    public function store(BeginPlanRequest $request, LegalEntity $entity): JsonResponse
    {
        $insteadOf = $request->validated('instead_of') === null ? null : $this->find->plan((int) $request->validated('instead_of'));

        return $this->planned(fn (): JsonResponse => $this->begun($request, $entity, $this->desk->begin($this->find->knows($entity, $request), Arr::except($request->validated(), 'instead_of'), PlanFinder::reader($request), $insteadOf)));
    }

    /** A wish with a number in it, made into a draft step by step. */
    public function ask(AskForPlanRequest $request, LegalEntity $entity, PlanFromQuestion $question): JsonResponse
    {
        return $this->begun($request, $entity, $question->make($this->find->knows($entity, $request), $request->validated(), PlanFinder::reader($request)));
    }

    public function show(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $asked = $request->validate(['version' => ['nullable', 'integer', 'min:1']]);

        return $this->told($request, $entity, $plan, isset($asked['version']) ? (int) $asked['version'] : null);
    }

    public function draft(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $asked = $request->validate(['on_version' => ['nullable', 'integer', 'min:1']]);
        $found = $this->find->plan($plan);
        [$draft, $problems] = $this->desk->draft($this->find->knows($entity, $request), $found, isset($asked['on_version']) ? $this->find->version($found, (int) $asked['on_version']) : null, PlanFinder::reader($request));

        return $draft === null ? Refusal::because($problems, self::WORDS) : $this->told($request, $entity, $plan, $draft->version, 201);
    }

    public function save(SavePlanRequest $request, LegalEntity $entity, int $plan, int $version): JsonResponse
    {
        return $this->planned(fn (): JsonResponse => $this->after(
            $this->desk->save($this->find->knows($entity, $request), $this->of($plan, $version), Arr::except($request->validated(), 'revision'), (int) $request->validated('revision'), PlanFinder::reader($request)), $request, $entity, $plan, $version,
        ));
    }

    public function submit(Request $request, LegalEntity $entity, int $plan, int $version): JsonResponse
    {
        $asked = $request->validate(['revision' => ['required', 'integer', 'min:1']]);

        return $this->after($this->desk->submit($this->find->knows($entity, $request), $this->of($plan, $version), (int) $asked['revision'], PlanFinder::reader($request)), $request, $entity, $plan, $version);
    }

    public function approve(AnswerPlanRequest $request, LegalEntity $entity, int $plan, int $version): JsonResponse
    {
        return $this->answered($request, $entity, $plan, $version, yes: true);
    }

    public function refuse(AnswerPlanRequest $request, LegalEntity $entity, int $plan, int $version): JsonResponse
    {
        return $this->answered($request, $entity, $plan, $version, yes: false);
    }

    public function withdraw(Request $request, LegalEntity $entity, int $plan, int $version): JsonResponse
    {
        return $this->after($this->desk->takeBack($this->of($plan, $version), PlanFinder::reader($request)), $request, $entity, $plan, $version);
    }

    public function leave(Request $request, LegalEntity $entity, int $plan, int $version): JsonResponse
    {
        return $this->after($this->desk->leave($this->of($plan, $version), PlanFinder::reader($request)), $request, $entity, $plan, $version);
    }

    public function end(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $asked = $request->validate(['because' => ['required', 'string', 'min:3', 'max:2000']]);
        $problems = $this->desk->end($this->find->plan($plan), $asked['because'], PlanFinder::reader($request));

        return $problems === [] ? $this->told($request, $entity, $plan) : Refusal::because($problems, self::WORDS);
    }

    public function difference(Request $request, LegalEntity $entity, int $plan): JsonResponse
    {
        $asked = $request->validate(['from' => ['nullable', 'integer', 'min:1'], 'to' => ['required', 'integer', 'min:1']]);
        $now = $this->of($plan, (int) $asked['to']);
        $was = isset($asked['from']) ? $this->of($plan, (int) $asked['from']) : $now->writtenOn;
        abort_if($was === null, 404);

        return response()->json(['data' => ['from' => $was->version, 'to' => $now->version, ...PlanDifference::between($this->find->knows($entity, $request), $was, $now, PlanFinder::reader($request))]]);
    }

    /** A plan told by a model in plain words. Without a provider or a budget there are none, and the plan is whole as it is. */
    public function words(Request $request, LegalEntity $entity, int $plan, PutsIntoWords $words): JsonResponse
    {
        $asked = $request->validate(['version' => ['nullable', 'integer', 'min:1'], 'language' => ['required', Rule::in(['en', 'ar'])]]);
        $version = $this->of($plan, isset($asked['version']) ? (int) $asked['version'] : null);

        return response()->json(['data' => ['words' => $words->about($version, PlanFinder::reader($request), $asked['language'])]]);
    }

    private function of(int $plan, ?int $version): StrategyPlanVersion
    {
        return $this->find->version($this->find->plan($plan), $version);
    }

    /** @param  array{0: StrategyPlanVersion|null, 1: list<string>}  $made */
    private function begun(Request $request, LegalEntity $entity, array $made): JsonResponse
    {
        return $made[0] === null ? Refusal::because($made[1], self::WORDS) : $this->told($request, $entity, (int) $made[0]->strategy_plan_id, 1, 201);
    }

    private function answered(AnswerPlanRequest $request, LegalEntity $entity, int $plan, int $version, bool $yes): JsonResponse
    {
        $found = $this->of($plan, $version);
        $problems = $this->desk->answer($found, $yes, PlanFinder::reader($request), $request->validated('digest'), $request->validated('note'));

        return $problems === [] ? $this->told($request, $entity, $plan, $version) : GateWords::refusal($problems, self::WORDS, $request->validated('digest'), $found->approval()->first());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, Request $request, LegalEntity $entity, int $plan, int $version): JsonResponse
    {
        return $problems === [] ? $this->told($request, $entity, $plan, $version) : Refusal::because($problems, self::WORDS, in_array('somebody_wrote_meanwhile', $problems, true) ? 409 : 422);
    }

    private function told(Request $request, LegalEntity $entity, int $plan, ?int $version = null, int $status = 200): JsonResponse
    {
        $who = $this->find->knows($entity, $request);
        $found = $this->find->plan($plan);
        $shown = $this->find->version($found, $version);

        return response()->json(['data' => [
            ...$this->answer->row($who, $found, PlanFinder::reader($request)), 'versions' => $this->answer->versions($found), 'version' => $this->answer->version($who, $found, $shown, $this->find->lawOf($who, $shown), PlanFinder::reader($request)),
        ]], $status);
    }

    /** A calculation the engine cannot do comes back with the field and the reason in both languages. */
    private function planned(Closure $work): JsonResponse
    {
        try {
            return $work();
        } catch (InvalidProjectPlan $e) {
            // @redaction-exempt A sentence of the engine about a field of the calculation, written here and never by a server.
            return response()->json(['message' => $e->getMessage(), 'message_ar' => $e->arabic, 'errors' => ['project.'.$e->field => [$e->getMessage()]], 'errors_ar' => ['project.'.$e->field => [$e->arabic]]], 422);
        }
    }
}
