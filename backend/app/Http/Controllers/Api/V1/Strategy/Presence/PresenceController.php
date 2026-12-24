<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Presence;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Presence\BrandScore;
use App\Domain\Strategy\Presence\Channels\ChannelState;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Strategy\Presence\PresenceTold;
use App\Domain\Strategy\Presence\Sites\PageKinds;
use App\Domain\Strategy\Presence\Sites\SiteState;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Http\Controllers\Controller;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\PresenceAnswer;
use App\Http\Support\PresenceDesk;
use App\Jobs\Strategy\LookAtAPlace;
use App\Models\LegalEntity;
use App\Models\ResearchPageVersion;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceAdvice;
use App\Models\StrategyPresenceFinding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyScore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The sites and channels of the company as a stranger finds them, the score of all of it, and what each says rests on. */
final class PresenceController extends Controller
{
    /** What can be asked what it rests on. */
    private const RESTS = ['finding' => StrategyPresenceFinding::class, 'mention' => StrategyMention::class, 'score' => StrategyScore::class];

    public function __construct(private readonly PresenceDesk $desk, private readonly SiteState $sites, private readonly ChannelState $channels) {}

    public function index(Request $request, LegalEntity $entity, ScoreDesk $scores): JsonResponse
    {
        $places = PresencePlaces::ours()->orderByRaw("kind <> 'site'")->orderBy('id')->get();
        $open = StrategyPresenceFinding::query()->where('state', StrategyPresenceFinding::OPEN)->whereIn('strategy_presence_place_id', $places->pluck('id'))->selectRaw('severity, count(*) as many')->groupBy('severity')->toBase()->pluck('many', 'severity');
        $trend = $scores->trend(BrandScore::MODEL, $entity);
        $newest = $trend->scores === [] ? null : $trend->scores[array_key_last($trend->scores)];

        return response()->json(['data' => [
            'readiness' => $this->desk->knows($entity)->isReadyFor(Purpose::PRESENCE),
            'sites' => $places->where('kind', StrategyPresencePlace::SITE)->map($this->site(...))->values(),
            'channels' => $places->where('kind', '!=', StrategyPresencePlace::SITE)->map(static fn (StrategyPresencePlace $one): array => [...PresenceAnswer::place($one), 'why_not_read' => ChannelState::whyUnread($one)])->values(),
            'open_findings' => array_map(static fn (string $one): int => (int) ($open[$one] ?? 0), array_combine(Severity::ALL, Severity::ALL)),
            'mentions_to_look_at' => StrategyMention::query()->where('state', StrategyMention::OPEN)->whereNotNull('issue')->count(),
            'advice_to_decide' => StrategyPresenceAdvice::query()->where('state', StrategyPresenceAdvice::PROPOSED)->count(),
            'score' => $newest === null ? null : ['value' => $newest->value, 'coverage' => $newest->coverage, 'on' => $newest->worked_on->toDateString(), 'change' => $trend->change, 'why_not_compared' => $trend->whyNotCompared],
        ]]);
    }

    public function show(Request $request, LegalEntity $entity, int $place): JsonResponse
    {
        $site = $this->desk->ourSite($place);
        $beside = $this->sites->besidePeers($this->desk->knows($entity), $site);

        return response()->json(['data' => [...$this->site($site), 'availability' => $this->sites->availability($site), 'speed' => $this->sites->speed($site), 'beside_peers' => $beside]]);
    }

    /** The pages of the last time the site was gone through. */
    public function pages(Request $request, LegalEntity $entity, int $place): JsonResponse
    {
        $asked = $request->validate(['kind' => ['sometimes', Rule::in(PageKinds::ALL)]]);
        $pages = $this->sites->lastWalk($this->desk->ourSite($place))->when(isset($asked['kind']), static fn ($some) => $some->where('kind', $asked['kind']));

        return response()->json(['data' => $pages->map(PresenceAnswer::page(...))->values(), 'meta' => ['total' => $pages->count(), 'from' => config('premier.research.measured_from')]]);
    }

