<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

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
use App\Domain\Strategy\Contracts\TellsWhatStands;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Rivals\WrittenDay;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketGap;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What the common places of the center say about markets, gaps and papers on going in. */
final readonly class MarketsTold implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower, TellsWhatStands
{
    private const MOST_WAITING = 20;

    private const MOST_FACTS = 6;

    public function __construct(private MarketBook $book, private EntityClock $clock, private EntryDesk $entries, private CompanyKnowledge $knowledge) {}

    public function cards(TowerAsk $ask): array
    {
        $followed = StrategyMarket::query()->where('state', StrategyMarket::FOLLOWED)->count();
        $suggested = StrategyMarket::query()->where('state', StrategyMarket::SUGGESTED)->count();
        $gaps = StrategyMarketGap::query()->where('state', StrategyMarketGap::SUGGESTED)->count();
        $title = static fn (string $of): Said => Said::of('strategy_markets.tower.'.$of);

        if ($followed + $suggested + $gaps === 0) {
            $isWithheld = StrategyMarket::query()->whateverItNeeds()->whereIn('state', [StrategyMarket::FOLLOWED, StrategyMarket::SUGGESTED])->exists()
                || StrategyMarketGap::query()->whateverItNeeds()->where('state', StrategyMarketGap::SUGGESTED)->exists();

            return [new TowerCard('markets.new', $title('new'), TowerCard::UNKNOWN, Said::of('strategy_markets.tower.'.($isWithheld ? 'all_withheld' : 'nothing_yet')), link: MarketLinks::EXPANSION)];
        }

        return [
            new TowerCard('markets.new', $title('new'), $suggested > 0 ? TowerCard::WATCH : TowerCard::PLAIN, Said::of('strategy_markets.tower.so_many_markets', ['suggested' => $suggested, 'followed' => $followed]), count: $suggested, link: MarketLinks::EXPANSION),
            new TowerCard('markets.gaps', $title('gaps'), $gaps > 0 ? TowerCard::WATCH : TowerCard::PLAIN, Said::of('strategy_markets.tower.so_many_gaps', ['count' => $gaps]), count: $gaps, link: MarketLinks::GAPS),
        ];
    }

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $may = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id);
        $zone = $this->clock->today($company)->timezone;
        $markets = StrategyMarket::query()->with('place')->where('state', StrategyMarket::SUGGESTED)->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(fn (StrategyMarket $market): Waiting => new Waiting('markets.suggested', (int) $market->id, Said::of('strategy_markets.waits.market', ['market' => $this->book->nameOf($market)]), Severity::LOW, $market->created_at->setTimezone($zone)->toDateString(), MarketLinks::market((int) $market->id), isTheirs: $may(Permissions::STRATEGY_MANAGE_WATCHLISTS)));
        $gaps = StrategyMarketGap::query()->where('state', StrategyMarketGap::SUGGESTED)->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyMarketGap $gap): Waiting => new Waiting('markets.gap', (int) $gap->id, Said::of('strategy_markets.waits.gap', ['what' => self::subject($gap)]), Severity::LOW, $gap->first_seen_on->toDateString(), MarketLinks::gap((int) $gap->id), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES)));

        return [...Waiting::atMost(self::MOST_WAITING, $markets, $putOff), ...Waiting::atMost(self::MOST_WAITING, $gaps, $putOff)];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $folded = SameThing::fold($words);

        if ($folded === '') {
            return [];
        }

        $like = '%'.addcslashes($words, '%_\\').'%';
        $found = [];

        // A country has the name the register or the language data gives it, so its name is compared and not searched for.
        foreach (StrategyMarket::query()->with('place')->orderBy('id')->limit(500)->get() as $market) {
            $name = $this->book->nameOf($market);

            if (str_contains(SameThing::fold($name['en']), $folded) || str_contains(SameThing::fold($name['ar']), $folded)) {
                $found[] = new Found('market', (int) $market->id, $name['en'], MarketLinks::market((int) $market->id), Said::of('strategy_markets.states.'.$market->state));
            }
        }

        foreach (StrategyMarketEntry::query()->where('name', 'ilike', $like)->orderBy('id')->limit($limit)->get() as $entry) {
            $found[] = new Found('entry', (int) $entry->id, $entry->name, MarketLinks::entry((int) $entry->id), Said::of('strategy_markets.entry_states.'.$entry->state));
        }

        foreach (StrategyMarketGap::query()->where(static fn (Builder $any): Builder => $any->where('subject', 'ilike', $like)->orWhere('subject_ar', 'ilike', $like))->orderBy('id')->limit($limit)->get() as $gap) {
            $found[] = new Found('gap', (int) $gap->id, $gap->subject, MarketLinks::gap((int) $gap->id), Said::of('strategy_markets.gap_kinds.'.$gap->kind));
        }

        foreach (PartnerDesk::all()->where(static fn (Builder $any): Builder => $any->where('name', 'ilike', $like)->orWhere('name_ar', 'ilike', $like))->orderBy('name')->orderBy('id')->limit($limit)->get() as $party) {
            $found[] = new Found('partner', (int) $party->id, $party->name, MarketLinks::partner((int) $party->id), Said::of('strategy_markets.partner_states.'.$party->state));
        }

        return array_slice($found, 0, $limit);
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        [$from, $to] = [$ask->days->start->startOfDay(), $ask->days->end->endOfDay()];
        $zone = $from->timezone;
        $all = static fn (Builder $query): Builder => $ask->isForWhoeverMayRead() ? $query->whateverItNeeds() : $query;
        $facts = [];
        $read = new \ArrayObject;

        foreach ($all(StrategyMarket::query())->with('place')->where('state', StrategyMarket::SUGGESTED)->whereBetween('created_at', [$from->utc(), $to->utc()])->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get() as $market) {
            $facts[] = new BriefFact(Said::of('strategy_markets.brief.market', ['market' => $this->book->nameOf($market)]), Severity::LOW, $market->created_at->setTimezone($zone)->toDateString(), needs: $market->needs, link: MarketLinks::market((int) $market->id));
        }

        foreach ($all(StrategyMarketGap::query())->whereIn('state', [StrategyMarketGap::SUGGESTED, StrategyMarketGap::CONFIRMED])->whereBetween('first_seen_on', [$from->toDateString(), $to->toDateString()])->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get() as $gap) {
            $facts[] = new BriefFact(Said::of('strategy_markets.brief.gap', ['what' => self::subject($gap)]), $gap->state === StrategyMarketGap::CONFIRMED ? Severity::MEDIUM : Severity::LOW, $gap->first_seen_on->toDateString(), needs: $gap->needs, link: MarketLinks::gap((int) $gap->id), matter: 'gap:'.$gap->id);
        }

        foreach ($all(StrategyMarketEntry::query())->with(['market.place', 'newest'])->where('state', StrategyMarketEntry::READY)->whereBetween('decided_at', [$from->utc(), $to->utc()])->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get() as $entry) {
            $facts[] = new BriefFact(Said::of($this->entries->isStillReady($ask->who, $entry, $read) ? 'strategy_markets.brief.entry' : 'strategy_markets.brief.entry_held', ['what' => $entry->name]), Severity::MEDIUM, $entry->decided_at->setTimezone($zone)->toDateString(), needs: $entry->needs, link: MarketLinks::entry((int) $entry->id));
        }

        // Nobody looks at every market every day, so silence here is not told as "nothing happened".
        return $facts === [] ? null : BriefPart::of('markets', Said::of('strategy_markets.brief.title'), $facts);
    }

    public function section(): string
    {
        return 'markets';
    }

    /** A gap somebody confirmed is growth that is there and not used, for as long as nobody takes it off the list. */
    public function standing(Knowledge $who): array
    {
        return StrategyMarketGap::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyMarketGap::CONFIRMED)->orderByDesc('decided_at')->orderByDesc('id')->get()
            ->map(static fn (StrategyMarketGap $gap): BriefFact => new BriefFact(
                Said::of('strategy_markets.brief.gap_stands', ['what' => self::subject($gap), 'day' => WrittenDay::day($gap->first_seen_on->toDateString())]), Severity::MEDIUM, $gap->first_seen_on->toDateString(), needs: $gap->needs, link: MarketLinks::gap((int) $gap->id), matter: 'gap:'.$gap->id,
            ))->values()->all();
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $count = static fn (Builder $of): string => (string) $of->count();
        $markets = static fn (): Builder => StrategyMarket::query()->where('state', StrategyMarket::FOLLOWED);
        // A paper the law or the profile holds back by now is not one to decide on, whatever was said of it before.
        [$who, $read] = [$this->knowledge->of($company)->without($reader), new \ArrayObject];
        $ready = StrategyMarketEntry::query()->with(['market.place', 'newest'])->where('state', StrategyMarketEntry::READY)->get()->filter(fn (StrategyMarketEntry $one): bool => $this->entries->isStillReady($who, $one, $read))->count();
        $isLess = (int) $count($markets()->whateverItNeeds()) !== (int) $count($markets());

        return new PortfolioRow($company, [
            new PortfolioFact('markets.followed', Said::of('strategy_markets.portfolio.followed'), value: $count($markets()), link: MarketLinks::ALL),
            new PortfolioFact('markets.gaps', Said::of('strategy_markets.portfolio.gaps'), value: $count(StrategyMarketGap::query()->where('state', StrategyMarketGap::CONFIRMED)), link: MarketLinks::GAPS),
            new PortfolioFact('markets.ready', Said::of('strategy_markets.portfolio.ready'), value: (string) $ready, link: MarketLinks::EXPANSION),
        ], $isLess);
    }

    /** @return string|array{en: string, ar: string} */
    private static function subject(StrategyMarketGap $gap): string|array
    {
        return $gap->subject_ar === null ? $gap->subject : ['en' => $gap->subject, 'ar' => $gap->subject_ar];
    }
}
