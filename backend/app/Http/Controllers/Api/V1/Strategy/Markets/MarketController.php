<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Markets;

use App\Domain\Strategy\Markets\EntryDesk;
use App\Domain\Strategy\Markets\MarketBook;
use App\Domain\Strategy\Markets\MarketComparison;
use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Markets\OfficialReading;
use App\Domain\Strategy\Markets\PlaceBook;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Markets\AskMarketsRequest;
use App\Http\Requests\Strategy\Markets\ChangeMarketRequest;
use App\Http\Requests\Strategy\Markets\DecideMarketRequest;
use App\Http\Requests\Strategy\Markets\NameMarketRequest;
use App\Http\Resources\Strategy\MarketAnswer;
use App\Http\Support\MarketDesk;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\LookAtMarkets;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketFact;
use App\Models\StrategyMarketGap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The markets a company looks at: where it sells, where it wants to, and what may be worth a look. */
final class MarketController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private readonly MarketDesk $desk, private readonly MarketBook $book, private readonly MarketAnswer $answer) {}

    public function index(AskMarketsRequest $request, LegalEntity $entity, OfficialReading $official): JsonResponse
    {
        $who = $this->desk->knows($entity, $request);
        $all = $this->desk->narrowed($who, $request->validated());
        $page = max(1, (int) $request->integer('page', 1));
        $facts = $this->counts(StrategyMarketFact::class, $all->modelKeys());
        $gaps = $this->counts(StrategyMarketGap::class, $all->modelKeys());

        return response()->json([
            'data' => $all->forPage($page, self::PER_PAGE)->map(fn (StrategyMarket $one): array => [
                ...$this->answer->market($one, $who, MarketDesk::reader($request)), 'facts' => $facts[$one->id] ?? 0, 'gaps' => $gaps[$one->id] ?? 0,
            ])->values(),
            'meta' => [
                'withheld' => StrategyMarket::query()->count() !== StrategyMarket::query()->whateverItNeeds()->count(), 'total' => $all->count(), 'page' => $page, 'pages' => max(1, (int) ceil($all->count() / self::PER_PAGE)), 'readiness' => $who->isReadyFor(Purpose::MARKET),
                'official_is_off_because' => ($why = $official->whyNot()) === null ? null : MarketAnswer::whyNotRead($why),
            ],
        ]);
    }

    /** What a place is chosen from: the countries of the register with their parts, and the regions they belong to. */
    public function places(Request $request, LegalEntity $entity, PlaceBook $places): JsonResponse
    {
        $asked = $request->validate(['country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/']]);
        $who = $this->desk->knows($entity, $request);
        $told = $places->countries()->keys()->map($places->told(...));

        return response()->json(['data' => [
            'countries' => $told->map(fn (array $one): array => [...$one, 'is_left_out' => $this->book->isLeftOut($who, $one['code'])])->values(),
            'regions' => $told->pluck('region')->filter()->unique('code')->values(),
            'parts' => array_map(static fn (Jurisdiction $one): array => ['id' => (int) $one->id, 'country' => $one->country_code, 'name' => $one->name, 'name_ar' => $one->name_ar ?? $one->name, 'level' => $one->level], $places->partsOf($asked['country'] ?? null)),
        ]]);
    }

    public function store(NameMarketRequest $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->desk->knows($entity, $request);
        $market = $this->book->name($who, $request->validated(), MarketDesk::reader($request));

        return $market instanceof StrategyMarket ? response()->json(['data' => $this->whole($request, $entity, $who, (int) $market->id)], 201) : Refusal::because($market, 'strategy_markets');
    }

    public function show(Request $request, LegalEntity $entity, int $market): JsonResponse
    {
        return response()->json(['data' => $this->whole($request, $entity, $this->desk->knows($entity, $request), $market)]);
    }

    public function update(ChangeMarketRequest $request, LegalEntity $entity, int $market): JsonResponse
    {
        $this->book->change($this->desk->market($market), $request->validated(), MarketDesk::reader($request));

        return $this->show($request, $entity, $market);
    }

    public function decide(DecideMarketRequest $request, LegalEntity $entity, int $market): JsonResponse
    {
        $problems = $this->book->decide($this->desk->knows($entity, $request), $this->desk->market($market), $request->validated('decision'), $request->validated('because'), MarketDesk::reader($request));

        return $problems === [] ? $this->show($request, $entity, $market) : Refusal::because($problems, 'strategy_markets');
    }

    /** The official numbers of its country again, in the background. */
    public function read(Request $request, LegalEntity $entity, int $market, OfficialReading $official): JsonResponse
    {
        $found = $this->desk->market($market);
        $problems = array_keys(array_filter([
            'only_a_country_has_official_numbers' => $found->kind !== StrategyMarket::COUNTRY, 'market_is_set_aside' => $found->state === StrategyMarket::SET_ASIDE, 'official_is_off' => $official->whyNot() !== null,
        ]));

        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_markets');
        }

        LookAtMarkets::dispatch((int) $entity->id, (int) $found->id, (int) MarketDesk::reader($request)->id);

        return response()->json(['data' => ['is_queued' => true, 'said' => Said::of('strategy_markets.reading_soon')]], 202);
    }

    /** @return array<string, mixed> */
    private function whole(Request $request, LegalEntity $entity, Knowledge $who, int $id): array
    {
        $market = $this->desk->market($id);
        $read = new \ArrayObject;
        $law = $this->desk->lawOf($who, $market, read: $read)->whole;
        $numbers = app(MarketFacts::class)->newest($who, [$id])[$id] ?? [];
        $withheld = app(MarketFacts::class)->withheld([$id])[$id] ?? [];

        return [
            ...$this->answer->market($market, $who, MarketDesk::reader($request)),
            'numbers' => collect($numbers)->flatMap(static fn (array $things, string $measure): array => array_map(static fn (Collection $facts): array => [
                'measure' => MarketAnswer::coded('measures', $measure), 'sources_disagree' => $facts->count() > 1, 'facts' => $facts->map(MarketAnswer::fact(...))->all(),
            ], $things))->values()->all(),
            'withheld' => $withheld !== [],
            'topics' => app(MarketFacts::class)->current()->where('strategy_market_id', $id)->toBase()->selectRaw('topic, count(*) as facts, max(seen_on)::text as seen_on')->groupBy('topic')->orderBy('topic')->get()
                ->map(static fn (object $one): array => ['topic' => MarketAnswer::coded('topics', $one->topic), 'facts' => (int) $one->facts, 'seen_on' => $one->seen_on])->all(),
            'law' => $law,
            'has_to_hold' => app(MarketComparison::class)->hasToHold($who, $market, $law, $numbers, $withheld),
            'gaps' => StrategyMarketGap::query()->where('strategy_market_id', $id)->whereIn('state', [StrategyMarketGap::SUGGESTED, StrategyMarketGap::CONFIRMED])->count(),
            'entries' => StrategyMarketEntry::query()->with(['market.place', 'newest', 'startedBy', 'decidedBy'])->where('strategy_market_id', $id)->orderByDesc('id')->limit(20)->get()
                ->map(fn (StrategyMarketEntry $one): array => $this->answer->entry($one, app(EntryDesk::class)->whyNotReady($who, $one, $read)))->all(),
            'parts' => StrategyMarket::query()->with('place')->where('parent_id', $id)->orderBy('id')->limit(50)->get()->map($this->answer->short(...))->all(),
        ];
    }

    /**
     * @param  class-string<StrategyMarketFact|StrategyMarketGap>  $of
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function counts(string $of, array $ids): array
    {
        return $of::query()->whereIn('strategy_market_id', $ids)->toBase()->selectRaw('strategy_market_id, count(*) as so_many')->groupBy('strategy_market_id')->pluck('so_many', 'strategy_market_id')->map(static fn (mixed $one): int => (int) $one)->all();
    }
}
