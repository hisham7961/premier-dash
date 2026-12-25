<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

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
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalResponse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the competitors of a company put on the pages that all parts of the center share. */
final readonly class RivalsTold implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    private const MOST_WAITING = 20;

    private const MOST_FACTS = 6;

    private const PORTFOLIO_DAYS = 30;

    private const SEVERITY = [StrategyRivalChange::MATERIAL => Severity::HIGH, StrategyRivalChange::NOTABLE => Severity::MEDIUM, StrategyRivalChange::MINOR => Severity::LOW];

    /** Decided matches that are read at once, to find those to look at again. */
    private const READ_AT_ONCE = 200;

    public function __construct(private EntityClock $clock, private CompanyKnowledge $knowledge, private ItemMatches $matches) {}

    public function cards(TowerAsk $ask): array
    {
        $title = Said::of('strategy_rivals.tower.changes');

        if (! RivalBook::followed()->exists()) {
            return [new TowerCard('rivals.changes', $title, TowerCard::UNKNOWN, Said::of('strategy_rivals.tower.no_competitor'), link: RivalLinks::ALL)];
        }

        ['count' => $count, 'why_none' => $whyNone, 'read_on' => $readOn, 'coverage' => $coverage] = $this->material($ask->who->company, $ask->days->start->toDateString(), $ask->days->end->toDateString());

        return [new TowerCard(
            'rivals.changes', $title, match (true) {
                $count === null => TowerCard::UNKNOWN, $count > 0 => TowerCard::WATCH, default => TowerCard::GOOD
            },
            $whyNone ?? Said::of($count > 0 ? 'strategy_rivals.tower.material' : 'strategy_rivals.tower.none_material', ['count' => $count]),
            count: $count, asOf: $readOn, coverage: $coverage, link: $count === null ? RivalLinks::ALL : RivalLinks::CHANGES,
        )];
    }

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $may = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id);
        $suggested = RivalBook::all()->where('state', StrategyParty::SUGGESTED)->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyParty $party): Waiting => new Waiting('rivals.suggested', (int) $party->id, Said::of('strategy_rivals.waits.suggested', ['who' => self::name($party)]), Severity::LOW, $party->created_at->toDateString(), RivalLinks::party((int) $party->id), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES)));
        $terms = StrategyRival::query()->with('party')->whereHas('party', static fn (Builder $party): Builder => $party->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]))->where('terms_disputed', '!=', '[]')->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyRival $rival): Waiting => new Waiting('rivals.terms', (int) $rival->strategy_party_id, Said::of('strategy_rivals.waits.terms', ['who' => self::name($rival->party)]), Severity::MEDIUM, $rival->updated_at->toDateString(), RivalLinks::party((int) $rival->strategy_party_id), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES)));

        // What our offers are called, and who may read of them, is asked of the profile of today.
        [$told, $withheld] = $this->matches->toldTo($reader, $this->knowledge->of($company));
        $all = StrategyItemMatch::query()->with('item.party')->whereNotIn('offer_key', $withheld)
            ->whereHas('item.party', static fn (Builder $party): Builder => $party->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]));
        $matches = (clone $all)->where('state', StrategyItemMatch::SUGGESTED)->where(static fn (Builder $any): Builder => $any->where('is_disputed', true)->orWhere('verdict', '!=', StrategyItemMatch::REFUSED))
            ->orderByDesc('is_disputed')->orderByRaw("case verdict when 'exact' then 0 else 1 end")->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyItemMatch $match): Waiting => new Waiting('rivals.match', (int) $match->id, Said::of($match->is_disputed ? 'strategy_rivals.waits.match_disputed' : 'strategy_rivals.waits.match', ['ours' => $told[$match->offer_key]->name ?? $match->offer_name, 'theirs' => $match->item->name, 'who' => self::name($match->item->party)]), Severity::LOW, $match->created_at->toDateString(), RivalLinks::matches(), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES)));
        // Which of them is to be looked at again stands in no column, so they are gone through until enough are found.
        $decided = $all->where('state', StrategyItemMatch::CONFIRMED)->whereIn('offer_key', array_map(strval(...), array_keys($told)))->lazyById(self::READ_AT_ONCE)
            ->filter(static fn (StrategyItemMatch $one): bool => ItemMatches::isToBeLookedAtAgain($one, $told[$one->offer_key]))
            ->map(static fn (StrategyItemMatch $match): Waiting => new Waiting('rivals.match', (int) $match->id, Said::of('strategy_rivals.waits.match_again', ['ours' => $told[$match->offer_key]->name, 'theirs' => $match->item->name, 'who' => self::name($match->item->party)]), Severity::MEDIUM, $match->decided_at->toDateString(), RivalLinks::matches(), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES)));

        $today = $this->clock->today($company)->toDateString();
        $due = StrategyRivalResponse::query()->with('party')->whereIn('state', [StrategyRivalResponse::CHOSEN, StrategyRivalResponse::CARRIED_OUT])->where('review_on', '<=', $today)->orderBy('review_on')->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyRivalResponse $response): Waiting => new Waiting('rivals.response', (int) $response->id, Said::of('strategy_rivals.waits.response', ['who' => self::name($response->party), 'what' => Said::of("strategy_rivals.responses.{$response->chosen}.title")]), Severity::MEDIUM, $response->created_at->toDateString(), RivalLinks::response((int) $response->id), $response->review_on->toDateString(), $may(Permissions::STRATEGY_PREPARE)));

        return array_merge(...array_map(static fn (iterable $all): array => Waiting::atMost(self::MOST_WAITING, $all, $putOff), [$suggested, $terms, $matches, $decided, $due]));
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $folded = OfferMatcher::fold($words);

        if ($folded === '') {
            return [];
        }

        $like = '%'.addcslashes($words, '%_\\').'%';
        $found = [];

        foreach (RivalBook::all()->where(static fn (Builder $any): Builder => $any->where('name', 'ilike', $like)->orWhere('name_ar', 'ilike', $like)->orWhere('domain', 'ilike', $like))->orderBy('name')->orderBy('id')->limit($limit)->get() as $party) {
            $found[] = new Found('competitor', (int) $party->id, $party->name, RivalLinks::party((int) $party->id), Said::of('strategy_rivals.states.'.$party->state));
        }

        $items = $limit === count($found) ? [] : StrategyRivalItem::query()->with('party')->where('folded', 'like', '%'.addcslashes($folded, '%_\\').'%')->whereHas('party')->orderBy('name')->orderBy('id')->limit($limit - count($found))->get();

        foreach ($items as $item) {
            $found[] = new Found('item', (int) $item->id, $item->name, RivalLinks::party((int) $item->strategy_party_id).'?tab=items&item='.$item->id, Said::of('strategy_rivals.found.of', ['who' => self::name($item->party)]));
        }

        return $found;
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        [$from, $to] = [$ask->days->start->toDateString(), $ask->days->end->toDateString()];
        $title = Said::of('strategy_rivals.brief.title');
        $theirs = static fn (Builder $party): Builder => $party->when($ask->isForWhoeverMayRead(), static fn (Builder $all): Builder => $all->whateverItNeeds());
        $changes = $this->changes($from, $to, $ask->isForWhoeverMayRead())->whereIn('weight', [StrategyRivalChange::MATERIAL, StrategyRivalChange::NOTABLE])
            // Somebody who was said to be no competitor is none, whatever was read of them before.
            ->whereHas('party', static fn (Builder $party): Builder => $theirs($party)->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]))
            ->with(['party' => static fn (BelongsTo $party): BelongsTo => $party->whateverItNeeds()])->orderByRaw("case weight when 'material' then 0 else 1 end")->orderByDesc('seen_on')->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get();

        $new = $theirs(RivalBook::all())->where('state', StrategyParty::CONFIRMED)->where('decided_at', '>=', $ask->days->utcStart())->where('decided_at', '<', $ask->days->utcEndExclusive())->orderByDesc('decided_at')->limit($ask->most(self::MOST_FACTS))->get();
        $facts = [
            ...$changes->map(static fn (StrategyRivalChange $one): BriefFact => new BriefFact(
                // Whom nobody has confirmed is told with that.
                $one->party?->state === StrategyParty::SUGGESTED ? Said::of('strategy_rivals.brief.of_suggested', ['said' => Said::fromKept($one->said)]) : Said::fromKept($one->said),
                self::SEVERITY[$one->weight], $one->seen_on->toDateString(), needs: array_values(array_unique([...$one->needs, ...$one->party->needs ?? []])), link: RivalLinks::change((int) $one->id), matter: 'party:'.$one->strategy_party_id.':'.$one->dimension,
                cameTo: isset($one->is['amount'], $one->is['currency']) ? $one->is['amount'].' '.$one->is['currency'] : null,
            ))->all(),
            ...$new->map(fn (StrategyParty $one): BriefFact => new BriefFact(
                Said::of('strategy_rivals.brief.new', ['who' => self::name($one)]), Severity::MEDIUM, CarbonImmutable::instance($one->decided_at)->setTimezone($this->clock->zoneOf($ask->who->company)['zone'])->toDateString(),
                needs: $one->needs, link: RivalLinks::party((int) $one->id), matter: 'party:'.$one->id.':threat',
            ))->all(),
        ];

        // That nothing changed, or nothing else, is only known where every page was read in these days.
        $read = $this->reading($ask->who->company, $from, $to);
        $isAllRead = $read['pages'] > 0 && $read['read'] === $read['pages'];

        if ($facts !== []) {
            return BriefPart::of('rivals', $title, $facts, $isAllRead);
        }

        return $isAllRead ? BriefPart::nothingChanged('rivals', $title) : null;
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $today = $this->clock->today($company);
        $count = RivalBook::all()->where('state', StrategyParty::CONFIRMED)->count();
        ['count' => $changes, 'why_none' => $whyNone, 'read_on' => $readOn, 'coverage' => $coverage] = $this->material($company, $today->subDays(self::PORTFOLIO_DAYS - 1)->toDateString(), $today->toDateString());
        $isLess = RivalBook::all()->whateverItNeeds()->where('state', StrategyParty::CONFIRMED)->count() !== $count;

        return new PortfolioRow($company, [
            new PortfolioFact('rivals.count', Said::of('strategy_rivals.portfolio.count'), value: (string) $count, link: RivalLinks::ALL),
            new PortfolioFact('rivals.changes', Said::of('strategy_rivals.portfolio.changes', ['days' => self::PORTFOLIO_DAYS]), value: $changes === null ? null : (string) $changes,
                whyNone: $whyNone, asOf: $readOn, coverage: $coverage, link: RivalLinks::CHANGES),
        ], $isLess);
    }

    /**
     * How many changes of these days weigh a lot. That there was none is only known where every followed page
     * was read in them; what was seen or entered counts however little was read.
     *
     * @return array{count: ?int, why_none: ?Said, read_on: ?string, coverage: ?string}
     */
    private function material(LegalEntity $company, string $from, string $to): array
    {
        $count = $this->changes($from, $to)->where('weight', StrategyRivalChange::MATERIAL)->count();
        ['pages' => $pages, 'read' => $read, 'read_on' => $readOn] = $this->reading($company, $from, $to);
        $whyNone = match (true) {
            $count > 0 => null,
            $readOn === null => Said::of('strategy_rivals.tower.nothing_read'),
            $read === 0 => Said::of('strategy_rivals.tower.not_read_in_these_days', ['day' => WrittenDay::day($readOn)]),
            $read < $pages => Said::of('strategy_rivals.tower.not_all_read', ['read' => $read, 'pages' => $pages]),
            default => null,
        };

        return ['count' => $whyNone === null ? $count : null, 'why_none' => $whyNone, 'read_on' => $readOn, 'coverage' => $pages === 0 ? null : (string) intdiv(100 * $read, $pages)];
    }

    /**
     * How many of the followed pages were read in these days, as the clock of the company has them.
     *
     * @return array{pages: int, read: int, read_on: ?string} the last is the day on which any of them was last read
     */
    private function reading(LegalEntity $company, string $from, string $to): array
    {
        $zone = $this->clock->zoneOf($company)['zone'];
        [$start, $end] = [CarbonImmutable::parse($from, $zone)->utc(), CarbonImmutable::parse($to, $zone)->addDay()->utc()];
        // One that was followed only later says nothing of the days before.
        $told = StrategyRivalPage::query()->where('is_followed', true)
            ->selectRaw("max(read_at) as last, count(*) as pages, count(*) filter (where state in ('read', 'unchanged') and read_at >= ? and created_at < ?) as read", [$start, $end])->toBase()->first();

        return ['pages' => (int) $told->pages, 'read' => (int) $told->read, 'read_on' => $told->last === null ? null : CarbonImmutable::parse($told->last)->setTimezone($zone)->toDateString()];
    }

    /** @return Builder<StrategyRivalChange> */
    private function changes(string $from, string $to, bool $forWhoeverMayRead = false): Builder
    {
        return StrategyRivalChange::query()->when($forWhoeverMayRead, static fn (Builder $all): Builder => $all->whateverItNeeds())
            ->where('nature', StrategyRivalChange::OBSERVED)->whereBetween('seen_on', [$from, $to]);
    }

    /** @return array{en: string, ar: string} */
    private static function name(StrategyParty $party): array
    {
        return ['en' => $party->name, 'ar' => $party->name_ar ?? $party->name];
    }
}
