<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\PortfolioRow;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Markets\MarketLinks;
use App\Domain\Strategy\Parties\JoinedParties;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\RivalLinks;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyEvidenceLink;
use App\Models\StrategyFind;
use App\Models\StrategyParty;
use App\Models\StrategyResearchRun;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What the research and the watchlists have to say where the whole center is looked at. */
final readonly class LookInTheCenter implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    public const RESEARCH = '/strategy/research';

    public const FINDS = '/strategy/finds';

    public const LISTS = '/strategy/watchlists';

    public const WATCHED = '/strategy/watched';

    public const COVERAGE = '/strategy/coverage';

    private const MOST_WAITING = 20;

    private const MOST_IN_A_BRIEF = 8;

    public function __construct(private EntityClock $clock) {}

    public function cards(TowerAsk $ask): array
    {
        $company = $ask->who->company;
        $today = $this->clock->today($company)->toDateString();
        $seen = $this->changes($company, $ask->days->startDate(), $ask->days->endDate());
        $heavy = (clone $seen)->where('weight', '!=', StrategyWatchChange::MINOR)->count();
        $waiting = $this->suggested($company)->count();
        $stands = $this->standings($company);
        $followed = array_sum(array_intersect_key($stands, array_flip([HowItStands::FRESH, HowItStands::STALE, HowItStands::NOT_SEEN_YET, HowItStands::CANNOT, HowItStands::HELD])));
        $fresh = $stands[HowItStands::FRESH] ?? 0;
        $card = static fn (string $key, string $state, string $said, array $with, int $count, string $link, ?string $coverage = null): TowerCard => new TowerCard(
            'look.'.$key, Said::of('strategy_look.tower.'.$key), $state, Said::of('strategy_look.tower.'.$said, $with), count: $count, asOf: $today, coverage: $coverage, link: $link,
        );

        return [
            $followed === 0
                ? $card('changes', TowerCard::UNKNOWN, 'nothing_followed', [], 0, self::LISTS)
                : $card('changes', $heavy > 0 ? TowerCard::WATCH : TowerCard::PLAIN, $heavy > 0 ? 'changes_seen' : ($fresh === $followed ? 'no_change' : 'no_change_as_far_as_seen'), ['count' => $heavy, 'fresh' => $fresh, 'all' => $followed], $heavy, self::LISTS),
            $card('candidates', $waiting > 0 ? TowerCard::WATCH : TowerCard::PLAIN, $waiting > 0 ? 'candidates_wait' : 'no_candidates', ['count' => $waiting], $waiting, self::FINDS),
            ...$followed === 0 ? [] : [$card('coverage', $fresh === $followed ? TowerCard::GOOD : TowerCard::WATCH, 'followed', ['fresh' => $fresh, 'all' => $followed], $fresh, self::COVERAGE, (string) intdiv($fresh * 100, $followed))],
        ];
    }

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $decides = $reader->hasPermission(Permissions::STRATEGY_EVALUATE_SOURCES);
        $steers = $reader->hasPermission(Permissions::STRATEGY_MANAGE_WATCHLISTS);
        $finds = $this->suggested($company)->orderByDesc('relevance')->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()->map(static fn (StrategyFind $one): Waiting => new Waiting(
            'look.candidate', (int) $one->id, Said::of('strategy_look.waits.candidate', ['name' => $one->name, 'kind' => Said::of('strategy_look.kinds.'.$one->kind)]), Severity::LOW,
            $one->found_on->toDateString(), self::FINDS.'/'.$one->id, isTheirs: $decides,
        ));
        $stopped = ! $reader->hasPermission(Permissions::STRATEGY_VIEW_SOURCES) ? collect() : StrategyResearchRun::query()->where('legal_entity_id', $company->id)->where('state', StrategyResearchRun::FAILED)
            ->where('ended_at', '>=', now()->subDays(7))->whereNotNull('asked_by')->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()->map(fn (StrategyResearchRun $one): Waiting => new Waiting(
                'look.run', (int) $one->id, Said::of('strategy_look.waits.run', ['kind' => Said::of('strategy_look.kinds.'.$one->kind)]), Severity::MEDIUM,
                CarbonImmutable::parse($one->ended_at)->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString(), self::RESEARCH.'/runs/'.$one->id, isTheirs: $steers,
            ));
        $deaf = $this->items($company)->filter(static fn (StrategyWatchItem $one): bool => $one->origin === StrategyWatchItem::SEED && HowItStands::of($one, $one->watchlist, CarbonImmutable::now()) === HowItStands::CANNOT)
            ->map(fn (StrategyWatchItem $one): Waiting => new Waiting(
                'look.watched', (int) $one->id, Said::of('strategy_look.waits.cannot', ['name' => $one->name]), Severity::MEDIUM,
                CarbonImmutable::parse($one->asked_at ?? $one->created_at)->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString(), self::WATCHED.'/'.$one->id, isTheirs: $steers,
            ));

        // A try is given its three times first.
        $left = JoinedParties::whoWent((int) $company->id)->whereNull('went_over_at')->where('decided_at', '<', now()->subHour())->lazyById(self::MOST_WAITING)
            ->filter(static fn (StrategyParty $one): bool => $one->mayBeReadBy($reader))->map(fn (StrategyParty $one): ?Waiting => $this->notOver($one, $company))->filter();

        return array_merge(...array_map(static fn (iterable $all): array => Waiting::atMost(self::MOST_WAITING, $all, $putOff), [$left, $stopped, $deaf, $finds]));
    }

    /** Somebody was joined with another, and what is kept of them has not come over. Nobody has to decide it, and everybody has to know that something is missing. */
    private function notOver(StrategyParty $went, LegalEntity $company): ?Waiting
    {
        $stays = StrategyParty::query()->find(StrategyParty::whichCountsFor((int) $went->id));

        return $stays === null ? null : new Waiting(
            'look.joined', (int) $went->id, Said::of('strategy_core.joined.waits', ['name' => $went->name, 'other' => $stays->name]), Severity::HIGH, CarbonImmutable::parse($went->decided_at)->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString(),
            RivalBook::all()->whereKey($stays->id)->exists() ? RivalLinks::party((int) $stays->id) : MarketLinks::PARTNERS.'/'.$stays->id, isTheirs: false,
        );
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';
        $mayReadWords = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW_SOURCES, (int) $company->id);
        $finds = StrategyFind::query()->where('legal_entity_id', $company->id)->where(static fn (Builder $any): Builder => $any->where('name', 'ilike', $like)->orWhere('host', 'ilike', $like))
            ->orderByRaw("strength = 'set_aside'")->orderByDesc('relevance')->orderByDesc('id')->limit($limit)->get()
            ->map(static fn (StrategyFind $one): Found => new Found('find', (int) $one->id, $one->name, self::FINDS.'/'.$one->id, Said::of('strategy_look.kinds.'.$one->kind)));
        $items = StrategyWatchItem::query()->where('legal_entity_id', $company->id)->where(static fn (Builder $any): Builder => $any->where('name', 'ilike', $like)->orWhere('address', 'ilike', $like)
            // Finding one by its words would tell the words, and those are for whoever may see the sources.
            ->when($mayReadWords, static fn (Builder $its): Builder => $its->orWhere('words', 'ilike', $like)))
            ->orderByDesc('id')->limit($limit)->get()->map(static fn (StrategyWatchItem $one): Found => new Found('watched', (int) $one->id, $one->name, self::WATCHED.'/'.$one->id, Said::of('strategy_look.watched.'.$one->kind)));

        return [...$finds->all(), ...$items->all()];
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = $ask->who->company;
        $title = Said::of('strategy_look.brief.title');
        $changes = $this->changes($company, $ask->days->startDate(), $ask->days->endDate())->with('item')
            ->orderByRaw("array_position(array['major', 'notable', 'minor'], weight::text)")->orderByDesc('observed_at')->limit($ask->most(self::MOST_IN_A_BRIEF))->get();
        $links = StrategyEvidenceLink::query()->where('legal_entity_id', $company->id)->where('record_type', 'strategy_watch_changes')->whereIn('record_id', $changes->modelKeys())->get()->groupBy('record_id');
        $theirs = $this->whose($company, $changes);
        $facts = $changes->map(static fn (StrategyWatchChange $one): BriefFact => new BriefFact(
            Said::of('strategy_look.brief.change', ['name' => $one->item->name, 'said' => ChangeInASentence::of($one)]),
            match ($one->weight) {
                StrategyWatchChange::MAJOR => Severity::HIGH,
                StrategyWatchChange::NOTABLE => Severity::MEDIUM,
                default => Severity::LOW,
            }, $one->observed_at->toDateString(), evidenceIds: $links->get($one->id, collect())->pluck('strategy_evidence_id')->map(intval(...))->all(), needs: array_values(array_unique([...$one->needs ?? [], ...$one->item->needs ?? []])), link: self::WATCHED.'/'.$one->strategy_watch_item_id, about: 'change:'.$one->id, matter: self::matter($one, $theirs),
            cameTo: $one->now !== null && $one->currency !== null ? $one->now.' '.$one->currency : null,
        ))->all();
        $found = $this->suggested($company)->whereBetween('found_on', [$ask->days->startDate(), $ask->days->endDate()])->count();

        if ($found > 0) {
            $facts[] = new BriefFact(Said::of('strategy_look.brief.found', ['count' => $found]), Severity::LOW, link: self::FINDS);
        }

        // Quiet, or that there is nothing else, is told only where everything that is followed was really seen in these days.
        $followed = $this->items($company);
        $isAllRead = $followed->isNotEmpty() && $followed->every(static fn (StrategyWatchItem $one): bool => $one->state !== StrategyWatchItem::WATCHED
            || ($one->seen_at !== null && $one->seen_at->toDateString() >= $ask->days->startDate()));

        if ($facts !== []) {
            return BriefPart::of('look', $title, $facts, $isAllRead);
        }

        return $isAllRead ? BriefPart::nothingChanged('look', $title) : null;
    }

    /** Which side of a competitor a change is about, as the piece that reads competitors names it. */
    private const SIDES = ['price' => 'price', 'offer' => 'price', 'availability' => 'product', 'new_item' => 'product', 'item_not_shown' => 'product', 'published' => 'marketing', 'reviews' => 'customers', 'about_them' => 'claims'];

    /** What a change is about by a name that lasts: the party and the side of it, or what is followed where it is nobody's page. */
    private static function matter(StrategyWatchChange $one, array $theirs): string
    {
        $party = $theirs[$one->strategy_watch_item_id] ?? null;

        return $party === null ? 'watch:'.$one->strategy_watch_item_id.':'.$one->kind : 'party:'.$party.':'.(self::SIDES[$one->kind] ?? 'market');
    }

    /**
     * Whose page each of these is: the party it is followed for, or the one whose own site it stands on.
     *
     * @param  Collection<int, StrategyWatchChange>  $changes
     * @return array<int, int> the number of the party by what is followed
     */
    private function whose(LegalEntity $company, Collection $changes): array
    {
        $items = $changes->pluck('item')->filter()->keyBy('id');
        $sites = $items->whereNull('strategy_party_id')->map(static fn (StrategyWatchItem $one): ?string => PublicPlace::of($one->address)?->ownDomain())->filter();
        $by = $sites->isEmpty() ? collect() : StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $company->id)
            ->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED])->whereIn('domain', $sites->unique()->values())->pluck('id', 'domain');

        return $items->map(static fn (StrategyWatchItem $one): ?int => $one->strategy_party_id ?? $by->get($sites->get($one->id)))->filter()->map(intval(...))->all();
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $today = $this->clock->today($company);
        $stands = $this->standings($company);
        $followed = array_sum(array_intersect_key($stands, array_flip([HowItStands::FRESH, HowItStands::STALE, HowItStands::NOT_SEEN_YET, HowItStands::CANNOT, HowItStands::HELD])));
        $heavy = $this->changes($company, $today->subDays(29)->toDateString(), $today->toDateString())->where('weight', '!=', StrategyWatchChange::MINOR)->count();

        return new PortfolioRow($company, [new PortfolioFact(
            'look.changes_30', Said::of('strategy_look.portfolio.changes'), value: $followed === 0 ? null : (string) $heavy,
            whyNone: $followed === 0 ? Said::of('strategy_look.tower.nothing_followed') : null, asOf: $today->toDateString(),
            coverage: $followed === 0 ? null : (string) intdiv(($stands[HowItStands::FRESH] ?? 0) * 100, $followed), link: self::LISTS,
        )]);
    }

    /** @return array<string, int> how many stand how */
    private function standings(LegalEntity $company): array
    {
        return $this->items($company)->countBy(static fn (StrategyWatchItem $one): string => HowItStands::of($one, $one->watchlist, CarbonImmutable::now()))->all();
    }

    /** @return Collection<int, StrategyWatchItem> */
    private function items(LegalEntity $company): Collection
    {
        return StrategyWatchItem::query()->where('legal_entity_id', $company->id)->where('state', '!=', StrategyWatchItem::STOPPED)->with('watchlist')->orderBy('id')
            ->get(['id', 'legal_entity_id', 'strategy_watchlist_id', 'name', 'origin', 'state', 'snoozed_until', 'last_state', 'failures', 'seen_at', 'asked_at', 'every_hours', 'created_at', 'needs']);
    }

    /** @return Builder<StrategyFind> what a person has to say yes or no to: only what is strong enough to ask about */
    private function suggested(LegalEntity $company): Builder
    {
        return StrategyFind::query()->where('strategy_finds.legal_entity_id', $company->id)->where('strength', StrategyFind::STRONG)->decided(StrategyFind::SUGGESTED);
    }

    /** @return Builder<StrategyWatchChange> between two days of the company */
    private function changes(LegalEntity $company, string $from, string $to): Builder
    {
        $zone = $this->clock->zoneOf($company)['zone'];

        return StrategyWatchChange::query()->where('legal_entity_id', $company->id)
            ->whereBetween('observed_at', [CarbonImmutable::parse($from, $zone)->startOfDay()->utc(), CarbonImmutable::parse($to, $zone)->endOfDay()->utc()]);
    }
}
