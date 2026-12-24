<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Money\Money;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Support\PeriodName;
use App\Models\ResearchPageVersion;
use App\Models\StrategyEvidence;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketFact;
use App\Models\StrategyParty;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What is asked for and not well served, found in what was written down of the markets, in what was seen in public and
 * in the company's own books. Each one says what is asked, who offers it, what the company could offer, and what speaks
 * against it. None is a finding that it would pay.
 */
final readonly class GapFinder
{
    private const DAYS = 180;

    /** What was seen so many days ago is told as something of the past. */
    private const OLD_AFTER_DAYS = 365;

    /** So many counts of who sells there are told at most. */
    private const MOST_COUNTS = 3;

    private const MOST = 60;

    private const MOST_OF_THE_BOOKS = 10;

    public function __construct(
        private MarketFacts $facts, private GapDesk $gaps, private MarketBook $book, private CompanyFigures $figures, private EntityClock $clock,
    ) {}

    /** @return int how many were not there before */
    public function look(Knowledge $who): int
    {
        $new = 0;

        [$undelivered, $wereRead] = $this->notDelivered($who);
        $found = [...$this->fromTheMarkets($who), ...$this->soldOutElsewhere($who), ...$undelivered];

        foreach (array_slice($found, 0, self::MOST) as $one) {
            $new += $this->gaps->suggest($who, $one)->wasRecentlyCreated ? 1 : 0;
        }

        // Books that could not be read, or were read in part, do not say that everything was delivered.
        $this->gaps->letGo($found, ['facts', 'public', ...($wereRead ? ['books'] : [])]);

        return $new;
    }

    /** @return list<array<string, mixed>> */
    private function fromTheMarkets(Knowledge $who): array
    {
        $offers = OfferAtHand::of($who);
        $markets = StrategyMarket::query()->where('state', StrategyMarket::FOLLOWED)->get()->keyBy('id');
        $facts = $this->facts->current()->with('evidence')->whereIn('strategy_market_id', $markets->keys())->whereIn('topic', [MarketTopic::DEMAND, MarketTopic::PROBLEMS])
            ->whereNull('measure')->whereNotIn('nature', ['estimate'])->where('basis', '!=', MarketFacts::ASSUMED)->orderBy('id')->get();
        $found = [];

        foreach ($facts as $fact) {
            $market = $markets[$fact->strategy_market_id];
            $named = isset($offers[$fact->offer_key]) ? [$offers[$fact->offer_key]->name] : $fact->names;

            foreach ($named as $name) {
                $offer = $offers[$fact->offer_key] ?? array_find($offers, static fn (OfferAtHand $one): bool => SameThing::isOneOf($one->names(), [$name]));
                $isThere = $this->book->relation($who, $market) === MarketBook::PRESENT;

                if ($fact->topic === MarketTopic::DEMAND && $offer !== null && $isThere) {
                    continue;
                }

                $kind = match (true) {
                    $fact->topic === MarketTopic::PROBLEMS => 'complaint',
                    $offer === null => 'asked_for',
                    default => 'not_sold_there',
                };
                $key = $kind.'|'.$market->id.'|'.SameThing::fold($name);
                $found[$key] ??= ['kind' => $kind, 'market' => $market, 'subject' => $name, 'offer' => $offer, 'found_by' => 'facts', 'facts' => []];
                $found[$key]['facts'][] = $fact;
            }
        }

        return array_values(array_map(fn (array $one): array => $this->told($who, [...$one, ...self::openFirst($one)]), $found));
    }

    /**
     * What everybody may read speaks for itself, and is not hidden by what only a few may. Where nothing of it is open,
     * the gap takes what its facts take.
     *
     * @param  array<string, mixed>  $one
     * @return array{facts: list<StrategyMarketFact>, needs: list<string>}
     */
    private static function openFirst(array $one): array
    {
        $open = array_values(array_filter($one['facts'], static fn (StrategyMarketFact $fact): bool => array_diff($fact->needs, $one['market']->needs) === []));

        return ['facts' => $open === [] ? $one['facts'] : $open, 'needs' => $open === [] ? self::needsOf($one['facts']) : []];
    }

    /**
     * @param  iterable<StrategyMarketFact|StrategyEvidence>  $all
     * @return list<string>
     */
    private static function needsOf(iterable $all): array
    {
        return array_values(array_unique(array_merge(...collect($all)->map(static fn (StrategyMarketFact|StrategyEvidence $one): array => $one->needs)->values()->all())));
    }

    /**
     * @param  list<string>  $needs  what whoever reads the gap holds for sure
     * @return list<Said>
     */
    private function offered(Knowledge $who, StrategyMarket $market, array $needs): array
    {
        $year = $this->clock->today($who->company)->format('Y');
        $counted = array_filter($this->facts->newest($who, [(int) $market->id])[$market->id]['competitors_seen'] ?? [], static fn (Collection $facts): bool => ! MarketFacts::isAGuess($facts->first(), $year));
        $counted = collect($counted)->flatten(1);
        $open = $counted->filter(static fn (StrategyMarketFact $one): bool => array_diff($one->needs, $needs, $market->needs) === []);

        return match (true) {
            $counted->isEmpty() => [Said::of('strategy_markets.gaps.nobody_counted')],
            $open->isEmpty() => [Said::of('strategy_markets.gaps.count_is_withheld')],
            // What was counted is told with each count: the makers of one thing in one street are not all who sell there.
            default => $open->take(self::MOST_COUNTS)->map(static fn (StrategyMarketFact $one): Said => Said::of('strategy_markets.gaps.so_many_counted', ['count' => (string) MarketFacts::plain($one->value), 'what' => (string) $one->definition]))->values()->all(),
        };
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private function told(Knowledge $who, array $one): array
    {
        /** @var list<StrategyMarketFact> $facts */
        $facts = $one['facts'];
        $sources = count(array_unique(array_map(static fn (StrategyMarketFact $fact): string => SameThing::fold($fact->source_name) ?: 'by '.$fact->entered_by, $facts)));
        $needs = array_values(array_unique([...$one['needs'], ...($one['offer']->needs ?? [])]));
        $last = max(array_map(static fn (StrategyMarketFact $fact): string => $fact->seen_on->toDateString(), $facts));
        $isOld = $last < $this->clock->today($who->company)->subDays(self::OLD_AFTER_DAYS)->toDateString();

        return [
            ...$one, 'evidence' => array_map(static fn (StrategyMarketFact $fact): StrategyEvidence => $fact->evidence, $facts),
            'asked' => [Said::of('strategy_markets.gaps.'.($one['kind'] === 'complaint' ? 'people_complain' : 'people_ask'), ['count' => count($facts), 'sources' => $sources, 'market' => $this->book->nameOf($one['market'])])],
            'offered' => $this->offered($who, $one['market'], $needs),
            'could' => [$one['offer'] === null ? Said::of('strategy_markets.gaps.nothing_like_it') : Said::of('strategy_markets.gaps.we_have', ['what' => self::nameOf($one['offer'])])],
            'against' => array_values(array_filter([
                $isOld ? Said::of('strategy_markets.gaps.long_ago', ['day' => ['en' => PeriodName::day($last, 'en'), 'ar' => PeriodName::day($last, 'ar')]]) : null,
                $sources < 2 ? Said::of('strategy_markets.gaps.one_source') : null, $one['offer'] === null ? Said::of('strategy_markets.gaps.new_to_us') : null,
                Said::of('strategy_markets.gaps.not_proven_to_pay'),
            ])),
            'confidence' => Confidence::of($sources >= 2 && ! $isOld ? Confidence::MEDIUM : Confidence::LOW, Said::of('strategy_markets.gaps.sources', ['count' => $sources])),
            'seen_from' => min(array_map(static fn (StrategyMarketFact $fact): string => $fact->seen_on->toDateString(), $facts)),
            'seen_to' => $last, 'needs' => $needs, 'language' => $facts[0]->language,
        ];
    }

    /**
     * What others show as sold out today while we sell the same. A page of our own says nothing of others, and neither
     * does one that belongs to nobody the company knows as a competitor or a seller.
     *
     * @return list<array<string, mixed>>
     */
    private function soldOutElsewhere(Knowledge $who): array
    {
        $today = $this->clock->today($who->company);
        $seen = StrategyEvidence::query()->where('kind', EvidenceKind::PUBLIC_OBSERVATION)->where('observed_at', '>=', $today->subDays(self::DAYS)->utc())
            ->whereRaw("source->>'what' = 'availability'")->orderByDesc('observed_at')->orderByDesc('id')->limit(2000)->get();
        $pages = $this->pagesOfOthers($who, $seen);
        // The last word of each page on each thing: what is back on its shelf is not sold out.
        $seen = $seen->filter(static fn (StrategyEvidence $one): bool => isset($pages[(int) ($one->source['version_id'] ?? 0)]))
            ->unique(static fn (StrategyEvidence $one): string => $pages[(int) $one->source['version_id']].'|'.SameThing::fold($one->source['about'] ?? null))
            ->filter(static fn (StrategyEvidence $one): bool => in_array($one->source['read_as'] ?? null, ['out_of_stock', 'discontinued'], true))->values();
        $found = [];

        foreach (OfferAtHand::of($who) as $offer) {
            $of = $seen->filter(static fn (StrategyEvidence $one): bool => SameThing::isOneOf([$offer->name, $offer->nameAr], [$one->source['about'] ?? null]))->values();

            // As with facts: what everybody may read speaks for itself.
            $open = $of->filter(static fn (StrategyEvidence $one): bool => $one->needs === [])->values();
            $of = $open->isEmpty() ? $of : $open;

            if ($of->isNotEmpty()) {
                $found[] = [
                    'kind' => 'sold_out_elsewhere', 'market' => null, 'subject' => $offer->name, 'subject_ar' => $offer->nameAr, 'offer' => $offer, 'found_by' => 'public', 'evidence' => $of->all(),
                    'asked' => [Said::of('strategy_markets.gaps.sold_out', ['count' => $of->count()])], 'offered' => [Said::of('strategy_markets.gaps.others_sell_it')],
                    'could' => [Said::of('strategy_markets.gaps.we_have', ['what' => self::nameOf($offer)])],
                    'against' => [Said::of('strategy_markets.gaps.may_be_back'), Said::of('strategy_markets.gaps.name_alone')],
                    'confidence' => Confidence::of(Confidence::LOW, Said::of('strategy_markets.gaps.name_alone')),
                    'seen_from' => $of->min('observed_at')->setTimezone($today->timezone)->toDateString(), 'seen_to' => $of->max('observed_at')->setTimezone($today->timezone)->toDateString(), 'needs' => array_values(array_unique([...self::needsOf($of), ...$offer->needs])),
                ];
            }
        }

        return $found;
    }

    /**
     * The pages of competitors, sellers and marketplaces among those something was seen on.
     *
     * @param  Collection<int, StrategyEvidence>  $seen
     * @return array<int, int> the page, by the version that was read
     */
    private function pagesOfOthers(Knowledge $who, Collection $seen): array
    {
        $ours = OurSide::of($who);
        $others = StrategyParty::query()->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED])->whereNotNull('address')
            ->whereHas('roles', static fn (Builder $role): Builder => $role->whereIn('role', [PartyRole::COMPETITOR, PartyRole::RESELLER, PartyRole::MARKETPLACE]))->with('roles')->get()
            ->map(static fn (StrategyParty $one): array => [PublicPlace::of($one->address), $one->roles->contains('role', PartyRole::MARKETPLACE)])->filter(static fn (array $one): bool => $one[0] !== null)->all();
        $pages = [];

        foreach (ResearchPageVersion::query()->with('page')->whereKey($seen->pluck('source.version_id')->filter()->unique()->values()->all())->get(['id', 'research_page_id']) as $version) {
            $address = $version->page->canonical_address ?? $version->page->address;
            $there = PublicPlace::of($address);

            // A marketplace is a place many share, so any page on it is one of its own.
            if ($there !== null && ! $ours->isOurs($address) && ! $ours->isOurs($version->page->address)
                && array_any($others, static fn (array $one): bool => $one[0]->isTheSameAs($there) || str_starts_with($there->whole, $one[0]->whole.'/') || ($one[1] && $one[0]->host === $there->host))) {
                $pages[(int) $version->id] = (int) $version->research_page_id;
            }
        }

        return $pages;
    }

    /**
     * What customers ordered from us and did not get yet. Only the names, and only for whoever may read it.
     *
     * @return array{0: list<array<string, mixed>>, 1: bool} and whether the books told all of it
     */
    private function notDelivered(Knowledge $who): array
    {
        $today = $this->clock->today($who->company);
        $needs = $this->figures->needs($who->company, ['qty_undelivered'], ['product']);
        $offers = OfferAtHand::of($who);
        $found = [];

        $all = $this->figures->askEach($who->company, ['metrics' => ['qty_undelivered'], 'dimensions' => ['product'], 'sort' => 'qty_undelivered', 'limit' => self::MOST_OF_THE_BOOKS], DateRange::of($today->subDays(self::DAYS), $today));

        foreach ($all as $books) {
            foreach ($books['result']->rows as $row) {
                $name = trim((string) ($row->labels['product'] ?? ''));
                $left = $row->metrics['qty_undelivered']->value;
                $left = $left instanceof Money ? $left->amount : ($left === null ? null : BigDecimal::of($left));

                if ($name === '' || $left?->isPositive() !== true) {
                    continue;
                }

                $offer = array_find($offers, static fn (OfferAtHand $one): bool => SameThing::isOneOf([$one->name, $one->nameAr], [$name]));
                $found[SameThing::fold($name)] = [
                    'kind' => 'not_delivered', 'market' => null, 'subject' => $name, 'offer' => $offer, 'found_by' => 'books', 'evidence' => [],
                    'asked' => [Said::of('strategy_markets.gaps.ordered_not_delivered', ['days' => self::DAYS])], 'offered' => [], 'could' => [Said::of('strategy_markets.gaps.deliver_first')],
                    'against' => [Said::of('strategy_markets.gaps.may_be_on_its_way')],
                    'confidence' => Confidence::of(Confidence::HIGH, Said::of('strategy_markets.gaps.from_the_books')), 'seen_from' => $today->toDateString(), 'seen_to' => $today->toDateString(), 'needs' => array_values(array_unique([...$needs, ...($offer->needs ?? [])])),
                ];
            }
        }

        return [array_values($found), MarketIdeas::wereRead($all) && array_all($all, static fn (array $books): bool => count($books['result']->rows) < self::MOST_OF_THE_BOOKS)];
    }

    /** @return array{en: string, ar: string} */
    private static function nameOf(OfferAtHand $offer): array
    {
        return ['en' => $offer->name, 'ar' => $offer->nameAr ?? $offer->name];
    }
}
