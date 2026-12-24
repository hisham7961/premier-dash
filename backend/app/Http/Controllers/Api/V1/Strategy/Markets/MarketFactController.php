<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Markets;

use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\Grain;
use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Markets\MarketTopic;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Markets\EnterMarketFactRequest;
use App\Http\Resources\Strategy\MarketAnswer;
use App\Http\Support\MarketDesk;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyMarketFact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What is known about one market, fact by fact, and how a number of it moved. */
final class MarketFactController extends Controller
{
    /** So many years ahead a series is continued at most. */
    private const AHEAD = 3;

    public function __construct(private readonly MarketDesk $desk, private readonly MarketFacts $facts) {}

    public function index(Request $request, LegalEntity $entity, int $market): JsonResponse
    {
        $this->desk->market($market);
        $asked = $request->validate([
            'topic' => ['nullable', Rule::in(MarketTopic::ALL)], 'offer' => ['nullable', 'string', 'max:160'], 'earlier' => ['nullable', 'boolean'], 'in_words' => ['nullable', 'boolean'],
        ]);
        $all = ($request->boolean('earlier') ? StrategyMarketFact::query() : $this->facts->current())->with(['enteredBy', 'replacedBy'])->where('strategy_market_id', $market)
            ->when(isset($asked['topic']), static fn (Builder $query): Builder => $query->where('topic', $asked['topic']))
            ->when(isset($asked['offer']), static fn (Builder $query): Builder => $query->where('offer_key', $asked['offer']))
            // The numbers of a market are answered with the market itself.
            ->when($request->boolean('in_words'), static fn (Builder $query): Builder => $query->whereNull('measure'));
        $withheld = $all->clone()->count() !== $all->clone()->whateverItNeeds()->count();
        $page = $all->orderByDesc('seen_on')->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => array_map(static fn (StrategyMarketFact $one): array => [...MarketAnswer::fact($one), 'replaced_by' => $one->replacedBy === null ? null : (int) $one->replacedBy->id], $page->items()),
            'meta' => ['withheld' => $withheld, 'total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()],
        ]);
    }

    public function store(EnterMarketFactRequest $request, LegalEntity $entity, int $market): JsonResponse
    {
        $found = $this->desk->market($market);
        $fact = $this->facts->enter($this->desk->knows($entity, $request), $found, $request->validated(), MarketDesk::reader($request));

        return is_array($fact) ? Refusal::because($fact, 'strategy_markets') : response()->json(['data' => MarketAnswer::fact($fact)], $fact->wasRecentlyCreated ? 201 : 200);
    }

    public function evidence(Request $request, LegalEntity $entity, int $market, int $fact): JsonResponse
    {
        $this->desk->market($market);

        return response()->json(['data' => $this->desk->evidenceOf(StrategyMarketFact::query()->where('strategy_market_id', $market)->findOrFail($fact), $request)]);
    }

    /**
     * One measure over the years, each source by itself, and where it goes if it goes on like this. Numbers of two
     * sources, or that count two things, are two lines and never one.
     */
    public function series(Request $request, LegalEntity $entity, int $market, DatedNumbers $numbers): JsonResponse
    {
        $this->desk->market($market);
        $asked = $request->validate(['measure' => ['required', Rule::in(array_keys(MarketTopic::MEASURES))]]);
        $unit = MarketTopic::measure($asked['measure'])[1];
        $lines = $this->facts->current()->where('strategy_market_id', $market)->where('measure', $asked['measure'])->whereNotNull('value')->whereNull('value_to')->whereNotNull('about_to')
            ->orderBy('about_to')->orderBy('id')->get()->groupBy(static fn (StrategyMarketFact $one): string => implode('|', [$one->source_name, $one->definition, $one->currency, $one->offer_key]));

        return response()->json(['data' => [
            'measure' => MarketAnswer::coded('measures', $asked['measure']), 'unit' => $unit,
            'lines' => $lines->map(fn ($facts): array => [
                'source_name' => $facts[0]->source_name, 'definition' => $facts[0]->definition, 'currency' => $facts[0]->currency, 'offer_key' => $facts[0]->offer_key, 'is_official' => $facts[0]->source_kind === 'official_statistics',
                'outlook' => $numbers->project($facts->map(static fn (StrategyMarketFact $one): array => ['on' => $one->about_to->toDateString(), 'value' => MarketFacts::plain($one->value)])->all(), Grain::YEAR, self::AHEAD, $this->desk->today($entity), neverBelowNought: $unit !== 'percent'),
            ])->values(),
        ]]);
    }
}
