<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Rivals;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Rivals\EffectOnUs;
use App\Domain\Strategy\Rivals\ItemMatches;
use App\Domain\Strategy\Rivals\ResponseDesk;
use App\Domain\Strategy\Rivals\SightingKinds;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Rivals\ChooseResponseRequest;
use App\Http\Requests\Strategy\Rivals\MoveResponseRequest;
use App\Http\Requests\Strategy\Rivals\SupposeRequest;
use App\Http\Resources\Strategy\RivalAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\RivalDesk;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What changed, what may follow, what that would come to for us, and what somebody chose to do about it. */
final class RivalAheadController extends Controller
{
    public function __construct(private readonly RivalDesk $desk, private readonly EffectOnUs $effects, private readonly ResponseDesk $responses, private readonly StrategyTasks $tasks, private readonly ItemMatches $matches) {}

    public function changes(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'rival' => ['sometimes', 'integer', 'min:1'], 'item' => ['sometimes', 'integer', 'min:1'], 'dimension' => ['sometimes', Rule::in(SightingKinds::DIMENSIONS)], 'weight' => ['sometimes', Rule::in(StrategyRivalChange::WEIGHTS)],
            'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $page = StrategyRivalChange::query()->with(['party', 'item'])->whereHas('party')
            ->when(isset($asked['rival']), static fn (Builder $some): Builder => $some->where('strategy_party_id', StrategyParty::whichCountsFor((int) $asked['rival'])))
            ->when(isset($asked['item']), static fn (Builder $some): Builder => $some->where('strategy_rival_item_id', StrategyRivalItem::whichCountsFor((int) $asked['item'])))
            ->when(isset($asked['dimension']), static fn (Builder $some): Builder => $some->where('dimension', $asked['dimension']))
            ->when(isset($asked['weight']), static fn (Builder $some): Builder => $some->where('weight', $asked['weight']))
            ->when(isset($asked['from']), static fn (Builder $some): Builder => $some->where('seen_on', '>=', $asked['from']))
            ->when(isset($asked['to']), static fn (Builder $some): Builder => $some->where('seen_on', '<=', $asked['to']))
            ->orderByDesc('seen_on')->orderByDesc('id')->paginate(RivalDesk::size($request, 50));

        return response()->json(['data' => array_map(RivalAnswer::change(...), $page->items()), 'meta' => RivalDesk::pages($page)]);
    }

