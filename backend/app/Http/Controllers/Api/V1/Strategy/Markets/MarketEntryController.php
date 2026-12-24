<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Markets;

use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Strategy\Markets\EntryDesk;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Markets\BeginEntryRequest;
use App\Http\Requests\Strategy\Markets\DecideEntryRequest;
use App\Http\Requests\Strategy\Markets\GiveEntryTaskRequest;
use App\Http\Requests\Strategy\Markets\ReviseEntryRequest;
use App\Http\Requests\Strategy\Markets\TryEntryRequest;
use App\Http\Resources\Strategy\MarketAnswer;
use App\Http\Support\MarketDesk;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyMarketEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Papers on going into a market: what it takes, what it costs, when it pays back and what holds it back. */
final class MarketEntryController extends Controller
{
    /** As long as the name of a task may be. */
    private const LONGEST_NAME = 200;

    public function __construct(private readonly MarketDesk $desk, private readonly EntryDesk $entries, private readonly MarketAnswer $answer, private readonly StrategyTasks $tasks) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['state' => ['nullable', Rule::in(StrategyMarketEntry::STATES)], 'market' => ['nullable', 'integer', 'min:1']]);
        $page = StrategyMarketEntry::query()->with(['market.place', 'newest', 'startedBy', 'decidedBy'])
            ->when(isset($asked['state']), static fn (Builder $query): Builder => $query->where('state', $asked['state']))
            ->when(isset($asked['market']), static fn (Builder $query): Builder => $query->where('strategy_market_id', $asked['market']))
            ->orderByRaw("case state when 'ready' then 0 when 'draft' then 1 else 2 end")->orderByDesc('id')->paginate(50);

        $who = $this->desk->knows($entity, $request);
        $read = new \ArrayObject;

        return response()->json(['data' => array_map(fn (StrategyMarketEntry $one): array => $this->answer->entry($one, $this->entries->whyNotReady($who, $one, $read)), $page->items()), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()]]);
    }

    public function attempt(TryEntryRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->planned(function () use ($request, $entity): JsonResponse {
            $worked = $this->entries->work($this->desk->knows($entity, $request), $request->validated('plan'));

            return $worked['problems'] === [] ? response()->json(['data' => ['figures' => $worked['figures']]]) : Refusal::because($worked['problems'], 'strategy_markets');
        });
    }

    public function store(BeginEntryRequest $request, LegalEntity $entity): JsonResponse
    {
        $market = $this->desk->market((int) $request->validated('market_id'));

        return $this->planned(function () use ($request, $entity, $market): JsonResponse {
            $who = $this->desk->knows($entity, $request);
            $entry = $this->entries->begin($who, $market, $request->validated(), $this->desk->lawOf($who, $market, $request->validated('activity')), MarketDesk::reader($request));

            return is_array($entry) ? Refusal::because($entry, 'strategy_markets') : response()->json(['data' => $this->whole($request, $entity, (int) $entry->id)], 201);
        });
    }

    public function show(Request $request, LegalEntity $entity, int $entry): JsonResponse
    {
        return response()->json(['data' => $this->whole($request, $entity, $entry)]);
    }

    public function revise(ReviseEntryRequest $request, LegalEntity $entity, int $entry): JsonResponse
    {
        $found = $this->desk->entry($entry);

        return $this->planned(function () use ($request, $entity, $found): JsonResponse {
            $who = $this->desk->knows($entity, $request);
            $version = $this->entries->revise($who, $found, $request->validated(), $this->desk->lawOf($who, $found->market, $request->validated('activity')), MarketDesk::reader($request));

            return is_array($version) ? Refusal::because($version, 'strategy_markets', in_array('somebody_wrote_a_newer_one', $version, true) ? 409 : 422) : response()->json(['data' => $this->whole($request, $entity, (int) $found->id)], 201);
        });
    }

    public function version(Request $request, LegalEntity $entity, int $entry, int $version): JsonResponse
    {
        $found = $this->desk->entry($entry);

        return response()->json(['data' => MarketAnswer::version($found->versions()->with('madeBy')->where('version', $version)->firstOrFail())]);
    }

    public function decide(DecideEntryRequest $request, LegalEntity $entity, int $entry): JsonResponse
    {
        $found = $this->desk->entry($entry);
        $problems = $this->entries->decide($this->desk->knows($entity, $request), $found, (int) $request->validated('on_version'), $request->validated('decision'), $request->validated('because'), MarketDesk::reader($request));

        return $problems === [] ? $this->show($request, $entity, $entry) : Refusal::because($problems, 'strategy_markets', in_array('somebody_wrote_a_newer_one', $problems, true) ? 409 : 422);
    }

    /** What the paper still asks for, as a task of whoever takes it. */
    public function task(GiveEntryTaskRequest $request, LegalEntity $entity, int $entry): JsonResponse
    {
        $found = $this->desk->entry($entry);
        $by = MarketDesk::reader($request);
        $title = Said::of('strategy_markets.task', ['ask' => Said::of('strategy_markets.asks.'.$request->validated('ask')), 'entry' => $found->name])->in($by->locale ?? 'ar');
        [$id, $problems] = $this->tasks->open($found, EntryDesk::TASK, new TaskAsk(mb_substr($title, 0, self::LONGEST_NAME), $request->validated('detail'), $request->validated('target_on')), $by);

        return $id === null ? Refusal::because($problems, 'strategy_core') : response()->json(['data' => ['tasks' => $this->tasks->about($found, $by)]], 201);
    }

    /** @return array<string, mixed> */
    private function whole(Request $request, LegalEntity $entity, int $id): array
    {
        $entry = $this->desk->entry($id);
        $who = $this->desk->knows($entity, $request);
        $law = $this->desk->lawOf($who, $entry->market, $entry->newest->activity);

        $holdsBack = $this->entries->holdsBack($who, $entry, $entry->newest, $law);

        return [
            ...$this->answer->entry($entry, array_values(array_filter($holdsBack, static fn (array $one): bool => $one['is_in_the_way']))), 'newest' => MarketAnswer::version($entry->newest), 'law' => $law->whole,
            'holds_back' => $holdsBack,
            'versions' => $entry->versions()->with('madeBy')->orderByDesc('version')->get(['id', 'strategy_market_entry_id', 'version', 'made_by', 'created_at', 'needs'])->map(static fn ($one): array => [
                'version' => $one->version, 'made_by' => $one->madeBy?->name, 'made_at' => $one->created_at->toIso8601String(),
            ])->all(),
            'tasks' => $this->tasks->about($entry, MarketDesk::reader($request)),
            // What this paper is not, in words, so that nobody takes it for a decision.
            'note_on_sales' => Said::of('strategy_markets.sales_belong_where_made'), 'note_on_approval' => Said::of('strategy_markets.approves_nothing'),
        ];
    }

    /** A plan the engine cannot work out comes back with the field and the reason in both languages. */
    private function planned(\Closure $work): JsonResponse
    {
        try {
            return $work();
        } catch (InvalidProjectPlan $e) {
            // @redaction-exempt A sentence of the engine about a field of the plan, written here and never by a server.
            return response()->json(['message' => $e->getMessage(), 'message_ar' => $e->arabic, 'details' => [['code' => 'plan', 'en' => $e->getMessage(), 'ar' => $e->arabic]], 'errors' => ['plan.'.$e->field => [$e->getMessage()]], 'errors_ar' => ['plan.'.$e->field => [$e->arabic]]], 422);
        }
    }
}
