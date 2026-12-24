<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Presence;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Strategy\Presence\Reputation\Mentions;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Presence\DecideMentionRequest;
use App\Http\Requests\Strategy\Presence\LinkTheLawRequest;
use App\Http\Requests\Strategy\Presence\NameAPageRequest;
use App\Http\Resources\Strategy\PresenceAnswer;
use App\Http\Support\PresenceDesk;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\TakeInAPageAboutUs;
use App\Models\LegalEntity;
use App\Models\StrategyMention;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Public pages of others that name the company, and what a person should ask of them. No answer here accuses anybody. */
final class MentionController extends Controller
{
    private const MONTHS = 6;

    public function __construct(private readonly PresenceDesk $desk, private readonly Mentions $mentions, private readonly EntityClock $clock) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'state' => ['sometimes', Rule::in([...StrategyMention::STATES, 'all'])], 'kind' => ['sometimes', Rule::in(StrategyMention::KINDS)], 'issue' => ['sometimes', Rule::in([...StrategyMention::ISSUES, 'any', 'none'])], 'words' => ['sometimes', 'string', 'max:100'],
        ]);
        $issue = $asked['issue'] ?? null;
        $page = self::all()->when(($asked['state'] ?? 'all') !== 'all', static fn (Builder $some): Builder => $some->where('state', $asked['state']))->when(isset($asked['kind']), static fn (Builder $some): Builder => $some->where('kind', $asked['kind']))
            ->when($issue === 'any', static fn (Builder $some): Builder => $some->whereNotNull('issue'))->when($issue === 'none', static fn (Builder $some): Builder => $some->whereNull('issue'))
            ->when(! in_array($issue, [null, 'any', 'none'], true), static fn (Builder $some): Builder => $some->where('issue', $issue))
            ->when(isset($asked['words']), static fn (Builder $some): Builder => $some->where(static fn (Builder $any): Builder => $any->where('title', 'ilike', '%'.addcslashes($asked['words'], '%_\\').'%')->orWhere('host', 'ilike', '%'.addcslashes($asked['words'], '%_\\').'%')))
            ->orderByRaw("state <> 'open' or issue is null")->orderByDesc('last_seen_on')->orderByDesc('id')->paginate(50);

        return PresenceDesk::list($page, PresenceAnswer::mention(...), [
            'recurring' => $this->recurring(), 'months' => $this->months($entity),
            'called' => $this->desk->called($entity, collect($page->items())->flatMap(static fn (StrategyMention $one): array => $one->named), PresenceDesk::reader($request)),
        ]);
    }

    public function show(Request $request, LegalEntity $entity, int $mention): JsonResponse
    {
        $found = self::all()->findOrFail($mention);

        return response()->json(['data' => PresenceAnswer::mention($found), 'meta' => ['called' => $this->desk->called($entity, $found->named, PresenceDesk::reader($request))]]);
    }

    /** Read in the background. Where the page does not name the company, nothing is kept of it. */
    public function store(NameAPageRequest $request, LegalEntity $entity, AuditLogger $audit): JsonResponse
    {
        $address = (string) $request->validated('address');

        if (OurSide::of($this->desk->knows($entity))->isOurs($address)) {
            return Refusal::because(['is_our_own_page'], PresenceDesk::WORDS);
        }

        $by = PresenceDesk::reader($request);
        TakeInAPageAboutUs::dispatch((int) $entity->id, null, $address, (int) $by->id);
        $audit->log('strategy.mention.page_named', $entity, context: ['legal_entity_id' => (int) $entity->id, 'host' => PublicPlace::of($address)?->host], actor: $by);

        return response()->json(['data' => ['is_queued' => true]], 202);
    }

    public function decide(DecideMentionRequest $request, LegalEntity $entity, int $mention): JsonResponse
    {
        $found = self::all()->findOrFail($mention);

        if ($found->state === $request->validated('state')) {
            return Refusal::because(['not_from_here'], PresenceDesk::WORDS, 409);
        }

        $this->mentions->decide($found, $request->validated('state'), $request->validated('because'), PresenceDesk::reader($request));

        return response()->json(['data' => PresenceAnswer::mention(self::all()->findOrFail($mention))]);
    }

    public function linkTheLaw(LinkTheLawRequest $request, LegalEntity $entity, int $mention): JsonResponse
    {
        $found = self::all()->findOrFail($mention);
        $this->mentions->linkTheLaw($found, $request->validated('link'), PresenceDesk::reader($request));

        return response()->json(['data' => PresenceAnswer::mention($found->refresh())]);
    }

    /** Put the shop into the book of outside parties. It waits there until somebody says what it is. */
    public function party(Request $request, LegalEntity $entity, int $mention): JsonResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'min:2', 'max:255']])['name'];
        $found = self::all()->findOrFail($mention);
        $problems = $this->mentions->putInTheBook($this->desk->knows($entity), $found, $name, PresenceDesk::reader($request));

        return $problems !== [] ? Refusal::because($problems, PresenceDesk::WORDS) : response()->json(['data' => PresenceAnswer::mention(self::all()->findOrFail($mention))]);
    }

    /** A concern that is written on more than one site. @return list<array<string, mixed>> */
    private function recurring(): array
    {
        return StrategyMention::query()->where('state', '!=', StrategyMention::SET_ASIDE)->whereJsonLength('concerns', '>', 0)->limit(1_000)->get(['id', 'host', 'concerns'])
            ->flatMap(static fn (StrategyMention $one): array => array_map(static fn (string $theme): array => ['theme' => $theme, 'host' => $one->host], $one->concerns))->groupBy('theme')
            ->map(static fn ($same, string $theme): array => ['value' => $theme, 'label' => Said::of('strategy_presence.themes.'.$theme), 'sites' => $same->pluck('host')->unique()->count(), 'pages' => $same->count()])
            ->filter(static fn (array $one): bool => $one['sites'] > 1)->sortByDesc('sites')->values()->all();
    }

    /**
     * The pages by the month in which each was seen here for the first time. It says how much was found and not how
     * much is spoken: more is found where more is looked for.
     *
     * @return list<array{month: string, pages: int, to_ask: int}>
     */
    private function months(LegalEntity $company): array
    {
        $first = $this->clock->today($company)->startOfMonth()->subMonths(self::MONTHS - 1);
        $seen = StrategyMention::query()->where('state', '!=', StrategyMention::SET_ASIDE)->where('first_seen_on', '>=', $first->toDateString())
            ->selectRaw("to_char(first_seen_on, 'YYYY-MM') as month, count(*) as pages, count(issue) as to_ask")->groupByRaw("to_char(first_seen_on, 'YYYY-MM')")->toBase()->get()->keyBy('month');

        return array_map(static function (int $on) use ($first, $seen): array {
            $month = $first->addMonths($on)->format('Y-m');

            return ['month' => $month, 'pages' => (int) ($seen[$month]->pages ?? 0), 'to_ask' => (int) ($seen[$month]->to_ask ?? 0)];
        }, range(0, self::MONTHS - 1));
    }

    /** @return Builder<StrategyMention> */
    private static function all(): Builder
    {
        return StrategyMention::query()->with(['party', 'decidedBy', 'addedBy']);
    }
}
