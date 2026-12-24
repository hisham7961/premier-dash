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
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalResponse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** What the competitors of a company put on the pages that all parts of the center share. */
final readonly class RivalsTold implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    private const READ_WITHIN_DAYS = 7;

    private const MOST_WAITING = 20;

    private const MOST_FACTS = 6;

    private const PORTFOLIO_DAYS = 30;

    private const SEVERITY = [StrategyRivalChange::MATERIAL => Severity::HIGH, StrategyRivalChange::NOTABLE => Severity::MEDIUM, StrategyRivalChange::MINOR => Severity::LOW];

    public function __construct(private EntityClock $clock) {}

    public function cards(TowerAsk $ask): array
    {
        $title = Said::of('strategy_rivals.tower.changes');

        if (! RivalBook::followed()->exists()) {
            return [new TowerCard('rivals.changes', $title, TowerCard::UNKNOWN, Said::of('strategy_rivals.tower.no_competitor'), link: RivalLinks::ALL)];
        }

        [$readOn, $coverage] = $this->reading($ask->who->company);

        if ($readOn === null) {
            return [new TowerCard('rivals.changes', $title, TowerCard::UNKNOWN, Said::of('strategy_rivals.tower.nothing_read'), coverage: $coverage, link: RivalLinks::ALL)];
        }

        $count = $this->changes($ask->days->start->toDateString(), $ask->days->end->toDateString())->where('weight', StrategyRivalChange::MATERIAL)->count();

        return [new TowerCard(
            'rivals.changes', $title, $count > 0 ? TowerCard::WATCH : TowerCard::GOOD,
            Said::of($count > 0 ? 'strategy_rivals.tower.material' : 'strategy_rivals.tower.none_material', ['count' => $count]),
            count: $count, asOf: $readOn, coverage: $coverage, link: RivalLinks::CHANGES,
        )];
    }

    public function waiting(LegalEntity $company, User $reader): array
    {
        $may = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id);
        $waiting = [];

        foreach (RivalBook::all()->where('state', StrategyParty::SUGGESTED)->orderBy('id')->limit(self::MOST_WAITING)->get() as $party) {
            $waiting[] = new Waiting('rivals.suggested', (int) $party->id, Said::of('strategy_rivals.waits.suggested', ['who' => self::name($party)]), Severity::LOW, $party->created_at->toDateString(), RivalLinks::party((int) $party->id), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES));
        }

        $matches = StrategyItemMatch::query()->with('item.party')->where('state', StrategyItemMatch::SUGGESTED)->where('verdict', '!=', StrategyItemMatch::REFUSED)
            ->whereHas('item.party', static fn (Builder $party): Builder => $party->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]))
            ->orderByRaw("case verdict when 'exact' then 0 else 1 end")->orderBy('id')->limit(self::MOST_WAITING)->get();

        foreach ($matches as $match) {
            $waiting[] = new Waiting('rivals.match', (int) $match->id, Said::of('strategy_rivals.waits.match', ['ours' => $match->offer_name, 'theirs' => $match->item->name, 'who' => self::name($match->item->party)]), Severity::LOW, $match->created_at->toDateString(), RivalLinks::matches(), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES));
        }

        $today = $this->clock->today($company)->toDateString();
        $due = StrategyRivalResponse::query()->with('party')->whereIn('state', [StrategyRivalResponse::CHOSEN, StrategyRivalResponse::CARRIED_OUT])->where('review_on', '<=', $today)->orderBy('review_on')->orderBy('id')->limit(self::MOST_WAITING)->get();

        foreach ($due as $response) {
            $waiting[] = new Waiting('rivals.response', (int) $response->id, Said::of('strategy_rivals.waits.response', ['who' => self::name($response->party), 'what' => Said::of("strategy_rivals.responses.{$response->chosen}.title")]), Severity::MEDIUM, $response->created_at->toDateString(), RivalLinks::response((int) $response->id), $response->review_on->toDateString(), $may(Permissions::STRATEGY_PREPARE));
        }

        return $waiting;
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
        $changes = $this->changes($from, $to, $ask->reader === null)->whereIn('weight', [StrategyRivalChange::MATERIAL, StrategyRivalChange::NOTABLE])
            ->orderByRaw("case weight when 'material' then 0 else 1 end")->orderByDesc('seen_on')->orderByDesc('id')->limit(self::MOST_FACTS)->get();

        if ($changes->isNotEmpty()) {
            return BriefPart::of('rivals', $title, $changes->map(static fn (StrategyRivalChange $one): BriefFact => new BriefFact(
                Said::fromKept($one->said), self::SEVERITY[$one->weight], $one->seen_on->toDateString(), needs: $one->needs, link: RivalLinks::party((int) $one->strategy_party_id).'?tab=changes&change='.$one->id,
            ))->values()->all());
        }

        // That nothing changed is only known where every page was read in these days.
        $pages = StrategyRivalPage::query()->where('is_followed', true);
        $isKnown = (clone $pages)->exists() && ! $pages->where(static fn (Builder $any): Builder => $any->whereNull('read_at')->orWhereDate('read_at', '<', $from)->orWhereNotIn('state', ['read', 'unchanged']))->exists();

        return $isKnown ? BriefPart::nothingChanged('rivals', $title) : null;
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $today = $this->clock->today($company);
        [$readOn, $coverage] = $this->reading($company);
        $count = RivalBook::all()->where('state', StrategyParty::CONFIRMED)->count();
        $changes = $readOn === null ? null : $this->changes($today->subDays(self::PORTFOLIO_DAYS - 1)->toDateString(), $today->toDateString())->where('weight', StrategyRivalChange::MATERIAL)->count();
        $isLess = RivalBook::all()->whateverItNeeds()->where('state', StrategyParty::CONFIRMED)->count() !== $count;

        return new PortfolioRow($company, [
            new PortfolioFact('rivals.count', Said::of('strategy_rivals.portfolio.count'), value: (string) $count, link: RivalLinks::ALL),
            new PortfolioFact('rivals.changes', Said::of('strategy_rivals.portfolio.changes', ['days' => self::PORTFOLIO_DAYS]), value: $changes === null ? null : (string) $changes,
                whyNone: $changes === null ? Said::of('strategy_rivals.tower.nothing_read') : null, asOf: $readOn, coverage: $coverage, link: RivalLinks::CHANGES),
        ], $isLess);
    }

    /** @return array{?string, ?string} the last day a page was read, and how many of a hundred were read lately */
    private function reading(LegalEntity $company): array
    {
        $since = CarbonImmutable::parse($this->clock->today($company)->toDateString())->subDays(self::READ_WITHIN_DAYS)->toDateString();
        $told = StrategyRivalPage::query()->where('is_followed', true)
            ->selectRaw("max(read_at)::date as last, count(*) as everything, count(*) filter (where state in ('read', 'unchanged') and read_at >= ?) as lately", [$since])->toBase()->first();

        return [$told->last, (int) $told->everything === 0 ? null : (string) intdiv(100 * (int) $told->lately, (int) $told->everything)];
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
