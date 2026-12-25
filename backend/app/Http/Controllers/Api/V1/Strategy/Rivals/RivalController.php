<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Rivals;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Rivals\PeerFit;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\SightingKinds;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Rivals\DecideRivalRequest;
use App\Http\Requests\Strategy\Rivals\NameRivalRequest;
use App\Http\Requests\Strategy\Rivals\UpdateRivalRequest;
use App\Http\Resources\Strategy\RivalAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\RivalDesk;
use App\Jobs\Strategy\LookAtRivals;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use App\Models\StrategyRivalSighting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** The directory of competitors, and one of them. */
final class RivalController extends Controller
{
    public function __construct(private readonly RivalDesk $desk, private readonly RivalBook $book, private readonly PartyBook $parties) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'state' => ['sometimes', Rule::in(['live', 'all', ...StrategyParty::STATES])], 'kind' => ['sometimes', Rule::in([...StrategyRival::KINDS, 'open'])],
            'words' => ['sometimes', 'string', 'max:100'], 'country' => ['sometimes', 'regex:/^[A-Z]{2}$/'],
        ]);
        $state = $asked['state'] ?? 'live';
        $page = (match ($state) {
            'live' => RivalBook::followed(),
            // One that was joined to another is that other, and is none beside it.
            'all' => RivalBook::all()->where('state', '!=', StrategyParty::MERGED),
            default => RivalBook::all()->where('state', $state),
        })
            ->when(isset($asked['country']), static fn (Builder $some): Builder => $some->whereJsonContains('markets', $asked['country']))
            ->when(isset($asked['words']), static fn (Builder $some): Builder => $some->where(static function (Builder $any) use ($asked): void {
                $like = '%'.addcslashes($asked['words'], '%_\\').'%';
                $any->where('name', 'ilike', $like)->orWhere('name_ar', 'ilike', $like)->orWhere('domain', 'ilike', $like);
            }))
            ->when(isset($asked['kind']), static function (Builder $some) use ($asked): void {
                $of = StrategyRival::query()->whereRaw('coalesce(said_kind, worked_kind) = ?', [$asked['kind']])->select('strategy_party_id');
                $asked['kind'] === 'open' ? $some->whereNotIn('id', StrategyRival::query()->whereRaw('coalesce(said_kind, worked_kind) is not null')->select('strategy_party_id')) : $some->whereIn('id', $of);
            })
            ->orderByRaw("case state when 'confirmed' then 0 when 'suggested' then 1 else 2 end")->orderBy('name')->orderBy('id')->paginate(RivalDesk::size($request, 25));
        $ids = array_map(static fn (StrategyParty $one): int => (int) $one->id, $page->items());
        $rivals = StrategyRival::query()->with(['saidBy', 'termsBy', 'score'])->whereIn('strategy_party_id', $ids)->get()->keyBy('strategy_party_id');
        $count = static fn (Builder $of): array => $of->whereIn('strategy_party_id', $ids)->groupBy('strategy_party_id')->selectRaw('strategy_party_id, count(*) as many')->pluck('many', 'strategy_party_id')->all();
        $items = $count(StrategyRivalItem::query()->whereNull('gone_since'));
        $changes = $count(StrategyRivalChange::query()->where('weight', StrategyRivalChange::MATERIAL)->where('seen_on', '>=', now()->subDays(30)->toDateString()));
        $read = StrategyRivalPage::query()->whereIn('strategy_party_id', $ids)->where('is_followed', true)->groupBy('strategy_party_id')
            ->selectRaw("strategy_party_id, max(read_at) as last, count(*) as pages, count(*) filter (where state not in ('read', 'unchanged')) as not_read")->toBase()->get()->keyBy('strategy_party_id');
        $ours = $this->parties->companiesOf(RivalDesk::reader($request), $page->items());

        return response()->json([
            'data' => array_map(static fn (StrategyParty $one): array => [
                ...RivalAnswer::party($one, $rivals[$one->id] ?? null), 'fit' => self::fit($rivals[$one->id] ?? null), 'items' => (int) ($items[$one->id] ?? 0), 'material_changes' => (int) ($changes[$one->id] ?? 0),
                'pages' => (int) ($read[$one->id]->pages ?? 0), 'pages_not_read' => (int) ($read[$one->id]->not_read ?? 0), 'last_read_at' => self::moment($read[$one->id]->last ?? null), 'our_company' => self::company($ours[$one->id] ?? null),
            ], $page->items()),
            'meta' => [
                ...RivalDesk::pages($page), 'readiness' => $this->desk->knows($entity)->isReadyFor(Purpose::COMPARISON),
                'withheld' => RivalBook::followed()->count() !== RivalBook::followed()->whateverItNeeds()->count(),
            ],
        ]);
    }

    public function store(NameRivalRequest $request, LegalEntity $entity): JsonResponse
    {
        $by = RivalDesk::reader($request);
        $party = $this->book->name($this->desk->knows($entity), $request->validated(), $by);

        return $party instanceof Said
            ? response()->json(['message' => __('strategy_rivals.not_saved', locale: 'en'), 'message_ar' => __('strategy_rivals.not_saved', locale: 'ar'), 'problems' => ['is_ours'], 'details' => [['code' => 'is_ours', 'en' => $party->in('en'), 'ar' => $party->in('ar')]]], 422)
            : response()->json(['data' => $this->whole($party, $request)], 201);
    }

    public function show(Request $request, LegalEntity $entity, int $party): JsonResponse
    {
        return response()->json(['data' => $this->whole($this->desk->party($party), $request)]);
    }

    /** What a person says of them: which kind of competitor, and on what terms their prices are shown. */
    public function update(UpdateRivalRequest $request, LegalEntity $entity, int $party): JsonResponse
    {
        $found = $this->desk->party($party);
        $by = RivalDesk::reader($request);
        $who = $this->desk->knows($entity);
        $says = $request->validated();

        if (array_key_exists('kind', $says)) {
            $this->book->sayKind($who, $found, $says['kind'], $says['because'] ?? null, $by);
        }

        $terms = array_intersect_key($says, ['tax' => 1, 'shipping' => 1, 'scope' => 1]);
        $terms === [] || $this->book->sayTerms($who, $found, $terms, $by);

        return response()->json(['data' => $this->whole($this->desk->party($party), $request)]);
    }

    public function decide(DecideRivalRequest $request, LegalEntity $entity, int $party): JsonResponse
    {
        $found = $this->desk->party($party);
        $into = $request->validated('into') === null ? null : $this->desk->party((int) $request->validated('into'));

        if ($into !== null && ($into->is($found) || $into->state === StrategyParty::MERGED || $found->state === StrategyParty::MERGED)) {
            return Refusal::because(['cannot_be_joined'], 'strategy_rivals');
        }

        $decided = $this->book->decide($found, $request->validated('decision'), $request->validated('because'), RivalDesk::reader($request), $into);

        return response()->json(['data' => $this->whole($into ?? $decided->refresh(), $request)]);
    }

    /** Read their pages now, in the background. */
    public function read(Request $request, LegalEntity $entity, int $party): JsonResponse
    {
        $found = $this->desk->party($party);

        if (! in_array($found->state, [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED], true)) {
            return Refusal::because(['nobody_follows_them'], 'strategy_rivals');
        }

        if (! StrategyRivalPage::query()->where('strategy_party_id', $found->id)->where('is_followed', true)->exists()) {
            return Refusal::because(['no_page_to_read'], 'strategy_rivals');
        }

        LookAtRivals::dispatch((int) $entity->id, (int) $found->id, (int) RivalDesk::reader($request)->id);

        return response()->json(['data' => ['is_queued' => true, 'said' => Said::of('strategy_rivals.reading_soon')]], 202);
    }

    /** @return array<string, mixed> */
    private function whole(StrategyParty $party, Request $request): array
    {
        $rival = StrategyRival::query()->with(['saidBy', 'termsBy', 'score', 'thoseThatWent.saidBy', 'thoseThatWent.termsBy'])->where('strategy_party_id', $party->id)->first();
        $seen = StrategyRivalSighting::query()->where('strategy_party_id', $party->id)->whereNull('gone_since')->groupBy('dimension')->selectRaw('dimension, count(*) as many, max(last_seen_on) as last')->toBase()->get()->keyBy('dimension');
        $items = StrategyRivalItem::query()->where('strategy_party_id', $party->id)->whereNull('gone_since');
        // What they sell and what it costs is counted by their items, and everything else by what was seen of it.
        $sides = array_filter([
            ...$seen->all(),
            SightingKinds::PRODUCT => (clone $items)->toBase()->selectRaw('count(*) as many, max(last_seen_on) as last')->first(),
            SightingKinds::PRICE => StrategyRivalPrice::query()->whereIn('strategy_rival_item_id', (clone $items)->select('id'))->toBase()->selectRaw('count(distinct strategy_rival_item_id) as many, max(seen_on) as last')->first(),
        ], static fn (object $one): bool => (int) $one->many > 0);

        return [
            ...RivalAnswer::party($party->refresh(), $rival), 'aliases' => $party->aliases, 'identifiers' => (object) $party->identifiers, 'fit' => self::fit($rival), 'confidence' => Confidence::fromKept($party->confidence),
            'state_because' => $party->decided_because, 'our_company' => self::company($this->parties->companiesOf(RivalDesk::reader($request), [$party])[$party->id] ?? null),
            'may_be_the_same' => array_map(static fn (array $one): array => ['id' => (int) $one['party']->id, 'name' => $one['party']->name, 'domain' => $one['party']->domain], $this->parties->mayBeTheSame($party)),
            'items' => $items->count(), 'dimensions' => array_map(static fn (string $one): array => [
                'value' => $one, 'label' => Said::of('strategy_rivals.dimensions.'.$one), 'count' => (int) ($sides[$one]->many ?? 0), 'last_seen_on' => $sides[$one]->last ?? null,
                'why_none' => isset($sides[$one]) ? null : Said::of('strategy_rivals.nothing_seen.'.$one),
            ], SightingKinds::DIMENSIONS),
            'pages' => StrategyRivalPage::query()->where('strategy_party_id', $party->id)->where('is_followed', true)->orderByRaw("case kind when 'site' then 0 else 1 end")->orderBy('id')->limit(RivalBook::MOST_PAGES)->get()->map(RivalAnswer::page(...))->all(),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function fit(?StrategyRival $rival): ?array
    {
        $score = $rival?->score;

        return $score === null ? null : ['value' => $score->value, 'coverage' => $score->coverage, 'parts' => array_map(static fn (array $part): array => [
            ...$part, 'label' => Said::of('strategy_rivals.fit.parts.'.$part['key']), 'missing' => $part['missing'] === null ? null : Said::fromKept($part['missing']),
        ], $score->parts), 'model' => PeerFit::MODEL, 'out_of_date' => RivalAnswer::outOfDate($rival)];
    }

    /** @return array{id: int, name: string, name_ar: ?string}|null */
    private static function company(?LegalEntity $company): ?array
    {
        return $company === null ? null : ['id' => (int) $company->id, 'name' => $company->name, 'name_ar' => $company->name_ar];
    }

    private static function moment(?string $at): ?string
    {
        return $at === null ? null : Carbon::parse($at)->toIso8601String();
    }
}