    public function outlooks(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'rival' => ['sometimes', 'integer', 'min:1'], 'kind' => ['sometimes', Rule::in(StrategyRivalOutlook::KINDS)], 'state' => ['sometimes', Rule::in([StrategyRivalOutlook::CURRENT, StrategyRivalOutlook::REPLACED, StrategyRivalOutlook::SETTLED, 'all'])],
        ]);
        $state = $asked['state'] ?? StrategyRivalOutlook::CURRENT;
        $page = StrategyRivalOutlook::query()->with(['party', 'item'])->whereHas('party')->when($state !== 'all', static fn (Builder $some): Builder => $some->where('state', $state))
            ->when(isset($asked['rival']), static fn (Builder $some): Builder => $some->where('strategy_party_id', StrategyParty::whichCountsFor((int) $asked['rival'])))
            ->when(isset($asked['kind']), static fn (Builder $some): Builder => $some->where('kind', $asked['kind']))
            ->orderByRaw("array_position(array['forecast', 'observed_change', 'hypothesis', 'anomaly', 'to_watch']::text[], kind::text)")->orderByDesc('worked_on')->orderBy('id')->paginate(RivalDesk::size($request, 50));

        return response()->json(['data' => array_map(RivalAnswer::outlook(...), $page->items()), 'meta' => RivalDesk::pages($page)]);
    }

    public function effectOfAChange(SupposeRequest $request, LegalEntity $entity, int $change): JsonResponse
    {
        return $this->effect($request, $entity, StrategyRivalChange::query()->with(['party', 'item'])->whereHas('party')->findOrFail(StrategyRivalChange::whichCountsFor($change)));
    }

    public function effectOfAnOutlook(SupposeRequest $request, LegalEntity $entity, int $outlook): JsonResponse
    {
        return $this->effect($request, $entity, StrategyRivalOutlook::query()->with(['party', 'item'])->whereHas('party')->findOrFail($outlook));
    }

    /** Somebody keeps an eye on it. */
    public function watch(Request $request, LegalEntity $entity, int $outlook): JsonResponse
    {
        $on = $request->validate(['until' => ['nullable', 'date_format:Y-m-d', 'after:today']])['until'] ?? null;
        [$task, $problems] = $this->responses->watch(StrategyRivalOutlook::query()->with('party')->whereHas('party')->findOrFail($outlook), $on, RivalDesk::reader($request));

        return $problems !== [] ? Refusal::because($problems, 'strategy_bridges') : response()->json(['data' => ['task_id' => $task]], 201);
    }

    public function responses(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['rival' => ['sometimes', 'integer', 'min:1'], 'state' => ['sometimes', Rule::in(StrategyRivalResponse::STATES)]]);
        $page = StrategyRivalResponse::query()->with(['party', 'change', 'outlook', 'chosenBy', 'carriedOutBy', 'lookedAtBy'])->whereHas('party')
            ->when(isset($asked['rival']), static fn (Builder $some): Builder => $some->where('strategy_party_id', StrategyParty::whichCountsFor((int) $asked['rival'])))
            ->when(isset($asked['state']), static fn (Builder $some): Builder => $some->where('state', $asked['state']))->orderByDesc('id')->paginate(RivalDesk::size($request, 25));

        return response()->json(['data' => array_map(static fn (StrategyRivalResponse $one): array => RivalAnswer::response($one), $page->items()), 'meta' => [...RivalDesk::pages($page), 'withheld' => $this->withheld()]]);
    }

    public function response(Request $request, LegalEntity $entity, int $response): JsonResponse
    {
        return response()->json(['data' => $this->whole($this->found($response), $request, $entity)]);
    }

    public function choose(ChooseResponseRequest $request, LegalEntity $entity): JsonResponse
    {
        $says = $request->validated();
        $about = isset($says['change'])
            ? StrategyRivalChange::query()->with(['party', 'item'])->whereHas('party')->findOrFail(StrategyRivalChange::whichCountsFor((int) $says['change']))
            : StrategyRivalOutlook::query()->with(['party', 'item'])->whereHas('party')->findOrFail((int) $says['outlook']);
        [$response, $problems] = $this->responses->choose($this->desk->knows($entity), $about, [...$says, 'suppose' => self::cases($request)], RivalDesk::reader($request));

        return $response === null ? Refusal::because($problems, 'strategy_rivals') : response()->json(['data' => $this->whole($response->refresh(), $request, $entity)], 201);
    }

    public function move(MoveResponseRequest $request, LegalEntity $entity, int $response): JsonResponse
    {
        $found = $this->found($response);
        $by = RivalDesk::reader($request);
        $who = $this->desk->knows($entity);
        $problems = match ($request->validated('state')) {
            StrategyRivalResponse::CARRIED_OUT => $this->responses->carriedOut($who, $found, $request->validated('on'), $request->validated('note'), $by),
            StrategyRivalResponse::LOOKED_AT => $this->responses->lookAt($who, $found, $request->validated('lesson'), $by),
            default => $this->responses->drop($found, $request->validated('lesson'), $by),
        };

        return $problems !== [] ? Refusal::because($problems, 'strategy_rivals') : response()->json(['data' => $this->whole($this->found($response), $request, $entity)]);
    }

    private function effect(SupposeRequest $request, LegalEntity $entity, StrategyRivalChange|StrategyRivalOutlook $about): JsonResponse
    {
        $reader = RivalDesk::reader($request);
        ['effect' => $effect, 'needs' => $needs] = $this->effects->of($this->desk->knows($entity), $about, $reader, self::cases($request));

        return response()->json([
            'data' => ['about' => $about instanceof StrategyRivalChange ? RivalAnswer::change($about) : RivalAnswer::outlook($about), ...RivalAnswer::effect($effect)],
            'meta' => ['withheld' => array_any($needs, static fn (string $one): bool => ! CompanyAuthority::holdsForEntity($reader, $one, (int) $entity->id))],
        ]);
    }

    private function found(int $response): StrategyRivalResponse
    {
        return StrategyRivalResponse::query()->with(['party', 'change', 'outlook', 'chosenBy', 'carriedOutBy', 'lookedAtBy'])->whereHas('party')->findOrFail($response);
    }

    /**
     * What was worked out on that day names an offer of ours and its price, so it is shown to whoever may read
     * of that offer today.
     *
     * @return array<string, mixed>
     */
    private function whole(StrategyRivalResponse $response, Request $request, LegalEntity $entity): array
    {
        [, $withheld] = $this->matches->toldTo(RivalDesk::reader($request), $this->desk->knows($entity));
        $isWithheld = in_array($response->effect['offer']['key'] ?? null, $withheld, true);

        return [...RivalAnswer::response($response, ! $isWithheld), 'effect_is_withheld' => $isWithheld, 'tasks' => $this->tasks->about($response, RivalDesk::reader($request))];
    }

    private function withheld(): bool
    {
        return StrategyRivalResponse::query()->count() !== StrategyRivalResponse::query()->whateverItNeeds()->count();
    }

    /** @return list<array{volume: int, price: int}> */
    private static function cases(Request $request): array
    {
        $cases = $request->input('suppose');

        return $cases === null ? EffectOnUs::SUPPOSED : array_map(static fn (array $one): array => ['volume' => (int) $one['volume'], 'price' => (int) ($one['price'] ?? 0)], array_values($cases));
    }
}
