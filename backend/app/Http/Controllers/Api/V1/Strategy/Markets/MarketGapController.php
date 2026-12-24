<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Markets;

use App\Domain\Strategy\Markets\GapDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Markets\DecideGapRequest;
use App\Http\Requests\Strategy\Markets\EnterGapRequest;
use App\Http\Resources\Strategy\MarketAnswer;
use App\Http\Support\MarketDesk;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyMarketGap;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What is asked for and not well served, with what speaks for it and against it. */
final class MarketGapController extends Controller
{
    public function __construct(private readonly MarketDesk $desk, private readonly GapDesk $gaps, private readonly MarketAnswer $answer) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['nullable', Rule::in(GapDesk::KINDS)], 'state' => ['nullable', Rule::in(StrategyMarketGap::STATES)], 'market' => ['nullable', 'integer', 'min:1'], 'offer' => ['nullable', 'string', 'max:160'], 'words' => ['nullable', 'string', 'max:120'],
        ]);
        $like = '%'.addcslashes($asked['words'] ?? '', '%_\\').'%';
        $all = StrategyMarketGap::query()->with(['market.place', 'decidedBy'])
            ->when(isset($asked['kind']), static fn (Builder $query): Builder => $query->where('kind', $asked['kind']))
            ->when(isset($asked['state']), static fn (Builder $query): Builder => $query->where('state', $asked['state']))
            ->when(isset($asked['market']), static fn (Builder $query): Builder => $query->where('strategy_market_id', $asked['market']))
            ->when(isset($asked['offer']), static fn (Builder $query): Builder => $query->where('offer_key', $asked['offer']))
            ->when(isset($asked['words']), static fn (Builder $query): Builder => $query->where(static fn (Builder $any): Builder => $any->where('subject', 'ilike', $like)->orWhere('subject_ar', 'ilike', $like)));
        $withheld = $all->clone()->count() !== $all->clone()->whateverItNeeds()->count();
        $page = $all->orderByRaw("case state when 'suggested' then 0 when 'confirmed' then 1 when 'set_aside' then 2 else 3 end")->orderByDesc('last_seen_on')->orderByDesc('id')->paginate(50);

        return response()->json(['data' => array_map($this->answer->gap(...), $page->items()), 'meta' => ['withheld' => $withheld, 'total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()]]);
    }

    public function store(EnterGapRequest $request, LegalEntity $entity): JsonResponse
    {
        $gap = $this->gaps->enter($this->desk->knows($entity, $request), $request->validated(), MarketDesk::reader($request));

        return is_array($gap) ? Refusal::because($gap, 'strategy_markets') : response()->json(['data' => $this->whole($request, (int) $gap->id)], 201);
    }

    public function show(Request $request, LegalEntity $entity, int $gap): JsonResponse
    {
        return response()->json(['data' => $this->whole($request, $gap)]);
    }

    public function decide(DecideGapRequest $request, LegalEntity $entity, int $gap): JsonResponse
    {
        $this->gaps->decide($this->desk->gap($gap), $request->validated('decision'), $request->validated('because'), MarketDesk::reader($request));

        return $this->show($request, $entity, $gap);
    }

    /** @return array<string, mixed> */
    private function whole(Request $request, int $id): array
    {
        $gap = $this->desk->gap($id);

        return [...$this->answer->gap($gap), 'evidence' => $this->desk->evidenceOf($gap, $request)];
    }
}