    public function look(Request $request, LegalEntity $entity, int $place, AuditLogger $audit): JsonResponse
    {
        $found = $this->desk->place($place);
        $by = PresenceDesk::reader($request);
        LookAtAPlace::dispatch((int) $entity->id, (int) $found->id, (int) $by->id);
        $audit->log('strategy.presence_place.look_asked', $found, context: ['legal_entity_id' => (int) $entity->id, 'host' => $found->host], actor: $by);

        return response()->json(['data' => ['is_queued' => true, 'tried_at' => $found->tried_at?->toIso8601String()]], 202);
    }

    /** Of the company it is the kept score with its days. Of one brand it is worked out for this reader and not kept. */
    public function score(Request $request, LegalEntity $entity, BrandScore $score, ScoreDesk $scores): JsonResponse
    {
        $asked = $request->validate(['brand' => ['sometimes', 'string', 'max:120'], 'days' => ['sometimes', 'integer', 'min:7', 'max:365']]);
        $who = $this->desk->knows($entity);
        $brands = array_map(static fn ($one): array => ['key' => $one->key, 'name' => $one->name('en'), 'name_ar' => $one->name('ar')], array_values(array_filter($who->brands(), static fn ($one): bool => $one->saysSomething())));
        $brand = $asked['brand'] ?? null;
        abort_if($brand !== null && ! in_array($brand, array_column($brands, 'key'), true), 404);
        ['score' => $worked, 'basis' => $basis] = $score->work($who, $brand);
        $trend = $brand === null ? $scores->trend(BrandScore::MODEL, $entity, days: (int) ($asked['days'] ?? 90)) : null;
        $kept = $trend === null || $trend->scores === [] ? null : $trend->scores[array_key_last($trend->scores)];

        return response()->json(['data' => ['brand' => $brand, 'brands' => $brands, 'score' => $worked, 'basis' => $basis, 'trend' => $trend, 'kept_id' => $kept?->id, 'weights' => $scores->inForce(BrandScore::MODEL, $entity)]]);
    }

    public function evidence(Request $request, LegalEntity $entity, EvidenceDesk $evidence): JsonResponse
    {
        $asked = $request->validate(['of' => ['required', Rule::in(array_keys(self::RESTS))], 'id' => ['required', 'integer', 'min:1']]);
        $record = self::RESTS[$asked['of']]::query()->when($asked['of'] === 'score', static fn (Builder $one): Builder => $one->where('model', BrandScore::MODEL))->findOrFail((int) $asked['id']);
        $read = $evidence->of($record, PresenceDesk::reader($request));
        $versions = $read->rows->where('kind', EvidenceKind::PUBLIC_OBSERVATION)->map(static fn ($one): mixed => $one->source['version_id'] ?? null)->filter()->unique()->all();
        $addresses = ResearchPageVersion::query()->with('page')->whereKey($versions)->get()->mapWithKeys(static fn (ResearchPageVersion $one): array => [(int) $one->id => $one->page->canonical_address ?? $one->page->address])->all();

        return response()->json(['data' => EvidenceAnswer::of($read, $addresses)]);
    }

    /** @return array<string, mixed> */
    private function site(StrategyPresencePlace $site): array
    {
        $seen = $this->sites->availability($site, 30);
        $worst = StrategyPresenceFinding::query()->where('strategy_presence_place_id', $site->id)->where('state', StrategyPresenceFinding::OPEN)->orderByRaw(PresenceTold::BY_SEVERITY)->get();

        return [
            ...PresenceAnswer::place($site), 'pages_read' => $this->sites->lastWalk($site)->count(), 'is_walk_whole' => (array) $site->walked !== [] && array_all((array) $site->walked, static fn (array $one): bool => $one['is_all']),
            'answered' => ['percent' => $seen['percent'], 'visits' => $seen['visits'], 'known' => $seen['known'], 'last_on' => $seen['last_on'], 'said' => $seen['said']], 'open_findings' => $worst->count(), 'worst' => $worst->first()?->severity,
        ];
    }
}
