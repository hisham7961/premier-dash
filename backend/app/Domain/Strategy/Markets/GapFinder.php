<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Money\Money;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyEvidence;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketFact;
use Brick\Math\BigDecimal;

/**
 * What is asked for and not well served, found in what was written down of the markets, in what was seen in public and
 * in the company's own books. Each one says what is asked, who offers it, what the company could offer, and what speaks
 * against it. None is a finding that it would pay.
 */
final readonly class GapFinder
{
    private const DAYS = 180;

    private const MOST = 60;

    private const MOST_OF_THE_BOOKS = 10;

    public function __construct(
        private MarketFacts $facts, private GapDesk $gaps, private MarketBook $book, private CompanyFigures $figures, private EntityClock $clock,
    ) {}

    /** @return int how many were not there before */
    public function look(Knowledge $who): int
    {
        $new = 0;

        foreach (array_slice([...$this->fromTheMarkets($who), ...$this->soldOutElsewhere($who), ...$this->notDelivered($who)], 0, self::MOST) as $one) {
            $new += $this->gaps->suggest($who, $one)->wasRecentlyCreated ? 1 : 0;
        }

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

        return array_values(array_map(fn (array $one): array => $this->told($who, $one), $found));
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
        $rivals = $this->facts->newest([(int) $one['market']->id])[$one['market']->id]['competitors_seen'] ?? null;

        return [
            ...$one, 'evidence' => array_map(static fn (StrategyMarketFact $fact): StrategyEvidence => $fact->evidence, $facts),
            'asked' => [Said::of('strategy_markets.gaps.'.($one['kind'] === 'complaint' ? 'people_complain' : 'people_ask'), ['count' => count($facts), 'sources' => $sources, 'market' => $this->book->nameOf($one['market'])])],
            'offered' => [$rivals === null || $rivals->count() > 1 ? Said::of('strategy_markets.gaps.nobody_counted') : Said::of('strategy_markets.gaps.so_many_offer', ['count' => (int) MarketFacts::plain($rivals->first()->value)])],
            'could' => [$one['offer'] === null ? Said::of('strategy_markets.gaps.nothing_like_it') : Said::of('strategy_markets.gaps.we_have', ['what' => self::nameOf($one['offer'])])],
            'against' => array_values(array_filter([
                $sources < 2 ? Said::of('strategy_markets.gaps.one_source') : null, $one['offer'] === null ? Said::of('strategy_markets.gaps.new_to_us') : null,
                Said::of('strategy_markets.gaps.not_proven_to_pay'),
            ])),
            'confidence' => Confidence::of($sources >= 2 ? Confidence::MEDIUM : Confidence::LOW, Said::of('strategy_markets.gaps.sources', ['count' => $sources])),
            'seen_from' => min(array_map(static fn (StrategyMarketFact $fact): string => $fact->seen_on->toDateString(), $facts)),
            'seen_to' => max(array_map(static fn (StrategyMarketFact $fact): string => $fact->seen_on->toDateString(), $facts)),
            'needs' => [], 'language' => $facts[0]->language,
        ];
    }

    /**
     * What others showed as sold out while we sell the same.
     *
     * @return list<array<string, mixed>>
     */
    private function soldOutElsewhere(Knowledge $who): array
    {
        $today = $this->clock->today($who->company);
        $seen = StrategyEvidence::query()->where('kind', EvidenceKind::PUBLIC_OBSERVATION)->where('observed_at', '>=', $today->subDays(self::DAYS)->utc())
            ->whereRaw("source->>'what' = 'availability' and source->>'read_as' in ('out_of_stock', 'discontinued')")->orderBy('id')->limit(500)->get();
        $found = [];

        foreach (OfferAtHand::of($who) as $offer) {
            $of = $seen->filter(static fn (StrategyEvidence $one): bool => SameThing::isOneOf([$offer->name, $offer->nameAr], [$one->source['about'] ?? null]))->values();

            if ($of->isNotEmpty()) {
                $found[] = [
                    'kind' => 'sold_out_elsewhere', 'market' => null, 'subject' => $offer->name, 'subject_ar' => $offer->nameAr, 'offer' => $offer, 'found_by' => 'public', 'evidence' => $of->all(),
                    'asked' => [Said::of('strategy_markets.gaps.sold_out', ['count' => $of->count()])], 'offered' => [Said::of('strategy_markets.gaps.others_sell_it')],
                    'could' => [Said::of('strategy_markets.gaps.we_have', ['what' => self::nameOf($offer)])],
                    'against' => [Said::of('strategy_markets.gaps.may_be_back'), Said::of('strategy_markets.gaps.name_alone')],
                    'confidence' => Confidence::of(Confidence::LOW, Said::of('strategy_markets.gaps.name_alone')),
                    'seen_from' => $of->min('observed_at')->setTimezone($today->timezone)->toDateString(), 'seen_to' => $of->max('observed_at')->setTimezone($today->timezone)->toDateString(), 'needs' => array_values(array_unique(array_merge(...$of->pluck('needs')->all()))),
                ];
            }
        }

        return $found;
    }

    /**
     * What customers ordered from us and did not get yet. Only the names, and only for whoever may read it.
     *
     * @return list<array<string, mixed>>
     */
    private function notDelivered(Knowledge $who): array
    {
        $today = $this->clock->today($who->company);
        $needs = $this->figures->needs($who->company, ['qty_undelivered'], ['product']);
        $offers = OfferAtHand::of($who);
        $found = [];

        foreach ($this->figures->askEach($who->company, ['metrics' => ['qty_undelivered'], 'dimensions' => ['product'], 'sort' => 'qty_undelivered', 'limit' => self::MOST_OF_THE_BOOKS], DateRange::of($today->subDays(self::DAYS), $today)) as $books) {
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
                    'confidence' => Confidence::of(Confidence::HIGH, Said::of('strategy_markets.gaps.from_the_books')), 'seen_from' => $today->toDateString(), 'seen_to' => $today->toDateString(), 'needs' => $needs,
                ];
            }
        }

        return array_values($found);
    }

    /** @return array{en: string, ar: string} */
    private static function nameOf(OfferAtHand $offer): array
    {
        return ['en' => $offer->name, 'ar' => $offer->nameAr ?? $offer->name];
    }
}
