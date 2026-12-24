<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Markets;

use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Markets\EntryDesk;
use App\Domain\Strategy\Markets\GapDesk;
use App\Domain\Strategy\Markets\MarketBook;
use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Markets\MarketTopic;
use App\Domain\Strategy\Markets\OfferAtHand;
use App\Domain\Strategy\Markets\PartnerDesk;
use App\Domain\Strategy\Profile\Statement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Markets\NameMarketRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\MarketAnswer;
use App\Http\Support\MarketDesk;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketGap;
use App\Models\StrategyPartnerCheck;
use App\Models\StrategyParty;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the forms and the filters of the markets are filled from, each by its name in both languages. */
final class MarketChoicesController extends Controller
{
    /** What `strategy_markets.<list>` names, by the name the answer has for it. */
    private const LISTS = [
        'kinds' => StrategyMarket::KINDS, 'states' => StrategyMarket::STATES, 'relations' => MarketBook::RELATIONS, 'buyers' => StrategyMarket::BUYERS, 'models' => NameMarketRequest::MODELS,
        'topics' => MarketTopic::ALL, 'bases' => MarketFacts::BASES, 'natures' => MarketFacts::NATURES,
        'gap_kinds' => GapDesk::KINDS, 'gap_states' => StrategyMarketGap::STATES,
        'roles' => PartnerDesk::ROLES, 'partner_states' => [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED, StrategyParty::EXCLUDED, StrategyParty::REJECTED], 'contacts' => PartnerDesk::CONTACTS, 'answers' => StrategyPartnerCheck::ANSWERS,
        'entry_states' => StrategyMarketEntry::STATES, 'what_for' => EntryDesk::WHAT_FOR, 'asks' => EntryDesk::ASKS, 'ask_states' => EntryDesk::STATES_OF_AN_ASK,
    ];

    public function __construct(private readonly MarketDesk $desk, private readonly MarketAnswer $answer) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $who = $this->desk->knows($entity, $request);
        $lists = [];

        foreach (self::LISTS as $name => $values) {
            $lists[$name] = array_map(static fn (string $one): array => MarketAnswer::coded($name, $one), $values);
        }

        return response()->json(['data' => [
            ...$lists,
            'measures' => array_map(static fn (string $one): array => [...MarketAnswer::coded('measures', $one), 'topic' => MarketTopic::measure($one)[0], 'unit' => MarketTopic::measure($one)[1]], array_keys(MarketTopic::MEASURES)),
            'gap_kinds_by_hand' => GapDesk::BY_HAND, 'offers' => array_values(array_map(static fn (OfferAtHand $one): array => $one->told(), OfferAtHand::of($who))),
            'activities' => array_values(array_unique(array_filter(array_map(static fn (Statement $one): ?string => $one->name('en') ?? $one->name('ar') ?? (is_string($one->value) ? $one->value : null), $who->activities())))),
            'markets' => $this->desk->narrowed($who, [])->reject(static fn (StrategyMarket $one): bool => $one->state === StrategyMarket::SET_ASIDE)->map($this->answer->short(...))->values(),
        ]]);
    }

    /** What an answer or a number can rest on: papers the company keeps, pages anybody can open and entries of the compliance center. */
    public function papers(Request $request, LegalEntity $entity, EvidenceDesk $evidence): JsonResponse
    {
        $asked = $request->validate(['words' => ['nullable', 'string', 'max:100']]);
        $page = StrategyEvidence::query()->whereIn('kind', [EvidenceKind::DOCUMENT, EvidenceKind::PUBLIC_OBSERVATION, EvidenceKind::LEGAL_REFERENCE])
            ->when(isset($asked['words']), static fn (Builder $query): Builder => $query->whereRaw('said::text ilike ?', ['%'.addcslashes($asked['words'], '%_\\').'%']))
            // One that was corrected is no longer what anything rests on.
            ->whereNotIn('id', StrategyEvidence::query()->whateverItNeeds()->whereNotNull('supersedes_id')->select('supersedes_id'))->orderByDesc('id')->paginate(25);

        return response()->json(['data' => EvidenceAnswer::of($evidence->among($entity, array_map(static fn (StrategyEvidence $one): int => (int) $one->id, $page->items()), MarketDesk::reader($request)))['rows'], 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()]]);
    }
}
